<?php

namespace App\Services\AiAssistant;

use App\Models\AiDocJob;
use App\Models\AiUpdateJob;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * สั่งแก้ข้อมูลเป็นชุดผ่านแชท (Jarvis ระยะ 1, 2026-12-09)
 * เช่น "ชุดเปลี่ยนนายจ้าง 5 คนที่นำเข้าเมื่อ 3 วันก่อน เริ่มงานวันที่ 15 อัปเดตให้ด้วย"
 *  1) อ่านคำสั่ง: ช่องที่จะแก้ + ค่า · ชุดไหน (#เลขชุด / กี่วันก่อน / กี่คน / ประเภทงาน / นายจ้าง)
 *  2) หาชุดในฮับเอกสารที่สร้างลูกจ้างไปแล้ว — ไม่ชัดก็ถามกลับ (ปุ่มเลือกชุด)
 *  3) ทำ "ใบเสนอแก้ไข" ก่อน-หลังรายคน (ช่องว่าง = ติ๊กให้, ค่าเดิมต่าง = ไม่ติ๊ก) → คนตรวจแล้วกดบันทึก
 * AI ไม่บันทึกเอง
 */
class BatchEdit
{
    /** ช่องที่สั่งแก้เป็นชุดได้ (ระยะ 1) */
    public const FIELDS = [
        'startDate' => ['เริ่มงาน', 'วันเริ่ม', 'เริ่มทำงาน', 'start date', 'start work', 'started'],
        'department' => ['แผนก', 'department'],
        'job_title' => ['ตำแหน่ง', 'job title', 'position'],
    ];

    /** วันหมดอายุที่สั่งแก้ได้ → คำที่คนใช้ + ตัวกรองของ EmployeeQuery */
    public const EXPIRY = [
        'workPermitExpiryDate' => [['ใบอนุญาตทำงาน', 'ใบอนุญาต', 'work permit', 'บัตรสีชมพู', 'บัตรชมพู'], 'work_permit'],
        'visaExpiryDate' => [['วีซ่า', 'visa'], 'visa'],
        'passportExpiryDate' => [['พาสปอร์ต', 'หนังสือเดินทาง', 'passport'], 'passport'],
        'ninetyDayReportDate' => [['รายงานตัว 90 วัน', 'รายงานตัว', '90 วัน'], 'ninety_day'],
    ];

    private const MONTHS = [
        'มกราคม' => 1, 'ม.ค.' => 1, 'มค' => 1, 'กุมภาพันธ์' => 2, 'ก.พ.' => 2, 'กพ' => 2, 'มีนาคม' => 3, 'มี.ค.' => 3, 'มีค' => 3,
        'เมษายน' => 4, 'เม.ย.' => 4, 'เมย' => 4, 'พฤษภาคม' => 5, 'พ.ค.' => 5, 'พค' => 5, 'มิถุนายน' => 6, 'มิ.ย.' => 6, 'มิย' => 6,
        'กรกฎาคม' => 7, 'ก.ค.' => 7, 'กค' => 7, 'สิงหาคม' => 8, 'ส.ค.' => 8, 'สค' => 8, 'กันยายน' => 9, 'ก.ย.' => 9, 'กย' => 9,
        'ตุลาคม' => 10, 'ต.ค.' => 10, 'ตค' => 10, 'พฤศจิกายน' => 11, 'พ.ย.' => 11, 'พย' => 11, 'ธันวาคม' => 12, 'ธ.ค.' => 12, 'ธค' => 12,
        'january' => 1, 'jan' => 1, 'february' => 2, 'feb' => 2, 'march' => 3, 'mar' => 3, 'april' => 4, 'apr' => 4, 'may' => 5,
        'june' => 6, 'jun' => 6, 'july' => 7, 'jul' => 7, 'august' => 8, 'aug' => 8, 'september' => 9, 'sep' => 9,
        'october' => 10, 'oct' => 10, 'november' => 11, 'nov' => 11, 'december' => 12, 'dec' => 12,
    ];

    /** วันที่จากข้อความคน: "15" (เดือนนี้) · "15/12" · "15/12/2569" · "15 ธ.ค." · "2026-12-15" → Y-m-d หรือ null */
    public static function date(string $text, ?Carbon $today = null): ?string
    {
        $today ??= now();
        $t = mb_strtolower(trim($text));
        $y = null;
        $mo = null;
        $d = null;
        if (preg_match('/(\d{4})-(\d{1,2})-(\d{1,2})/', $t, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/(\d{1,2})\s*[\/.\-]\s*(\d{1,2})(?:\s*[\/.\-]\s*(\d{2,4}))?/', $t, $m)) {
            [$d, $mo] = [(int) $m[1], (int) $m[2]];
            $y = isset($m[3]) ? (int) $m[3] : null;
        } else {
            $months = array_keys(self::MONTHS);
            usort($months, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
            $alt = implode('|', array_map(fn ($x) => preg_quote($x, '/'), $months));
            if (preg_match('/(\d{1,2})\s*('.$alt.')\s*(\d{2,4})?/u', $t, $m)) {
                [$d, $mo] = [(int) $m[1], self::MONTHS[$m[2]]];
                $y = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null;
            } elseif (preg_match('/(?:วันที่|วันที|ที่|date|on)\s*(\d{1,2})(?!\d)/u', $t, $m) || preg_match('/^\D*(\d{1,2})\D*$/u', $t, $m)) {
                $d = (int) $m[1];
                $mo = (int) $today->month;
            }
        }
        if (! $d || ! $mo) {
            return null;
        }
        if ($y === null) {
            $y = (int) $today->year;
        } elseif ($y < 100) {
            $y += $y > 50 ? 2500 : 2000;                       // 69 → 2569 (พ.ศ.), 26 → 2026
        }
        if ($y > 2400) {
            $y -= 543;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /** หาวันที่ทุกตัวในข้อความ (ตามลำดับ) → [['pos' => ไบต์, 'date' => Y-m-d], ...] · ปี พ.ศ. แปลงเป็น ค.ศ. · ไม่มีปี = ปีนี้ */
    public static function dates(string $text, ?Carbon $today = null): array
    {
        $today ??= now();
        $t = mb_strtolower($text);
        $months = array_keys(self::MONTHS);
        usort($months, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $alt = implode('|', array_map(fn ($x) => preg_quote($x, '/'), $months));
        $found = [];
        $pats = [
            '/(\d{4})-(\d{1,2})-(\d{1,2})/' => fn ($m) => [$m[3][0], $m[2][0], $m[1][0]],
            '/(?<![\d\/])(\d{1,2})\s*[\/.\-]\s*(\d{1,2})(?:\s*[\/.\-]\s*(\d{4}|\d{2}))?(?![\d\/])/' => fn ($m) => [$m[1][0], $m[2][0], $m[3][0] ?? ''],
            '/(?<!\d)(\d{1,2})\s*('.$alt.')\s*(\d{4})?/u' => fn ($m) => [$m[1][0], (string) self::MONTHS[$m[2][0]], $m[3][0] ?? ''],
            '/(?<!\d)(\d{1,2})\s*เดือน\s*(\d{1,2})\s*(?:ปี|พ\.ศ\.|ค\.ศ\.)?\s*(\d{4})?/u' => fn ($m) => [$m[1][0], $m[2][0], $m[3][0] ?? ''],
        ];
        foreach ($pats as $re => $parts) {
            preg_match_all($re, $t, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($all as $m) {
                [$d, $mo, $y] = $parts($m);
                $y = $y === '' || $y === null ? (int) $today->year : (int) $y;
                if ($y < 100) {
                    $y += $y > 50 ? 2500 : 2000;
                }
                if ($y > 2400) {
                    $y -= 543;
                }
                if (checkdate((int) $mo, (int) $d, $y)) {
                    $found[] = ['pos' => $m[0][1], 'end' => $m[0][1] + strlen($m[0][0]), 'date' => sprintf('%04d-%02d-%02d', $y, $mo, $d)];
                }
            }
        }
        usort($found, fn ($a, $b) => $a['pos'] <=> $b['pos'] ?: $b['end'] <=> $a['end']);
        $out = [];
        foreach ($found as $f) {                                   // ทับกันเอาอันที่เจอก่อน/ยาวกว่า
            if (! $out || $f['pos'] >= end($out)['end']) {
                $out[] = $f;
            }
        }

        return $out;
    }

    /** ข้อความหลังคำว่า "แผนก"/"ตำแหน่ง" */
    private static function textAfter(string $text, array $words): ?string
    {
        foreach ($words as $w) {
            if (preg_match('/'.preg_quote($w, '/').'\s*(?:เป็น|คือ|ว่า|=|:)?\s*["“\']?(.+?)["”\']?\s*(?:ให้|ด้วย|ทั้งหมด|ทุกคน|นะ|ครับ|ค่ะ|คะ|,|\n|$)/iu', $text, $m)) {
                $v = trim($m[1]);
                if ($v !== '' && mb_strlen($v) <= 80 && ! preg_match('/^(ให้|ด้วย|ทั้งหมด|ทุกคน|นะ|ของ|ใน|มี)/u', $v)) {
                    return $v;
                }
            }
        }

        return null;
    }

    /** คำสั่งนี้เป็น "แก้ข้อมูลเป็นชุด" ไหม → ['fields' => [...], 'ref' => [...]] หรือ null */
    public static function parse(string $text): ?array
    {
        $t = mb_strtolower($text);
        // ต้องเป็นคำสั่งแก้ (ไม่ใช่คำถาม เช่น "แผนก A มีกี่คน")
        $verb = preg_match('/อัปเดต|อัพเดท|อัพเดต|อัปเดท|แก้|ใส่|ตั้ง|กรอก|เติม|บันทึก|แปลง|เปลี่ยน(?!นายจ้าง)|update|set |change/u', $t);
        $question = preg_match('/กี่|ไหม|มั้ย|อะไร|ใคร|เท่าไร|เท่าไหร่|\?|how many|which|who/u', preg_replace('/(?:หน่อย)?(?:ได้)?(?:ไหม|มั้ย)(?:ครับ|ค่ะ|คะ)?\s*$/u', '', $t));   // "…ให้หน่อยได้ไหม" = ขอให้ทำ ไม่ใช่คำถาม
        if (! $verb || $question) {
            return null;
        }
        // ล้างข้อมูล: วันที่ที่ยังเป็น พ.ศ. ในระบบ → ค.ศ.
        if (preg_match('/พ\.?\s?ศ/u', $t) && preg_match('/ค\.?\s?ศ|แปลง/u', $t)) {
            return ['fields' => [], 'ref' => [], 'query' => null, 'convert_be' => true];
        }
        $fields = [];
        $query = null;
        // วันหมดอายุ: "ลูกจ้างที่ใบอนุญาตหมดอายุ 11/12/2026 เปลี่ยนเป็น 11/12/2027" หรือ "... ต่ออายุอีก 1 ปี"
        if (str_contains($t, 'หมดอายุ') || str_contains($t, 'expir')) {
            $field = null;
            foreach (self::EXPIRY as $f => [$words]) {
                foreach ($words as $w) {
                    if (str_contains($t, $w)) {
                        $field = $f;
                        break 2;
                    }
                }
            }
            $ds = self::dates($text);
            if ($field && $ds) {
                $new = null;
                $sel = null;
                if (preg_match('/ต่ออายุ\D{0,15}?(\d+)\s*ปี/u', $t, $m)) {
                    $sel = $ds[0]['date'];
                    $new = Carbon::parse($sel)->addYears((int) $m[1])->toDateString();
                } elseif (preg_match('/(?:เป็น|ใหม่|ไปเป็น|->|→|to )/u', mb_strtolower($text), $m, PREG_OFFSET_CAPTURE)) {
                    $at = $m[0][1];
                    $after = collect($ds)->first(fn ($d) => $d['pos'] > $at);
                    $before = collect($ds)->last(fn ($d) => $d['pos'] < $at);
                    $new = $after['date'] ?? null;
                    $sel = $before['date'] ?? null;
                } elseif (count($ds) === 1 && ! empty(self::ref($text)['id'])) {
                    $new = $ds[0]['date'];
                }
                if ($new) {
                    $fields[$field] = $new;
                }
                if ($sel) {
                    $query = ['doc' => self::EXPIRY[$field][1], 'expires_on' => $sel];
                }
            }
        }
        foreach (self::FIELDS['startDate'] as $w) {
            $p = mb_strpos($t, $w);
            if ($p !== false && ($v = self::date(mb_substr($text, $p + mb_strlen($w), 40)))) {
                $fields['startDate'] = $v;
                break;
            }
        }
        foreach (['department', 'job_title'] as $f) {
            if ($v = self::textAfter($text, self::FIELDS[$f])) {
                $fields[$f] = $v;
            }
        }
        if (! $fields) {
            return null;
        }
        $ref = self::ref($text);
        if ($query && ! empty($ref['employer_id'])) {
            $query['employer_id'] = $ref['employer_id'];
        }

        return ['fields' => $fields, 'ref' => $ref, 'query' => $query];
    }

    /** ชุดไหน: #12 / ชุดที่ 12 · N วันก่อน / เมื่อวาน / วันนี้ · N คน · ประเภทงาน · นายจ้าง */
    public static function ref(string $text): array
    {
        $t = ' '.mb_strtolower($text).' ';
        $r = [];
        if (preg_match('/#\s*(\d+)|ชุด(?:ที่)?\s*(?:#)?\s*(\d+)(?!\s*(?:คน|ราย|วัน))/u', $t, $m)) {
            $r['id'] = (int) ($m[1] ?: $m[2]);
        }
        if (preg_match('/(\d+)\s*วัน(?:ที่แล้ว|ก่อน)|(\d+)\s*days?\s*ago/u', $t, $m)) {
            $r['days_ago'] = (int) ($m[1] ?: $m[2]);
        } elseif (str_contains($t, 'เมื่อวานซืน')) {
            $r['days_ago'] = 2;
        } elseif (str_contains($t, 'เมื่อวาน') || str_contains($t, 'yesterday')) {
            $r['days_ago'] = 1;
        } elseif (preg_match('/วันนี้|today/u', $t)) {
            $r['days_ago'] = 0;
        }
        if (preg_match('/(\d+)\s*(?:คน|ราย|people|persons|employees|workers)/u', $t, $m)) {
            $r['count'] = (int) $m[1];
        }
        $wt = WorkType::query()->get(['id', 'name'])->filter(fn ($w) => mb_strlen($w->name) >= 3 && mb_stripos($t, mb_strtolower($w->name)) !== false)
            ->sortByDesc(fn ($w) => mb_strlen($w->name))->first();
        if ($wt) {
            $r['work_type_id'] = $wt->id;
        } elseif (str_contains($t, 'เปลี่ยนนายจ้าง') || str_contains($t, 'change employer')) {
            $r['work_word'] = 'เปลี่ยนนายจ้าง';
        }
        $emp = ChatIntake::parse($text, [])['employer_id'] ?? null;
        if ($emp) {
            $r['employer_id'] = $emp;
        }

        return $r;
    }

    /** ชุดในฮับที่สร้างลูกจ้างแล้ว ซึ่งตรงทุกเงื่อนไขที่ระบุ (ใหม่สุดก่อน) */
    public static function candidates(User $u, array $ref): Collection
    {
        $sets = DocsHub::docJobs($u)->filter(fn ($j) => ! empty($j->created_employees));
        if (! empty($ref['id'])) {
            return $sets->where('id', $ref['id'])->values();
        }
        $types = WorkType::pluck('name', 'id');

        return $sets->filter(function ($j) use ($ref, $types) {
            if (isset($ref['days_ago']) && abs($j->created_at->copy()->startOfDay()->diffInDays(now()->startOfDay()->subDays($ref['days_ago']))) > 1) {
                return false;
            }
            if (isset($ref['count']) && count($j->created_employees) !== $ref['count']) {
                return false;
            }
            if (isset($ref['employer_id']) && $j->employer_id !== $ref['employer_id']) {
                return false;
            }
            $wt = $j->options['work_type_id'] ?? null;
            if (isset($ref['work_type_id']) && (int) $wt !== (int) $ref['work_type_id']) {
                return false;
            }
            if (isset($ref['work_word']) && ! str_contains((string) ($types[$wt] ?? ''), $ref['work_word'])) {
                return false;
            }

            return true;
        })->values();
    }

    /** ป้ายชุดสำหรับปุ่มเลือก */
    public static function label(AiDocJob $j): string
    {
        $wt = isset($j->options['work_type_id']) ? optional(WorkType::find($j->options['work_type_id']))->name : null;
        $er = optional($j->employer);

        return '#'.$j->id.' · '.$j->created_at->format('d/m H:i').' · '.__(':n people', ['n' => count($j->created_employees)])
            .($er->employerNameTh || $er->employerNameEn ? ' · '.($er->employerNameTh ?: $er->employerNameEn) : '').($wt ? ' · '.$wt : '');
    }

    /** ใบเสนอแก้ไขของชุดในฮับ */
    public static function propose(User $u, AiDocJob $set, array $fields, ?int $intakeId = null): AiUpdateJob
    {
        $ids = array_values(array_unique(array_map('intval', $set->created_employees)));

        return self::proposeFor($u, Employee::query()->whereIn('id', $ids)->orderBy('employeeNameEn')->get(), fn () => $fields,
            __('Set #:id', ['id' => $set->id]), ['fields' => $fields, 'from_chat' => $intakeId], $set->employer_id, $set->id);
    }

    /** ใบเสนอแก้ไขของลูกจ้างที่ค้นตามเงื่อนไข (เช่น ใบอนุญาตหมดอายุวันที่ …) */
    public static function proposeQuery(User $u, array $query, array $fields, ?int $intakeId = null): AiUpdateJob
    {
        $people = EmployeeQuery::build(EmployeeQuery::normalize($query))->limit(self::MAX + 1)->get();
        abort_if($people->isEmpty(), 422, __('No employees match: :what', ['what' => EmployeeQuery::describe(EmployeeQuery::normalize($query))]));
        abort_if($people->count() > self::MAX, 422, __('Too many employees (more than :n). Please name the employer too.', ['n' => self::MAX]));

        return self::proposeFor($u, $people, fn () => $fields, EmployeeQuery::describe(EmployeeQuery::normalize($query)),
            ['fields' => $fields, 'query' => $query, 'from_chat' => $intakeId], $query['employer_id'] ?? null);
    }

    /** ล้างข้อมูล: ช่องวันที่ที่ยังเป็น พ.ศ. (ปี > 2400) → ค.ศ. รายคน */
    public static function proposeConvertBe(User $u, ?int $intakeId = null): AiUpdateJob
    {
        $cols = array_values(array_unique(array_merge(SheetUpdatePlan::DATE_FIELDS, ['passport_issue_date', 'workPermitIssueDate', 'visaEndorsementDate', 'sso_issue_date', 'sso_expiry_date', 'insurance_expiry_date'])));
        $people = Employee::query()->where(function ($q) use ($cols) {
            foreach ($cols as $c) {
                $q->orWhere($c, '>=', '2400-01-01');
            }
        })->orderBy('employeeNameEn')->limit(self::MAX + 1)->get();
        abort_if($people->isEmpty(), 422, __('No Buddhist-era (B.E.) dates were found — all dates are already in C.E.'));
        $fix = function (Employee $e) use ($cols) {
            $out = [];
            foreach ($cols as $c) {
                $v = $e->getRawOriginal($c);
                if (is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) && (int) $m[1] > 2400) {
                    $out[$c] = sprintf('%04d-%s-%s', (int) $m[1] - 543, $m[2], $m[3]);
                }
            }

            return $out;
        };

        return self::proposeFor($u, $people->take(self::MAX), $fix, __('B.E. dates → C.E.'), ['convert_be' => true, 'from_chat' => $intakeId], null);
    }

    public const MAX = 500;

    private static function proposeFor(User $u, Collection $people, callable $fieldsOf, string $label, array $options, ?int $employerId, ?int $setId = null): AiUpdateJob
    {
        $lines = [];
        foreach ($people as $e) {
            $line = ['file' => $e->employeeNameEn, 'name' => $e->employeeNameEn, 'level' => 'certain', 'employee_id' => $e->id, 'evidence' => [$setId ? 'hub_set' : 'query'],
                'candidates' => [], 'changes' => [], 'slots' => [], 'unsure' => [], 'filled_slots' => []];
            foreach ($fieldsOf($e) as $field => $val) {
                $new = SheetUpdatePlan::canon($field, $val);
                $raw = $e->{$field} instanceof \DateTimeInterface ? $e->{$field}->format('Y-m-d') : (string) ($e->{$field} ?? '');
                $old = SheetUpdatePlan::canon($field, $raw);
                $be = (bool) preg_match('/^(\d{4})-/', $raw, $y) && (int) $y[1] > 2400;      // ค่าเดิมเป็น พ.ศ. → แก้เป็น ค.ศ.
                $line['changes'][$field] = ['kind' => $old === '' ? 'fill' : ($be && $old === $new ? 'fix' : ($old === $new ? 'same' : 'conflict')), 'old' => $old === '' ? '' : $raw,
                    'new' => (string) $val, 'value' => in_array($field, SheetUpdatePlan::DATE_FIELDS, true) ? $new : (string) $val, 'unsure' => false];
            }
            $lines[] = $line;
        }

        return AiUpdateJob::create(['user_id' => $u->id, 'employer_id' => $employerId, 'kind' => 'batch', 'status' => 'planned',
            'ai_doc_job_id' => $setId, 'file_name' => \Illuminate\Support\Str::limit($label, 150).' · '.__(':n people', ['n' => count($lines)]),
            'options' => $options, 'plan' => ['lines' => $lines]]);
    }
}
