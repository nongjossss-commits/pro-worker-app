<?php

namespace App\Services\AiAssistant;

/**
 * เดาว่าชุดเอกสาร (ตามเลขที่คำขอ) เป็นงานประเภทไหน จากความรู้ที่เจ้าของยืนยันแล้ว
 * (docs/ai-knowledge/e-workpermit.md):
 *  - ขอเปลี่ยนนายจ้าง: ใบเสร็จ 100 + 300 (สลิป 410)
 *  - แจ้งเข้า (หลังเปลี่ยนนายจ้าง): บต.52 / บต.55 / บต.56 ใบรับเรื่องการแจ้ง
 *  - ต่ออายุ MOU: ใบเสร็จ 100 ก่อน แล้วตามด้วย 1,800 (สลิป 1,810)
 * ใบเสร็จ 100 ใบเดียวบอกไม่ได้ (เป็นขั้นแรกได้ทั้งสองงาน) → ไม่เดา
 * ใช้เตือนเท่านั้น ไม่บล็อกการบันทึก — คนเป็นคนตัดสิน
 */
class ReceiptKind
{
    public const KEYWORDS = [
        'change_employer' => ['เปลี่ยนนายจ้าง', 'change employer', 'change of employer'],
        'notify_in' => ['เปลี่ยนนายจ้าง', 'แจ้งเข้า', 'change employer', 'change of employer'],
        'mou_renew' => ['ต่ออายุ', 'renew', 'mou'],
    ];

    /** @return array{kind: string, reason: string}|null */
    public static function guess(array $g): ?array
    {
        $kinds = $g['kinds'] ?? [];
        if (array_intersect($kinds, ['bt52', 'bt55', 'notice_receipt'])) {
            return ['kind' => 'notify_in', 'reason' => 'bt_forms'];
        }
        $amounts = array_map(fn ($a) => (int) round((float) $a), $g['items'] ?? []);
        if (! $amounts && ! empty($g['total'])) {
            $amounts = [(int) round((float) $g['total'])];
        }
        if (in_array(300, $amounts, true) || in_array(400, $amounts, true)) {
            return ['kind' => 'change_employer', 'reason' => 'fee_300'];
        }
        if (in_array(1800, $amounts, true) || in_array(1900, $amounts, true)) {
            return ['kind' => 'mou_renew', 'reason' => 'fee_1800'];
        }

        return null;
    }

    /** ชื่อประเภทงานที่เลือกไว้ ไม่เข้ากับที่เอกสารบอก? (ชื่อว่าง / ไม่รู้จัก = ไม่เตือน) */
    public static function contradicts(?array $guess, ?string $workTypeName): bool
    {
        if (! $guess || ! $workTypeName) {
            return false;
        }
        $name = mb_strtolower($workTypeName);
        $known = collect(self::KEYWORDS)->flatten()->contains(fn ($k) => str_contains($name, $k));
        if (! $known) {
            return false;
        }

        return ! collect(self::KEYWORDS[$guess['kind']])->contains(fn ($k) => str_contains($name, $k));
    }
}
