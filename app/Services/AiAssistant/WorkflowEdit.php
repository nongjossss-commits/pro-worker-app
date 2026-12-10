<?php

namespace App\Services\AiAssistant;

use App\Models\AiDocJob;
use App\Models\AiUpdateJob;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * สั่งใส่วันนัดในการ์ด Workflow ผ่านแชท (Jarvis ระยะ 5, 2026-12-10)
 * เช่น "ใส่วันนัด 15/12/2026 09:00 สถานที่ จัดหางานพื้นที่ 3 ให้ Workflow เปลี่ยนนายจ้าง นายจ้าง BBB ที่ยังไม่มีนัด"
 * → ใบเสนอแก้ไขรายคน (การ์ดที่ยังไม่มีนัด = ติ๊กให้ · มีนัดอื่นอยู่แล้ว = ไม่ติ๊ก) → คนอนุมัติ — AI ไม่บันทึกเอง
 * ต้องระบุนายจ้าง หรือชุดในฮับ (#เลขชุด) เสมอ กันใส่นัดให้คนทั้งโปรแกรม
 */
class WorkflowEdit
{
    public const MAX = 300;

    /** เวลาแบบคนพิมพ์: 09:00 · 9.30 · 9 โมง · บ่าย 2 · บ่ายโมง */
    public static function time(string $t): ?string
    {
        // ":" = เวลาเสมอ · "." เป็นเวลาเฉพาะหลังคำว่า "เวลา" หรือตามด้วย "น." (กันสับสนกับวันที่ 15.12)
        if (preg_match('/(?<![\d\/])([01]?\d|2[0-3])\s*:\s*([0-5]\d)/u', $t, $m)
            || preg_match('/เวลา\s*([01]?\d|2[0-3])\s*\.\s*([0-5]\d)/u', $t, $m)
            || preg_match('/(?<![\d\/.])([01]?\d|2[0-3])\s*\.\s*([0-5]\d)\s*น/u', $t, $m)) {
            return sprintf('%02d:%02d', $m[1], $m[2]);
        }
        if (str_contains($t, 'บ่ายโมง')) {
            return '13:00';
        }
        if (preg_match('/บ่าย\s*(\d{1,2})/u', $t, $m) && (int) $m[1] <= 5) {
            return sprintf('%02d:00', 12 + (int) $m[1]);
        }
        if (preg_match('/(\d{1,2})\s*โมง/u', $t, $m) && (int) $m[1] >= 6 && (int) $m[1] <= 11) {
            return sprintf('%02d:00', (int) $m[1]);
        }

        return null;
    }

    /** คำสั่งใส่วันนัดไหม → ['date','time','location','filters','set_id'] หรือ null */
    public static function parse(string $text): ?array
    {
        $t = mb_strtolower($text);
        if (! preg_match('/นัด|appointment/u', $t) || ! preg_match('/ใส่|ลง|ตั้ง|กรอก|อัปเดต|อัพเดท|อัพเดต|แก้|เปลี่ยน(?!นายจ้าง)|set|update/u', $t)
            || preg_match('/กี่|ไหม|มั้ย|อะไร|ใคร|\?/u', preg_replace('/(?:หน่อย)?(?:ได้)?(?:ไหม|มั้ย)(?:ครับ|ค่ะ|คะ)?\s*$/u', '', $t))) {
            return null;
        }
        $at = mb_strpos($t, 'นัด') ?: 0;
        $after = mb_substr($text, $at);
        $ds = BatchEdit::dates($after);
        if (! $ds) {
            return null;
        }
        $loc = null;
        if (preg_match('/สถานที่\s*(?:คือ|ที่|=|:)?\s*(.+?)\s*(?:ให้|เวลา|,|\n|$)/u', $text, $m)) {
            $loc = Str::limit(trim($m[1]), 250, '');
        }
        $ref = BatchEdit::ref($text);
        $filters = ['status' => 'active'];
        if (! empty($ref['employer_id'])) {
            $filters['employer_id'] = $ref['employer_id'];
        }
        if (! empty($ref['work_type_id'])) {
            $filters['work_type'] = $ref['work_type_id'];
        } elseif (! empty($ref['work_word'])) {
            $filters['work_type'] = $ref['work_word'];
        }
        if (preg_match('/ยังไม่มีนัด|ยังไม่ได้นัด|ยังไม่นัด|ไม่มีวันนัด/u', $t)) {
            $filters['missing'] = 'appointment';
        }
        if (str_contains($t, 'pre-production') || str_contains($t, 'pre production') || str_contains($t, 'พรีโปรดักชั่น')) {
            $filters['stage'] = 'pre_production';
        }

        return ['date' => $ds[0]['date'], 'time' => self::time(mb_substr($after, 0, 80)) ?? self::time($text), 'location' => $loc,
            'filters' => $filters, 'set_id' => $ref['id'] ?? null, 'count' => $ref['count'] ?? null];
    }

    /** ใบเสนอแก้ไขวันนัด */
    public static function propose(User $u, array $cmd, ?int $intakeId = null): AiUpdateJob
    {
        abort_if(empty($cmd['filters']['employer_id']) && empty($cmd['set_id']), 422,
            __('Please name the employer (or the hub set, e.g. "set #12") so the AI does not touch other employers\' cards.'));
        $f = WorkflowQuery::normalize($cmd['filters']);
        $q = WorkflowQuery::build($f);
        $set = null;
        if (! empty($cmd['set_id'])) {
            $set = DocsHub::docJobs($u)->firstWhere('id', (int) $cmd['set_id']);
            abort_unless($set && ! empty($set->created_employees), 422, __('That set has no created employees.'));
            $q->whereIn('employee_id', array_map('intval', array_values($set->created_employees)));
        }
        $items = $q->limit(self::MAX + 1)->get();
        abort_if($items->isEmpty(), 422, __('No Workflow cards match: :what', ['what' => WorkflowQuery::describe($f)]));
        abort_if($items->count() > self::MAX, 422, __('Too many cards (more than :n). Please narrow it down.', ['n' => self::MAX]));
        if (! empty($cmd['count']) && $items->count() !== (int) $cmd['count']) {
            abort(422, __('You said :n people but :m cards match (:what). Please check the command.', ['n' => $cmd['count'], 'm' => $items->count(), 'what' => WorkflowQuery::describe($f)]));
        }
        $new = $cmd['date'].' '.($cmd['time'] ?? '00:00');
        $lines = $items->map(function ($i) use ($new, $cmd) {
            $r = WorkflowQuery::row($i);
            $old = $i->appointment_date ? Carbon::parse($i->appointment_date)->format('Y-m-d H:i') : '';

            return $r + ['old_date' => $old, 'old_location' => (string) ($i->appointment_location ?? ''), 'new_date' => $new,
                'new_location' => $cmd['location'] ?? null, 'kind' => $old === '' ? 'fill' : ($old === $new ? 'same' : 'conflict')];
        })->values()->all();
        $label = __('Appointment :d', ['d' => Carbon::parse($new)->format('d/m/Y H:i')]).' · '.($set ? __('Set #:id', ['id' => $set->id]) : WorkflowQuery::describe($f));

        return AiUpdateJob::create(['user_id' => $u->id, 'employer_id' => $f['employer_id'] ?? $set?->employer_id, 'kind' => 'workflow', 'status' => 'planned',
            'ai_doc_job_id' => $set?->id, 'file_name' => Str::limit($label, 150).' · '.__(':n people', ['n' => count($lines)]),
            'options' => ['appointment' => ['date' => $new, 'location' => $cmd['location'] ?? null], 'filters' => $f, 'from_chat' => $intakeId], 'plan' => ['lines' => $lines]]);
    }

    // ---------------------------------------------------------------
    // ติ๊กขั้นงานผ่านแชท (2026-12-10): "ติ๊กขั้น 1 ให้ AUNG, MYA นายจ้าง BBB" · "ชุด #12 ติ๊กถึงขั้น 2"
    // ติ๊กอย่างเดียว ไม่ยกเลิกติ๊ก ไม่กด "เสร็จสิ้น" (การย้ายนายจ้าง/ปิดงานยังเป็นคนกดเองในหน้า Workflow)
    // ---------------------------------------------------------------

    /** คำสั่งติ๊กขั้นไหม → ['step' => เลข|ชื่อ, 'upto' => bool, 'names' => [...], 'filters', 'set_id', 'count'] */
    public static function parseStep(string $text): ?array
    {
        $t = mb_strtolower($text);
        if (! preg_match('/ติ๊ก|ติก|tick|check off/u', $t) || ! preg_match('/ขั้น|step/u', $t)
            || preg_match('/กี่|อะไร|ใคร|\?/u', preg_replace('/(?:หน่อย)?(?:ได้)?(?:ไหม|มั้ย)(?:ครับ|ค่ะ|คะ)?\s*$/u', '', $t))
            || preg_match('/ยกเลิกติ๊ก|เอาติ๊กออก|untick/u', $t)) {
            return null;
        }
        $upto = (bool) preg_match('/ถึงขั้น|จนถึง|up to/u', $t);
        $step = null;
        if (preg_match('/(?:ขั้น(?:ที่|ตอน(?:ที่)?)?|step)\s*(\d{1,2})(?!\d)/u', $t, $m)) {
            $step = (int) $m[1];
        } elseif (preg_match('/ขั้น(?:ตอน)?\s*["“]?([^\s"”,]{2,40})/u', $text, $m)) {
            $step = trim($m[1]);
        }
        if ($step === null) {
            return null;
        }
        // ชื่อลูกจ้างภาษาอังกฤษในคำสั่ง (คั่นด้วย , หรือ และ) — ใช้กรองการ์ดให้แคบลง
        preg_match_all('/[A-Z][A-Z.\-]+(?:\s+[A-Z][A-Z.\-]+)*/u', $text, $mm);
        $stop = ['BBB', 'AAA', 'WORKFLOW', 'MOU', 'RA', 'PRE-PRODUCTION'];
        $names = array_values(array_filter(array_map('trim', $mm[0]), fn ($n) => mb_strlen($n) >= 3 && ! in_array($n, $stop, true)));
        $ref = BatchEdit::ref($text);
        $filters = ['status' => preg_match('/ยังไม่เริ่ม|not started/u', $t) ? 'not_started' : 'active'];
        if (! empty($ref['employer_id'])) {
            $filters['employer_id'] = $ref['employer_id'];
            // ชื่อนายจ้างที่เป็นภาษาอังกฤษไม่ใช่ชื่อลูกจ้าง
            $er = \App\Models\Employer::find($ref['employer_id']);
            $names = array_values(array_filter($names, fn ($n) => ! $er || mb_stripos((string) $er->employerNameEn, $n) === false));
        }
        if (! empty($ref['work_type_id'])) {
            $filters['work_type'] = $ref['work_type_id'];
        } elseif (! empty($ref['work_word'])) {
            $filters['work_type'] = $ref['work_word'];
        }
        if (str_contains($t, 'pre-production') || str_contains($t, 'พรีโปรดักชั่น')) {
            $filters['stage'] = 'pre_production';
        }

        return ['step' => $step, 'upto' => $upto, 'names' => $names, 'filters' => $filters, 'set_id' => $ref['id'] ?? null, 'count' => $ref['count'] ?? null];
    }

    public static function proposeStep(User $u, array $cmd, ?int $intakeId = null): AiUpdateJob
    {
        abort_unless($u->can('update-progress-steps'), 403, __('You do not have the right to tick progress steps.'));
        abort_if(empty($cmd['filters']['employer_id']) && empty($cmd['set_id']), 422,
            __('Please name the employer (or the hub set, e.g. "set #12") so the AI does not touch other employers\' cards.'));
        $f = WorkflowQuery::normalize($cmd['filters']);
        $q = WorkflowQuery::build($f)->with('order.workType.steps');
        $set = null;
        if (! empty($cmd['set_id'])) {
            $set = DocsHub::docJobs($u)->firstWhere('id', (int) $cmd['set_id']);
            abort_unless($set && ! empty($set->created_employees), 422, __('That set has no created employees.'));
            $q->whereIn('employee_id', array_map('intval', array_values($set->created_employees)));
        }
        $items = $q->limit(self::MAX + 1)->get();
        if (! empty($cmd['names'])) {
            $items = $items->filter(fn ($i) => collect($cmd['names'])->contains(fn ($n) => mb_stripos((string) ($i->employee->employeeNameEn ?? ''), $n) !== false))->values();
        }
        $items = $items->reject(fn ($i) => $i->order?->workType?->isNotifyInReport())->values();
        $what = WorkflowQuery::describe($f).($cmd['names'] ? ' · '.implode(', ', $cmd['names']) : '');
        abort_if($items->isEmpty(), 422, __('No Workflow cards match: :what', ['what' => $what]));
        abort_if($items->count() > self::MAX, 422, __('Too many cards (more than :n). Please narrow it down.', ['n' => self::MAX]));
        if (! empty($cmd['count']) && $items->count() !== (int) $cmd['count']) {
            abort(422, __('You said :n people but :m cards match (:what). Please check the command.', ['n' => $cmd['count'], 'm' => $items->count(), 'what' => $what]));
        }
        $lines = [];
        foreach ($items as $i) {
            $steps = $i->order?->workType?->steps ?? collect();
            $target = is_int($cmd['step']) ? $steps->firstWhere('order', $cmd['step'])
                : $steps->first(fn ($s) => mb_stripos($s->name, (string) $cmd['step']) !== false);
            $r = WorkflowQuery::row($i);
            if (! $target) {
                $lines[] = $r + ['kind' => 'none', 'tick' => [], 'tick_names' => ''];

                continue;
            }
            $want = $cmd['upto'] ? $steps->where('order', '<=', $target->order)->sortBy('order') : collect([$target]);
            $done = $i->completedWorkTypeSteps->pluck('id')->all();
            $todo = $want->reject(fn ($s) => in_array($s->id, $done, true))->values();
            $lines[] = $r + ['kind' => $todo->isEmpty() ? 'same' : 'fill', 'tick' => $todo->pluck('id')->all(),
                'tick_names' => $todo->map(fn ($s) => $s->order.'. '.$s->name)->implode(', ')];
        }
        $label = __('Tick step :s', ['s' => (is_int($cmd['step']) ? $cmd['step'] : '"'.$cmd['step'].'"').($cmd['upto'] ? ' ('.__('and all steps before').')' : '')])
            .' · '.($set ? __('Set #:id', ['id' => $set->id]) : $what);

        return AiUpdateJob::create(['user_id' => $u->id, 'employer_id' => $f['employer_id'] ?? $set?->employer_id, 'kind' => 'workflow', 'status' => 'planned',
            'ai_doc_job_id' => $set?->id, 'file_name' => Str::limit($label, 150).' · '.__(':n people', ['n' => count($lines)]),
            'options' => ['action' => 'tick', 'step' => $cmd['step'], 'upto' => $cmd['upto'], 'filters' => $f, 'from_chat' => $intakeId], 'plan' => ['lines' => $lines]]);
    }
}
