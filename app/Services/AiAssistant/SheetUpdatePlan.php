<?php

namespace App\Services\AiAssistant;

use App\Models\Employee;
use Illuminate\Support\Collection;

/**
 * ผู้ช่วย AI — อัปเดตลูกจ้างจาก Excel: จับคู่คนทีละแถว + ทำแผนว่าจะเปลี่ยนอะไร (ยังไม่บันทึก)
 *
 * กฎเหล็ก (โปรแกรมบังคับ ไม่ให้ AI ตัดสินเอง):
 *  1) Excel ว่าง → ไม่แตะข้อมูลในระบบเลย (ห้ามลบ)
 *  2) ระบบว่าง + Excel มีค่า → "เติม" ได้ เฉพาะคนที่จับคู่ได้ "แน่นอน"
 *  3) ค่าเท่ากัน → "ตรงแล้ว" ไม่ทำอะไร
 *  4) ค่าไม่เท่ากัน → "ขัดแย้ง" ไม่ทำเอง ต้องให้คนเลือกทีละจุด
 *  5) หาไม่เจอ → ไม่สร้างลูกจ้างใหม่ แค่รายงาน
 */
class SheetUpdatePlan
{
    /** เลขที่ระบุตัวคนได้ (ตรงกัน = หลักฐานแข็ง) */
    public const STRONG = ['employeePassport', 'employeeWorkPermit', 'employee_id_number', 'pinkCardNo', 'tax_id_number', 'social_security_number', 'employer_employee_id'];

    /** ช่องที่ยอมให้เติม/แก้จาก Excel */
    public const UPDATABLE = ['employer_employee_id', 'department', 'job_title', 'startDate', 'employeeDob', 'employeePassport', 'passportExpiryDate',
        'visaExpiryDate', 'employeeWorkPermit', 'workPermitExpiryDate', 'social_security_number', 'tax_id_number', 'pinkCardNo', 'employee_id_number',
        'ninetyDayReportDate', 'bank_account_number', 'employeePhone'];

    public const DATE_FIELDS = ['startDate', 'employeeDob', 'passportExpiryDate', 'visaExpiryDate', 'workPermitExpiryDate', 'ninetyDayReportDate'];

    /** ทำให้ค่าเทียบกันได้ (ตัดช่องว่าง/ขีด ตัวพิมพ์ใหญ่ วันที่เป็น Y-m-d) */
    public static function canon(string $field, $value): string
    {
        $v = trim((string) ($value ?? ''));
        if ($v === '' || in_array(mb_strtolower($v), ['-', 'n/a', 'na', 'null', '0', 'no card', 'no passport', 'ไม่มี'], true)) {
            return '';
        }
        if (in_array($field, self::DATE_FIELDS, true)) {
            return SheetMapper::date(substr($v, 0, 10)) ?? SheetMapper::date($v) ?? '';
        }
        if ($field === 'employeeNameEn') {
            return trim(preg_replace('/\s+/', ' ', preg_replace('/^(MR|MRS|MISS|MS)\.?\s*/i', '', mb_strtoupper($v))));
        }
        if (in_array($field, ['department', 'job_title'], true)) {
            return preg_replace('/\s+/u', ' ', $v);
        }

        return mb_strtoupper(preg_replace('/[\s\-]/u', '', $v));
    }

    /** ชื่อคล้ายกันแค่ไหน (0–1) ทนสะกดผิด/สลับลำดับ/คำนำหน้า */
    public static function nameScore(string $a, string $b): float
    {
        $ta = array_values(array_filter(explode(' ', self::canon('employeeNameEn', $a))));
        $tb = array_values(array_filter(explode(' ', self::canon('employeeNameEn', $b))));
        if (! $ta || ! $tb) {
            return 0;
        }
        $best = function ($x, $ys) {
            $m = 0;
            foreach ($ys as $y) {
                similar_text($x, $y, $p);
                $m = max($m, $p / 100);
            }

            return $m;
        };
        [$s, $l] = count($ta) <= count($tb) ? [$ta, $tb] : [$tb, $ta];
        $word = array_sum(array_map(fn ($x) => $best($x, $l), $s)) / count($s);
        similar_text(implode('', $ta), implode('', $tb), $whole);

        return round(max($word, $whole / 100), 2);
    }

    /**
     * @param  array  $mapping  [column index => field]
     * @param  Collection  $scope  ลูกจ้างของนายจ้างที่เลือก
     * @param  Collection  $others  ลูกจ้างของนายจ้างอื่นที่ผู้ใช้มองเห็น (ไว้เตือน ไม่แก้)
     */
    public static function build(array $rows, array $mapping, Collection $scope, Collection $others): array
    {
        $index = self::index($scope);
        $otherIndex = self::index($others);
        $result = [];
        foreach ($rows as $n => $row) {
            $x = [];
            foreach ($mapping as $col => $field) {
                if ($field) {
                    $x[$field] = trim((string) ($row[$col] ?? ''));
                }
            }
            if (! array_filter($x, fn ($v) => $v !== '')) {
                continue;
            }
            $m = self::match($x, $index, $scope);
            $line = ['row' => $n, 'excel' => $x, 'match' => $m['level'], 'employee_id' => $m['id'], 'evidence' => $m['evidence'],
                'candidates' => $m['candidates'], 'changes' => []];
            if ($m['level'] === 'none') {
                $o = self::match($x, $otherIndex, $others);
                if (in_array($o['level'], ['certain', 'probable'], true)) {
                    $line['match'] = 'other_employer';
                    $line['other_employee_id'] = $o['id'];
                }
            }
            if ($m['id']) {
                $e = $scope->firstWhere('id', $m['id']);
                foreach ($x as $field => $val) {
                    if (! in_array($field, self::UPDATABLE, true)) {
                        continue;
                    }
                    $new = self::canon($field, $val);
                    $old = self::canon($field, $e->{$field} ?? '');
                    if ($new === '') {
                        continue;                                  // กฎ 1: Excel ว่าง → ไม่แตะ
                    }
                    if ($old === '') {
                        $kind = 'fill';                            // กฎ 2
                    } elseif ($old === $new) {
                        $kind = 'same';                            // กฎ 3
                    } else {
                        $kind = 'conflict';                        // กฎ 4
                    }
                    $line['changes'][$field] = ['kind' => $kind, 'old' => self::display($field, $e->{$field} ?? ''), 'new' => self::display($field, $val), 'value' => $new];
                }
            }
            $result[] = $line;
        }

        return $result;
    }

    private static function display(string $field, $v): string
    {
        if (in_array($field, self::DATE_FIELDS, true)) {
            return self::canon($field, $v);
        }

        return trim((string) ($v ?? ''));
    }

    private static function index(Collection $emps): array
    {
        $idx = [];
        foreach ($emps as $e) {
            foreach (self::STRONG as $f) {
                $v = self::canon($f, $e->{$f} ?? '');
                if ($v !== '' && strlen($v) >= 5) {
                    $idx[$f][$v][] = $e->id;
                }
            }
        }

        return $idx;
    }

    /** จับคู่แถวหนึ่ง → certain / probable / ambiguous / none */
    private static function match(array $x, array $idx, Collection $emps): array
    {
        $hits = [];   // employee id => [ช่องที่ตรง]
        foreach (self::STRONG as $f) {
            $v = self::canon($f, $x[$f] ?? '');
            if ($v === '' || strlen($v) < 5) {
                continue;
            }
            foreach ($idx[$f][$v] ?? [] as $id) {
                $hits[$id][] = $f;
            }
        }
        $none = ['level' => 'none', 'id' => null, 'evidence' => [], 'candidates' => []];
        if (! $hits) {
            // ไม่มีเลขตรงเลย: ลองชื่อ + วันเกิด → แค่ "เสนอ" ไม่ทำอะไร
            $name = $x['employeeNameEn'] ?? '';
            $dob = self::canon('employeeDob', $x['employeeDob'] ?? '');
            if ($name !== '') {
                $c = $emps->filter(fn ($e) => self::nameScore($name, $e->employeeNameEn ?? '') >= 0.85
                    && ($dob === '' || self::canon('employeeDob', $e->employeeDob ?? '') === $dob))->pluck('id')->take(3)->values()->all();
                if ($c) {
                    return ['level' => 'ambiguous', 'id' => null, 'evidence' => ['name' . ($dob ? '+dob' : '')], 'candidates' => $c];
                }
            }

            return $none;
        }
        if (count($hits) > 1) {
            return ['level' => 'ambiguous', 'id' => null, 'evidence' => [], 'candidates' => array_keys($hits)];
        }
        $id = array_key_first($hits);
        $e = $emps->firstWhere('id', $id);
        $ev = $hits[$id];
        // เลขสำคัญที่ "ขัดกัน" (มีทั้งสองฝั่งแต่ไม่เท่ากัน) — เล่ม/ใบใหม่ หรือคนละคน
        $clash = [];
        foreach (self::STRONG as $f) {
            $a = self::canon($f, $x[$f] ?? '');
            $b = self::canon($f, $e->{$f} ?? '');
            if ($a !== '' && $b !== '' && $a !== $b && ! in_array($f, $ev, true)) {
                $clash[] = $f;
            }
        }
        $ns = isset($x['employeeNameEn']) && $x['employeeNameEn'] !== '' ? self::nameScore($x['employeeNameEn'], $e->employeeNameEn ?? '') : null;
        $dobOk = ($d = self::canon('employeeDob', $x['employeeDob'] ?? '')) !== '' && $d === self::canon('employeeDob', $e->employeeDob ?? '');
        if ($ns !== null) {
            $ev[] = 'name:' . $ns;
        }
        if ($dobOk) {
            $ev[] = 'dob';
        }
        $strong = count($hits[$id]);
        $certain = ($strong >= 2 || ($strong === 1 && (($ns !== null && $ns >= 0.8) || $dobOk))) && count($clash) <= 1 && ($ns === null || $ns >= 0.5);
        $level = $certain ? 'certain' : 'probable';

        return ['level' => $level, 'id' => $id, 'evidence' => array_merge($ev, array_map(fn ($c) => 'clash:' . $c, $clash)), 'candidates' => []];
    }
}
