<?php

namespace App\Services\AiAssistant;

use App\Models\Employee;
use App\Models\EmployeeRequestNumber;
use App\Models\Employer;
use App\Models\ProductionItem;
use Illuminate\Support\Collection;

/**
 * ผู้ช่วย AI — จับคู่ "ชุดเอกสารตามเลขที่คำขอ" (ใบเสร็จ กรมการจัดหางาน / ใบรับคำขอ A4) กับการ์ดงานที่เปิดอยู่
 * ใน 4 เมนู: Pre-Production, Workflow, มติลงทะเบียน, มติต่ออายุ — ทำแผนเท่านั้น ยังไม่บันทึก
 *
 * หลักคิด (ตกลงกับเจ้าของ 2026-12-09):
 *  - ตัวคน ดูจากเลข RA / เลขประจำตัวคนต่างด้าว / ชื่อ — ไม่ดูจากชื่อนายจ้างบนเอกสาร
 *  - ชื่อ/เลขนายจ้างบนเอกสาร บอกแค่ว่าเอกสารออกตอนอยู่กับนายจ้างไหน (อาจเป็นนายจ้างเก่า)
 *  - กรอกเลขที่คำขอลงการ์ดได้ก็ต่อเมื่อ นายจ้างบนเอกสาร = นายจ้างของการ์ด เท่านั้น
 *  - การ์ดมีเลขคำขออยู่แล้วแต่ไม่ตรง → ไม่ทับ · หาไม่เจอ → ไม่สร้างการ์ด · ไม่ย้ายขั้นตอน ไม่ปิดงาน
 */
class CardMatcher
{
    public const MENUS = ['pre_production', 'workflow', 'registration', 'renewal'];

    public static function digits(?string $v): string
    {
        return preg_replace('/\D/', '', (string) $v);
    }

    /** การ์ดที่ยังเปิดอยู่ในเมนู/นายจ้างที่ผู้ใช้เลือก → แถวแบบเดียวกันทุกเมนู */
    public static function cards(string $menu, ?int $employerId, ?int $workTypeId = null, ?int $tabId = null): Collection
    {
        if (in_array($menu, ['pre_production', 'workflow'], true)) {
            $q = ProductionItem::query()->with(['order.employer', 'employee'])
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->whereNotNull('employee_id')
                ->whereHas('order', function ($o) use ($menu, $employerId, $workTypeId) {
                    $menu === 'pre_production' ? $o->where('status', 'pre_production') : $o->whereNotIn('status', ['pre_production', 'completed', 'cancelled']);
                    if ($employerId) {
                        $o->where('employer_id', $employerId);
                    }
                    if ($workTypeId) {
                        $o->where('work_type_id', $workTypeId);
                    }
                });

            return $q->get()->filter(fn ($i) => $i->employee)->map(fn ($i) => self::row($menu, 'item:'.$i->id, $i->employee, $i->order->employer, $i->request_number, $i->order->work_type_id,
                optional($i->appointment_date)->format('Y-m-d H:i')))->values();
        }
        $q = Employee::query()->with('employer')->whereNotNull('resolution_tab_id')
            ->whereHas('resolutionTab', fn ($t) => $t->where('type', $menu));
        if ($tabId) {
            $q->where('resolution_tab_id', $tabId);
        }
        if ($employerId) {
            $q->where('employer_id', $employerId);
        }
        $emps = $q->get();
        $nums = EmployeeRequestNumber::whereIn('employee_id', $emps->pluck('id'))->get()->keyBy(fn ($r) => $r->employee_id.':'.$r->resolution_tab_id);

        return $emps->map(fn ($e) => self::row($menu, 'tab:'.$e->resolution_tab_id.':'.$e->id, $e, $e->employer,
            optional($nums[$e->id.':'.$e->resolution_tab_id] ?? null)->request_number, null))->values();
    }

    public static function row(string $menu, string $key, $e, $er, $requestNo, $workTypeId, ?string $appointment = null): array
    {
        return [
            'key' => $key, 'menu' => $menu, 'work_type_id' => $workTypeId,
            'employee_id' => $e->id, 'name' => $e->employeeNameEn ?? '',
            'refs' => array_values(array_filter([self::digits($e->employee_id_number ?? ''), strtoupper(preg_replace('/\s/', '', $e->name_list_number ?? '')),
                self::digits($e->employeeWorkPermit ?? ''), strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $e->employeePassport ?? ''))], fn ($v) => strlen($v) >= 6)),
            'employer_id' => $er->id ?? null, 'employer_name' => $er->employerNameTh ?? ($er->employerNameEn ?? ''),
            'employer_ids' => array_values(array_filter([self::digits($er->employerId ?? ''), self::digits($er->employerTaxId ?? '')], fn ($v) => strlen($v) === 13)),
            'request_no' => self::digits($requestNo),
            'appointment' => $appointment,
        ];
    }

    /**
     * @param  array  $groups  [request_no => ['employer_tax_ids'=>[], 'foreign_ref'=>'', 'name'=>'', 'kinds'=>[], 'total'=>float, 'file'=>.., 'pages'=>[]]]
     * @param  Collection|array  $cards  แถวจาก cards()
     */
    public static function plan(array $groups, $cards): array
    {
        $cards = collect($cards);
        $out = [];
        // บต.52 ใบเดียวมีหลายคน (และไม่มี บต.55 ของใครในชุด) → แยกเป็นรายคน ใช้หน้าร่วมกัน
        $expanded = [];
        foreach ($groups as $key => $g) {
            $g['request_no'] = $g['request_no'] ?? $key;
            if (($g['name'] ?? '') === '' && ! empty($g['people'])) {
                foreach ($g['people'] as $p) {
                    $expanded[] = array_merge($g, ['name' => $p['name'] ?? '', 'work_permit' => $p['work_permit'] ?? '', 'passport' => $p['passport'] ?? '', 'shared' => count($g['people']) > 1]);
                }
            } else {
                $expanded[] = $g;
            }
        }
        foreach ($expanded as $g) {
            $reqNo = self::digits($g['request_no']);
            $keys = array_values(array_filter([strtoupper(preg_replace('/\s/', '', $g['foreign_ref'] ?? '')), self::digits($g['work_permit'] ?? ''),
                strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $g['passport'] ?? ''))], fn ($v) => strlen($v) >= 6));
            $docEmp = array_map([self::class, 'digits'], $g['employer_tax_ids'] ?? []);
            $line = ['request_no' => $reqNo, 'doc' => $g, 'level' => 'none', 'card' => null, 'candidates' => [], 'evidence' => [], 'actions' => [], 'notes' => []];

            // 1) เลขคำขอตรงกับการ์ดที่มีเลขอยู่แล้ว = แน่นอน (แนบไฟล์อย่างเดียว)
            $byReq = $cards->filter(fn ($c) => $c['request_no'] !== '' && $c['request_no'] === $reqNo)->values();
            if ($byReq->count() === 1 && empty($g['shared'])) {
                $c = $byReq[0];
                $line = array_merge($line, ['level' => 'certain', 'card' => $c, 'evidence' => ['request_no']]);
                $line['actions'][] = 'attach';
                $out[] = $line;

                continue;
            }

            // 2) หาตัวคน: เลข RA / เลขประจำตัว (แข็ง) หรือชื่อ
            $scored = $cards->map(function ($c) use ($keys, $g) {
                $refOk = (bool) array_intersect($keys, $c['refs']);
                $ns = ($g['name'] ?? '') !== '' ? SheetUpdatePlan::nameScore($g['name'], $c['name']) : null;

                return $c + ['_ref' => $refOk, '_name' => $ns];
            })->filter(fn ($c) => $c['_ref'] || ($c['_name'] !== null && $c['_name'] >= 0.6))->values();

            if ($scored->isEmpty()) {
                $line['notes'][] = 'not_found';
                $out[] = $line;

                continue;
            }
            // เลข RA/เลขประจำตัวตรง ชนะชื่อเสมอ (คนชื่อซ้ำกันได้ เลขซ้ำไม่ได้)
            $byRef = $scored->filter(fn ($c) => $c['_ref'])->values();
            $strong = $scored->filter(fn ($c) => $c['_name'] >= 0.85)->values();
            $pool = $byRef->isNotEmpty() ? $byRef : ($strong->isNotEmpty() ? $strong : $scored);
            if ($pool->pluck('employee_id')->unique()->count() > 1 || $pool->count() > 1) {
                $line['level'] = 'ambiguous';
                $line['candidates'] = $pool->map(fn ($c) => self::clean($c))->all();
                $out[] = $line;

                continue;
            }
            $c = $pool[0];
            $ev = [];
            if ($c['_ref']) {
                $ev[] = 'foreign_ref';
            }
            if ($c['_name'] !== null) {
                $ev[] = 'name:'.$c['_name'];
            }
            // 3) นายจ้างบนเอกสาร เทียบกับนายจ้างของการ์ด
            $empState = ! $docEmp ? 'unknown' : (array_intersect($docEmp, $c['employer_ids']) ? 'match' : 'other');
            $ev[] = 'employer:'.$empState;
            $identity = $c['_ref'] || $c['_name'] >= 0.95;          // ไม่มีเลขยืนยัน: ชื่อต้องแทบตรงทุกตัวอักษร
            $line['card'] = self::clean($c);
            $line['evidence'] = $ev;

            if ($empState === 'other') {
                // เอกสารเป็นชื่อนายจ้างอื่น (มักเป็นนายจ้างเก่าก่อนย้าย) → ห้ามเอาเลขคำขอนี้ไปลงการ์ด (แนบเป็นเอกสารประวัติได้ ถ้าคนติ๊ก)
                $line['level'] = 'old_employer';
                $line['notes'][] = 'doc_employer_differs';
                $line['actions'] = $identity ? ['attach'] : [];
            } elseif ($c['request_no'] !== '' && $c['request_no'] !== $reqNo) {
                // การ์ดมีเลขคำขออื่นอยู่แล้ว (เช่น เปลี่ยนนายจ้างมี 2 เลข: ยื่นเปลี่ยน + แจ้งเข้า บต.52/55) → ไม่ทับเลข แต่แนบไฟล์ได้
                $line['level'] = ($identity && $empState === 'match') ? 'other_request' : 'conflict';
                $line['notes'][] = 'card_has_other_request_no';
                $line['actions'] = $identity ? ['attach'] : [];
            } elseif ($identity && $empState === 'match') {
                $line['level'] = 'certain';
                $line['actions'] = ['set_request_no', 'attach'];
            } else {
                $line['level'] = 'probable';                       // ชื่อพอคล้าย หรืออ่านเลขนายจ้างไม่ได้ → ถามคน
                $line['actions'] = ['set_request_no', 'attach'];
                if ($empState === 'unknown') {
                    $line['notes'][] = 'doc_employer_unreadable';
                }
            }
            $out[] = $line;
        }
        foreach ($out as &$l) {
            $c = $l['card'];
            if ($c && ! empty($l['doc']['appointment']['date']) && str_starts_with($c['key'], 'item:') && empty($c['appointment'])
                && in_array($l['level'], ['certain', 'probable', 'other_request'], true)) {
                $l['actions'][] = 'set_appointment';                   // ใบนัด → วันนัดบนการ์ด (เฉพาะการ์ดที่ยังไม่มีวันนัด)
            }
            if (! empty($l['doc']['shared'])) {
                $l['notes'][] = 'shared_form';
            }
        }
        unset($l);

        return $out;
    }

    private static function clean(array $c): array
    {
        return array_diff_key($c, ['_ref' => 1, '_name' => 1]) + ['name_score' => $c['_name'] ?? null, 'ref_match' => $c['_ref'] ?? false];
    }
}
