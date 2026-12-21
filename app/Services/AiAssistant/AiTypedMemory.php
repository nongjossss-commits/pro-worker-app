<?php

namespace App\Services\AiAssistant;

use App\Models\AiTypedValue;
use Illuminate\Support\Facades\Auth;

/**
 * จดจำการพิมพ์ในการ์ดร่างจาก AI (2026-12-21 เจ้าของ)
 * ค่าที่คนพิมพ์/แก้เองตอนยืนยัน → จำไว้ · ครั้งต่อไปกดช่องนั้นจะมีรายการให้เลือก (ใช้บ่อย/ล่าสุดก่อน)
 * จำเฉพาะช่องที่ค่าซ้ำกันได้ระหว่างลูกจ้าง — ไม่จำชื่อ เลขพาสปอร์ต เลข Work Permit เลขบัตร วันเกิด เบอร์โทร เลขบัญชี
 * (ค่าพวกนั้นเป็นของคนเดียว ถ้าเสนอให้เลือกอาจกรอกของคนอื่นผิดคนได้)
 */
class AiTypedMemory
{
    public const FIELDS = [
        // วันที่ที่มักเหมือนกันทั้งล็อต
        'visaExpiryDate', 'workPermitExpiryDate', 'visaEndorsementDate', 'workPermitIssueDate', 'startDate', 'ninetyDayReportDate',
        // ข้อความที่ซ้ำกันบ่อย
        'passport_issue_place', 'visaType', 'visa_issue_place', 'department', 'job_title', 'bank_name', 'name_list_number',
    ];

    public const SHOW = 8;        // แสดงต่อช่อง

    public const KEEP = 60;       // เก็บต่อช่องไม่เกินนี้ (ลบที่ไม่ได้ใช้นานที่สุด)

    /** หลังคนกดยืนยัน: ช่องที่ค่าต่างจากที่ AI อ่านได้ = คนพิมพ์เอง → จำ */
    public static function remember(array $aiFields, array $final): int
    {
        $n = 0;
        foreach (self::FIELDS as $f) {
            $v = trim((string) ($final[$f] ?? ''));
            if ($v === '' || mb_strlen($v) > 191) {
                continue;
            }
            if (trim((string) ($aiFields[$f] ?? '')) === $v) {
                continue;                                    // AI อ่านได้ตรงแล้ว ไม่ได้พิมพ์เอง
            }
            $row = AiTypedValue::firstOrNew(['field' => $f, 'value' => $v]);
            $row->uses = $row->exists ? $row->uses + 1 : 1;
            $row->last_used_at = now();
            $row->last_user_id = Auth::id();
            $row->save();
            $n++;
            $ids = AiTypedValue::where('field', $f)->orderByDesc('last_used_at')->skip(self::KEEP)->take(500)->pluck('id');
            if ($ids->isNotEmpty()) {
                AiTypedValue::whereIn('id', $ids)->delete();
            }
        }

        return $n;
    }

    /** [field => [value, …]] — ใช้บ่อยก่อน แล้วล่าสุดก่อน */
    public static function suggestions(): array
    {
        return AiTypedValue::whereIn('field', self::FIELDS)
            ->orderByDesc('uses')->orderByDesc('last_used_at')->get(['field', 'value'])
            ->groupBy('field')->map(fn ($g) => $g->take(self::SHOW)->pluck('value')->values()->all())->all();
    }

    public static function forget(string $field, string $value): bool
    {
        return (bool) AiTypedValue::where('field', $field)->where('value', $value)->delete();
    }
}
