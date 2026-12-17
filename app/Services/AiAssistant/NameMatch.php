<?php

namespace App\Services\AiAssistant;

use App\Models\Employee;
use App\Models\Employer;

/**
 * จับคู่ชื่อแบบคน (2026-12-17 เจ้าของ): ผู้ช่วย AI ค้นชื่อตรงตัวอักษรเกินไป — พิมพ์ผิด/ตกหล่น/เว้นวรรคต่าง/
 * พิมพ์ภาษาไทยแทนตัวย่ออังกฤษ ("ซีเคเอ็ม" = CKM) แล้วหาไม่เจอ
 * · ตัดคำนำหน้าบริษัท (บริษัท, จำกัด, Co., Ltd. ...) ช่องว่าง และเครื่องหมายออกก่อนเทียบ
 * · อ่านตัวอักษรอังกฤษที่สะกดเป็นไทยได้ (ซี เค เอ็ม → ckm) ทั้งในคำค้นและในชื่อที่บันทึกไว้
 * · ให้คะแนน 0..1: มีคำค้นอยู่ในชื่อ = สูง · ไม่ตรงก็ยังให้คะแนนจากระยะการพิมพ์ผิด (ทีละตัวอักษร รวมภาษาไทย)
 */
class NameMatch
{
    /** มั่นใจพอจะใช้เลย (ไม่ต้องถามกลับ) */
    public const SURE = 0.85;

    /** ต่ำกว่านี้ไม่นับว่าใกล้เคียง */
    public const NEAR = 0.6;

    /** คำในชื่อบริษัท/คำนำหน้าที่ไม่ใช้เทียบ (ทั้งคำเท่านั้น) */
    private const STOP = ['co', 'ltd', 'limited', 'company', 'public', 'pcl', 'thailand', 'corp', 'corporation', 'inc', 'part', 'partnership', 'mr', 'mrs', 'ms', 'miss'];

    /** ชื่อตัวอักษรอังกฤษที่พิมพ์เป็นไทย (ยาวก่อน) */
    private const LETTERS = ['ดับเบิลยู' => 'w', 'ดับบลิว' => 'w', 'ดับเบิ้ลยู' => 'w', 'เอ็กซ์' => 'x', 'เอ็กซ' => 'x', 'เอ็ม' => 'm', 'เอ็น' => 'n', 'เอฟ' => 'f',
        'เอช' => 'h', 'เอส' => 's', 'เอ็ส' => 's', 'แอล' => 'l', 'เอล' => 'l', 'อาร์' => 'r', 'คิว' => 'q', 'แซด' => 'z', 'วาย' => 'y', 'ซี' => 'c', 'บี' => 'b',
        'ดี' => 'd', 'อี' => 'e', 'จี' => 'g', 'ไอ' => 'i', 'เจ' => 'j', 'เค' => 'k', 'โอ' => 'o', 'พี' => 'p', 'ที' => 't', 'ยู' => 'u', 'วี' => 'v', 'เอ' => 'a'];

    /** ตัวแปรของชื่อที่ใช้เทียบ (ปกติ + แปลงตัวอักษรไทย→อังกฤษ) */
    public static function keys(?string ...$names): array
    {
        $out = [];
        foreach ($names as $n) {
            $n = self::norm((string) $n);
            if (mb_strlen($n) >= 2) {
                $out[] = $n;
                $l = self::letters($n);
                if ($l !== $n) {
                    $out[] = $l;
                }
            }
        }

        return array_values(array_unique($out));
    }

    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/\((ประเทศไทย|มหาชน|thailand)\)/u', ' ', $s);
        $s = preg_replace('/^\s*(บริษัท|ห้างหุ้นส่วนจำกัด|ห้างหุ้นส่วนสามัญ|ห้างหุ้นส่วน|หจก\.?|บจก\.?|นางสาว|นาง|นาย)\s*/u', '', $s);
        $s = preg_replace('/\s*(จำกัด|ประเทศไทย|มหาชน)\s*/u', ' ', $s);
        $tokens = preg_split('/[\s\p{P}\p{S}]+/u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_filter($tokens, fn ($t) => ! in_array($t, self::STOP, true)));
    }

    public static function letters(string $s): string
    {
        static $re = null;
        $re ??= '/'.implode('|', array_map(fn ($k) => preg_quote($k, '/'), array_keys(self::LETTERS))).'/u';

        return preg_replace_callback($re, fn ($m) => self::LETTERS[$m[0]], $s) ?? $s;
    }

    /** คะแนนความใกล้ของคำค้นกับชื่อหนึ่ง (0..1) */
    public static function score(string $query, array $keys): float
    {
        $best = 0.0;
        foreach (self::keys($query) as $q) {
            $ql = mb_strlen($q);
            foreach ($keys as $k) {
                $kl = mb_strlen($k);
                if ($k === $q) {
                    return 1.0;
                }
                if ($ql >= 2 && str_contains($k, $q)) {
                    $best = max($best, (str_starts_with($k, $q) ? 0.93 : 0.88) + 0.07 * $ql / max($kl, 1));

                    continue;
                }
                if ($kl >= 4 && str_contains($q, $k)) {
                    $best = max($best, 0.86);

                    continue;
                }
                // พิมพ์ผิด/ตกหล่น: เทียบทั้งชื่อ และเทียบเป็นช่วงในชื่อ (ชื่อยาว คำค้นสั้น)
                $sim = 1 - self::lev($q, $k) / max($ql, $kl);
                if ($ql >= 4 && $kl > $ql) {
                    $qa = mb_str_split($q);
                    $ka = mb_str_split($k);
                    for ($i = 0; $i + $ql - 1 <= $kl && $i < 60; $i++) {
                        foreach ([$ql - 1, $ql, $ql + 1] as $w) {
                            if ($w < 2 || $i + $w > $kl) {
                                continue;
                            }
                            $d = self::levArr($qa, array_slice($ka, $i, $w));
                            $sim = max($sim, (1 - $d / max($ql, $w)) * ($i === 0 ? 0.98 : 0.94));
                        }
                    }
                }
                // คำค้นสั้น (≤3 ตัว) ผิด 1 ตัว = ไม่เชื่อ (เช่น CKM กับ CKN คนละบริษัทได้)
                if ($ql <= 3) {
                    $sim *= 0.8;
                    if ($ql === 3 && $kl > 3) {                     // ตัวย่อ 3 ตัวผิด 1 ตัว → แค่ "ใกล้เคียง" ให้ถามกลับ
                        $sim = max($sim, (1 - self::lev($q, mb_substr($k, 0, 3)) / 3) * 0.95);
                    }
                }
                $best = max($best, $sim);
            }
        }

        return round(min(1.0, $best), 3);
    }

    /**
     * นายจ้างที่ชื่อใกล้คำค้น (ตามสิทธิ์ผู้ถาม) เรียงจากใกล้สุด → [[id, name, name_en, score, active_employees]]
     */
    public static function employers(string $q, int $limit = 5): array
    {
        $rows = Employer::query()->get(['id', 'employerNameTh', 'employerNameEn', 'name_suffix']);
        // ชื่อเรียกที่ผู้ใช้คนก่อนสอนไว้ (เลือกจากรายการตอน AI ถามกลับ) — ใช้ร่วมกันทุกคน 2026-12-17
        $alias = \App\Models\AiKnowledge::aliases()[self::norm($q)] ?? null;
        $scored = [];
        foreach ($rows as $e) {
            $s = $alias === $e->id ? 1.0 : self::score($q, self::keys($e->employerNameTh, $e->employerNameEn, $e->name_suffix));
            if ($s >= self::NEAR) {
                $scored[] = ['id' => $e->id, 'name' => $e->employerNameTh ?: $e->employerNameEn, 'name_en' => $e->employerNameEn, 'score' => $s];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $scored = array_slice($scored, 0, $limit);
        if ($scored) {
            $counts = Employee::query()->whereIn('employer_id', array_column($scored, 'id'))->whereNull('terminated_at')
                ->where(fn ($w) => $w->whereNotIn('status', ['registration_cancelled'])->orWhereNull('status'))
                ->selectRaw('employer_id, count(*) as n')->groupBy('employer_id')->pluck('n', 'employer_id');
            foreach ($scored as &$s) {
                $s['active_employees'] = (int) ($counts[$s['id']] ?? 0);
            }
        }

        return $scored;
    }

    /** ใช้ได้เลยไหม: อันดับ 1 มั่นใจ และทิ้งห่างอันดับ 2 */
    public static function sure(array $ranked): ?array
    {
        $a = $ranked[0] ?? null;
        $b = $ranked[1] ?? null;

        return $a && $a['score'] >= self::SURE && (! $b || $a['score'] - $b['score'] >= 0.06) ? $a : null;
    }

    /** ลูกจ้างที่ชื่อใกล้คำค้น (ตามสิทธิ์ผู้ถาม) → [[id, name, name_th, employer, score]] */
    public static function people(string $q, int $limit = 8, bool $withTrashed = false): array
    {
        $qq = Employee::query()->select(['id', 'employeeNameEn', 'employeeNameTh', 'name_suffix', 'employer_id', 'terminated_at', 'status'])
            ->with('employer:id,employerNameTh,employerNameEn');
        if ($withTrashed) {
            $qq->withTrashed();
        }
        $scored = [];
        foreach ($qq->cursor() as $e) {
            $s = self::score($q, self::keys($e->employeeNameEn, $e->employeeNameTh, $e->name_suffix));
            if ($s >= self::NEAR) {
                $scored[] = ['id' => $e->id, 'name' => $e->employeeNameEn ?: $e->employeeNameTh, 'name_th' => $e->employeeNameTh,
                    'employer' => $e->employer?->employerNameTh ?: $e->employer?->employerNameEn, 'status' => EmployeeQuery::statusText($e), 'score' => $s];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $limit);
    }

    private static function lev(string $a, string $b): int
    {
        return self::levArr(mb_str_split($a), mb_str_split($b));
    }

    /** ระยะแก้คำ (ทีละตัวอักษร รองรับภาษาไทย) */
    private static function levArr(array $a, array $b): int
    {
        $n = count($a);
        $m = count($b);
        if ($n === 0 || $m === 0) {
            return max($n, $m);
        }
        $prev = range(0, $m);
        for ($i = 1; $i <= $n; $i++) {
            $cur = [$i];
            for ($j = 1; $j <= $m; $j++) {
                $cur[$j] = min($prev[$j] + 1, $cur[$j - 1] + 1, $prev[$j - 1] + ($a[$i - 1] === $b[$j - 1] ? 0 : 1));
            }
            $prev = $cur;
        }

        return $prev[$m];
    }
}
