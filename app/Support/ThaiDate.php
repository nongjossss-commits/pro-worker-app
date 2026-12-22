<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * อ่านวันที่ที่คนพิมพ์ / AI ส่งมา → Y-m-d (2026-12-21)
 * รองรับ 2026-12-25 · 25/12/2026 · 25/12/2569 · 25 ธันวาคม 2026 · 25 ธ.ค. 69 · 25 Dec 2026 · Dec 25, 2026
 * ไม่มีปี → ปีนี้ (ถ้าวันนั้นผ่านไปเกิน 2 เดือนแล้ว → ปีหน้า) · อ่านไม่ออก → null (ห้ามเดา)
 */
class ThaiDate
{
    private const MONTHS = [
        'มกราคม' => 1, 'กุมภาพันธ์' => 2, 'มีนาคม' => 3, 'เมษายน' => 4, 'พฤษภาคม' => 5, 'มิถุนายน' => 6,
        'กรกฎาคม' => 7, 'สิงหาคม' => 8, 'กันยายน' => 9, 'ตุลาคม' => 10, 'พฤศจิกายน' => 11, 'ธันวาคม' => 12,
        'ม.ค.' => 1, 'ก.พ.' => 2, 'มี.ค.' => 3, 'เม.ย.' => 4, 'พ.ค.' => 5, 'มิ.ย.' => 6,
        'ก.ค.' => 7, 'ส.ค.' => 8, 'ก.ย.' => 9, 'ต.ค.' => 10, 'พ.ย.' => 11, 'ธ.ค.' => 12,
        'มค' => 1, 'กพ' => 2, 'มีค' => 3, 'เมย' => 4, 'พค' => 5, 'มิย' => 6, 'กค' => 7, 'สค' => 8, 'กย' => 9, 'ตค' => 10, 'พย' => 11, 'ธค' => 12,
        'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6, 'july' => 7,
        'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    public static function parse(?string $v, ?Carbon $today = null): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $today ??= now();
        if (preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})/', $v, $m)) {
            return self::make((int) $m[3], (int) $m[2], (int) $m[1]);
        }
        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})(?:[\/\-.](\d{2,4}))?$/', $v, $m)) {
            return self::make((int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : null, $today);
        }
        $low = mb_strtolower($v);
        $month = null;
        $pos = null;
        foreach (self::MONTHS as $name => $no) {          // ชื่อยาวก่อน (เรียงไว้แล้ว) → "มี.ค." ไม่ชน "มีนาคม"
            $p = mb_strpos($low, $name);
            if ($p !== false) {
                $month = $no;
                $pos = $p;
                break;
            }
        }
        if (! $month) {
            return null;
        }
        $before = mb_substr($low, 0, $pos);
        $after = mb_substr($low, $pos);
        if (preg_match('/(\d{1,2})\D*$/u', $before, $d)) {            // 25 ธันวาคม 2026
            $day = (int) $d[1];
            $year = preg_match('/(\d{2,4})/', preg_replace('/^\D+/u', '', $after), $y) ? (int) $y[1] : null;
        } elseif (preg_match('/^\D+(\d{1,2})(?:\D+(\d{2,4}))?/u', $after, $d)) {   // Dec 25, 2026
            $day = (int) $d[1];
            $year = isset($d[2]) ? (int) $d[2] : null;
        } else {
            return null;
        }

        return self::make($day, $month, $year, $today);
    }

    private static function make(int $d, int $m, ?int $y, ?Carbon $today = null): ?string
    {
        if ($y === null) {
            $today ??= now();
            $y = $today->year;
            if (checkdate($m, $d, $y) && Carbon::create($y, $m, $d)->lt($today->copy()->subMonths(2)->startOfDay())) {
                $y++;
            }
        } elseif ($y < 100) {
            $y = $y >= 50 ? 2500 + $y : 2000 + $y;      // 69 = พ.ศ. 2569 · 26 = ค.ศ. 2026
        }
        if ($y > 2400) {
            $y -= 543;
        }

        return checkdate($m, $d, $y) && $y > 1900 && $y < 2100 ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }
}
