<?php

namespace App\Services\AiAssistant;

use App\Models\AiUpdateJob;
use App\Models\Employee;
use App\Models\EmployeeAppointment;
use App\Models\RegistrationStep;
use App\Models\ResolutionTab;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * มติลงทะเบียน / มติต่ออายุ ผ่านแชท (Jarvis ระยะ 5, 2026-12-10) — แบบเดียวกับ Workflow
 *  - "ใส่วันนัด 20/12/2026 09:00 สถานที่ … ให้มติต่ออายุ 11/12/2026 นายจ้าง BBB ที่ยังไม่มีนัด"
 *  - "ติ๊กขั้น 2 ให้ AUNG, MYA มติลงทะเบียน 31/03/2027 นายจ้าง BBB"
 * → ใบเสนอแก้ไขรายคน → คนอนุมัติ · ติ๊กอย่างเดียว ไม่กด "เสร็จสิ้น" (การเสร็จสิ้นมีผลต่อข้อมูลลูกจ้าง ให้คนกดเอง)
 */
class ResolutionEdit
{
    public const MAX = 300;

    /** หาแท็บมติจากข้อความ: ชื่อแท็บตรงทั้งชื่อ หรือ ประเภท (ลงทะเบียน/ต่ออายุ) + วันที่ในชื่อแท็บ · ได้แท็บเดียวเท่านั้น */
    public static function tab(string $text): array
    {
        $norm = fn ($s) => preg_replace('/\s+/u', '', mb_strtolower((string) $s));
        $t = $norm($text);
        $type = str_contains($t, 'ต่ออายุ') || str_contains($t, 'renewal') ? 'renewal' : (str_contains($t, 'ลงทะเบียน') || str_contains($t, 'registration') ? 'registration' : null);
        $tabs = ResolutionTab::query()->when($type, fn ($q) => $q->where('type', $type))->get(['id', 'name', 'type']);
        $hit = $tabs->filter(fn ($x) => mb_strlen($x->name) >= 3 && str_contains($t, $norm($x->name)));
        if ($hit->count() !== 1) {
            $dates = array_column(BatchEdit::dates($text), 'date');
            $byDate = $tabs->filter(fn ($x) => array_intersect($dates, array_column(BatchEdit::dates((string) $x->name), 'date')));
            $hit = $byDate->count() === 1 ? $byDate : ($tabs->count() === 1 ? $tabs : $hit);
        }

        return $hit->count() === 1 ? ['tab' => $hit->first(), 'choices' => []] : ['tab' => null, 'choices' => $tabs->pluck('name')->take(12)->all()];
    }

    private static function names(string $text, ?int $employerId): array
    {
        preg_match_all('/[A-Z][A-Z.\-]+(?:\s+[A-Z][A-Z.\-]+)*/u', $text, $mm);
        $er = $employerId ? \App\Models\Employer::find($employerId) : null;

        return array_values(array_filter(array_map('trim', $mm[0]), fn ($n) => mb_strlen($n) >= 3 && ! in_array($n, ['MOU', 'RA', 'BBB', 'AAA'], true)
            && (! $er || mb_stripos((string) $er->employerNameEn, $n) === false)));
    }

    private static function isQuestion(string $t): bool
    {
        return (bool) preg_match('/กี่|ไหม|มั้ย|อะไร|ใคร|\?/u', preg_replace('/(?:หน่อย)?(?:ได้)?(?:ไหม|มั้ย)(?:ครับ|ค่ะ|คะ)?\s*$/u', '', $t));
    }

    /** คำสั่งเกี่ยวกับมติไหม → ['action' => appointment|tick, ...] หรือ null */
    public static function parse(string $text): ?array
    {
        $t = mb_strtolower($text);
        if (! str_contains($t, 'มติ') || self::isQuestion($t)) {
            return null;
        }
        $ref = BatchEdit::ref($text);
        $base = ['employer_id' => $ref['employer_id'] ?? null, 'names' => self::names($text, $ref['employer_id'] ?? null), 'count' => $ref['count'] ?? null,
            'missing_appointment' => (bool) preg_match('/ยังไม่มีนัด|ยังไม่ได้นัด|ยังไม่นัด|ไม่มีวันนัด/u', $t), 'text' => Str::limit($text, 500, '')];
        if (preg_match('/ติ๊ก|ติก|tick/u', $t) && preg_match('/ขั้น|step/u', $t) && ! preg_match('/ยกเลิกติ๊ก|เอาติ๊กออก|untick/u', $t)) {
            $step = null;
            if (preg_match('/(?:ขั้น(?:ที่|ตอน(?:ที่)?)?|step)\s*(\d{1,2})(?!\d|\s*[\/.\-]\s*\d)/u', $t, $m)) {
                $step = (int) $m[1];
            } elseif (preg_match('/ขั้น(?:ตอน)?\s*["“]?([^\s"”,0-9]{2,40})/u', $text, $m)) {
                $step = trim($m[1]);
            }

            return $step === null ? null : $base + ['action' => 'tick', 'step' => $step, 'upto' => (bool) preg_match('/ถึงขั้น|จนถึง|up to/u', $t)];
        }
        if (str_contains($t, 'นัด') && preg_match('/ใส่|ลง|ตั้ง|กรอก|อัปเดต|อัพเดท|อัพเดต|แก้|set|update/u', $t)) {
            $after = mb_substr($text, mb_strpos($t, 'นัด'));
            // วันที่หลังคำว่า "นัด" ที่ไม่ใช่วันที่ในชื่อแท็บมติ
            $tabDates = ($tab = self::tab($text)['tab']) ? array_column(BatchEdit::dates((string) $tab->name), 'date') : [];
            $ds = array_values(array_filter(BatchEdit::dates($after), fn ($d) => ! in_array($d['date'], $tabDates, true)));
            if (! $ds) {
                return null;
            }
            $loc = preg_match('/สถานที่\s*(?:คือ|ที่|=|:)?\s*(.+?)\s*(?:ให้|เวลา|มติ|,|\n|$)/u', $text, $m) ? Str::limit(trim($m[1]), 250, '') : null;

            return $base + ['action' => 'appointment', 'date' => $ds[0]['date'], 'time' => WorkflowEdit::time(mb_substr($after, 0, 80)), 'location' => $loc];
        }

        return null;
    }

    /** คนในแท็บที่สั่ง (ยังไม่เสร็จ) ตามนายจ้าง / ชื่อ */
    private static function people(array $cmd, ResolutionTab $tab): Collection
    {
        abort_if(empty($cmd['employer_id']) && empty($cmd['names']), 422,
            __('Please name the employer (or the employees) so the AI does not touch other employers in this resolution tab.'));
        $f = EmployeeQuery::normalize(array_filter(['resolution_tab' => $tab->id, 'resolution_status' => 'pending', 'employer_id' => $cmd['employer_id'] ?? null,
            'missing_appointment' => ! empty($cmd['missing_appointment']) && ($cmd['action'] ?? '') === 'appointment' ? true : null]));
        $people = EmployeeQuery::build($f)->limit(self::MAX + 1)->get();
        if (! empty($cmd['names'])) {
            $people = $people->filter(fn ($e) => collect($cmd['names'])->contains(fn ($n) => mb_stripos((string) $e->employeeNameEn, $n) !== false))->values();
        }
        $what = EmployeeQuery::describe($f).($cmd['names'] ? ' · '.implode(', ', $cmd['names']) : '');
        abort_if($people->isEmpty(), 422, __('No employees match: :what', ['what' => $what]));
        abort_if($people->count() > self::MAX, 422, __('Too many cards (more than :n). Please narrow it down.', ['n' => self::MAX]));
        if (! empty($cmd['count']) && $people->count() !== (int) $cmd['count']) {
            abort(422, __('You said :n people but :m cards match (:what). Please check the command.', ['n' => $cmd['count'], 'm' => $people->count(), 'what' => $what]));
        }

        return $people;
    }

    private static function resolveTab(array $cmd): ResolutionTab
    {
        $r = self::tab($cmd['text']);
        abort_unless($r['tab'], 422, __('Which resolution tab? Please type the tab name, e.g.: :list', ['list' => implode(' / ', $r['choices']) ?: '—']));

        return $r['tab'];
    }

    public static function propose(User $u, array $cmd, ?int $intakeId = null): AiUpdateJob
    {
        $tab = self::resolveTab($cmd);
        $tabName = ($tab->type === 'renewal' ? 'มติต่ออายุ' : 'มติลงทะเบียน').' '.$tab->name;
        if ($cmd['action'] === 'tick') {
            abort_unless($u->can('update-progress-steps'), 403, __('You do not have the right to tick progress steps.'));
        }
        $people = self::people($cmd, $tab);
        $steps = RegistrationStep::where('resolution_tab_id', $tab->id)->where('type', $tab->type === 'renewal' ? 'renewal' : 'registration')->orderBy('order')->get();
        $lines = [];
        $new = null;
        if ($cmd['action'] === 'appointment') {
            $new = $cmd['date'].' '.($cmd['time'] ?? '00:00');
        } else {
            $target = is_int($cmd['step']) ? $steps->firstWhere('order', $cmd['step']) : $steps->first(fn ($s) => mb_stripos($s->name, (string) $cmd['step']) !== false);
            abort_unless($target, 422, __('This resolution tab has no step ":s". Steps: :list', ['s' => $cmd['step'], 'list' => $steps->map(fn ($s) => $s->order.'. '.$s->name)->implode(', ')]));
            $want = $cmd['upto'] ? $steps->where('order', '<=', $target->order) : collect([$target]);
        }
        foreach ($people as $e) {
            $info = EmployeeQuery::resolutionInfo($e, $tab->id);
            $r = ['item_id' => $e->id, 'name' => $e->employeeNameEn ?: $e->employeeNameTh, 'employer' => $e->employer?->employerNameTh ?: $e->employer?->employerNameEn,
                'work_type' => $tabName, 'step' => $info['step']];
            if ($cmd['action'] === 'appointment') {
                $ap = EmployeeAppointment::where('employee_id', $e->id)->where('resolution_tab_id', $tab->id)->first();
                $old = $ap?->appointment_date ? Carbon::parse($ap->appointment_date)->format('Y-m-d H:i') : '';
                $lines[] = $r + ['old_date' => $old, 'old_location' => (string) ($ap?->appointment_location ?? ''), 'kind' => $old === '' ? 'fill' : ($old === $new ? 'same' : 'conflict')];
            } else {
                $done = $e->registrationSteps()->pluck('registration_steps.id')->all();
                $todo = $want->reject(fn ($s) => in_array($s->id, $done, true))->values();
                $lines[] = $r + ['kind' => $todo->isEmpty() ? 'same' : 'fill', 'tick' => $todo->pluck('id')->all(), 'tick_names' => $todo->map(fn ($s) => $s->order.'. '.$s->name)->implode(', ')];
            }
        }
        $label = ($cmd['action'] === 'appointment' ? __('Appointment :d', ['d' => Carbon::parse($new)->format('d/m/Y H:i')])
            : __('Tick step :s', ['s' => $cmd['step']]).($cmd['upto'] ? ' ('.__('and all steps before').')' : '')).' · '.$tabName;

        return AiUpdateJob::create(['user_id' => $u->id, 'employer_id' => $cmd['employer_id'] ?? null, 'kind' => 'resolution', 'status' => 'planned',
            'file_name' => Str::limit($label, 150).' · '.__(':n people', ['n' => count($lines)]),
            'options' => ['action' => $cmd['action'], 'tab_id' => $tab->id, 'appointment' => $new ? ['date' => $new, 'location' => $cmd['location'] ?? null] : null,
                'step' => $cmd['step'] ?? null, 'upto' => $cmd['upto'] ?? false, 'from_chat' => $intakeId], 'plan' => ['lines' => $lines]]);
    }

    /** บันทึกใบเสนอแก้ไขของมติ (ปุ่มเดียวกับ Workflow) — เฉพาะที่ติ๊ก และเฉพาะคนที่ยังอยู่ในแท็บ/ค่ายังเหมือนตอนเสนอ */
    public static function apply(AiUpdateJob $job, array $pick, User $u): array
    {
        $tab = ResolutionTab::findOrFail($job->options['tab_id']);
        $tick = ($job->options['action'] ?? '') === 'tick';
        abort_if($tick && ! $u->can('update-progress-steps'), 403);
        $inTab = EmployeeQuery::build(EmployeeQuery::normalize(['resolution_tab' => $tab->id, 'resolution_status' => 'pending']))
            ->whereIn('employees.id', collect($job->plan['lines'])->pluck('item_id'))->pluck('employees.id')->all();
        $done = [];
        $errors = [];
        foreach ($job->plan['lines'] as $i => $l) {
            if (empty($pick[$i]) || ! in_array($l['kind'], $tick ? ['fill'] : ['fill', 'conflict'], true)) {
                continue;
            }
            $e = Employee::find($l['item_id']);
            if (! $e || ! in_array($e->id, $inTab, true)) {
                $errors[] = $l['name'].': '.__('the card changed after the proposal — skipped');

                continue;
            }
            if ($tick) {
                $steps = RegistrationStep::where('resolution_tab_id', $tab->id)->whereIn('id', $l['tick'] ?? [])->get();
                foreach ($steps as $s) {
                    $e->registrationSteps()->syncWithoutDetaching([$s->id => ['completed_at' => now()]]);
                    \App\Helpers\ActivityLogHelper::logAction('update', 'ติ๊กขั้นตอน "'.$s->name.'" ลูกจ้าง '.($e->employeeNameTh ?: $e->employeeNameEn).' — ผู้ช่วย AI (สั่งผ่านแชท)', Employee::class, $e->id,
                        ['step_id' => $s->id, 'step_name' => $s->name, 'completed' => true, 'resolution_tab_id' => $tab->id, 'ai_update_job_id' => $job->id]);
                }
            } else {
                $ap = EmployeeAppointment::firstOrNew(['employee_id' => $e->id, 'resolution_tab_id' => $tab->id]);
                $now = $ap->appointment_date ? Carbon::parse($ap->appointment_date)->format('Y-m-d H:i') : '';
                if ($now !== $l['old_date']) {
                    $errors[] = $l['name'].': '.__('the card changed after the proposal — skipped');

                    continue;
                }
                $a = $job->options['appointment'];
                $ap->fill(['appointment_date' => $a['date'], 'appointment_location' => $a['location'] ?: $ap->appointment_location,
                    'appointment_updated_by' => $u->id, 'appointment_updated_at' => now()])->save();
                \App\Helpers\ActivityLogHelper::logAction('update', 'ผู้ช่วย AI: ใส่วันนัดมติ (สั่งผ่านแชท) '.($e->employeeNameEn ?: $e->employeeNameTh).' → '.$a['date'], Employee::class, $e->id,
                    ['resolution_tab_id' => $tab->id, 'old' => $l['old_date'], 'new' => $a['date'], 'ai_update_job_id' => $job->id]);
            }
            // การ์ดนายจ้างในแท็บขึ้นบนสุดเหมือนแก้เองในหน้ามติ
            \App\Models\ProductionOrder::where('employer_id', $e->employer_id)->where('resolution_tab_id', $tab->id)->update(['updated_at' => now()]);
            $done[] = ['employee_id' => $e->id, 'employee' => $l['name']];
        }

        return [$done, $errors];
    }
}
