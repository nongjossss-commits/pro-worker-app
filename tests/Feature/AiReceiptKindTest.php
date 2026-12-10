<?php

namespace Tests\Feature;

use App\Services\AiAssistant\ReceiptKind;
use Tests\TestCase;

class AiReceiptKindTest extends TestCase
{
    public function test_guesses_work_type_from_fees_and_forms(): void
    {
        $this->assertSame('change_employer', ReceiptKind::guess(['kinds' => ['gov_receipt', 'gov_receipt'], 'items' => [100, 300], 'total' => 400])['kind']);
        $this->assertSame('mou_renew', ReceiptKind::guess(['kinds' => ['gov_receipt'], 'items' => [1800], 'total' => 1800])['kind']);
        $this->assertSame('notify_in', ReceiptKind::guess(['kinds' => ['bt55', 'bt_back'], 'items' => []])['kind']);
        $this->assertSame('mou_renew', ReceiptKind::guess(['kinds' => ['gov_receipt'], 'items' => [], 'total' => 1800])['kind']);
        // 100 อย่างเดียว = ขั้นแรกของได้ทั้งสองงาน → ไม่เดา
        $this->assertNull(ReceiptKind::guess(['kinds' => ['gov_receipt'], 'items' => [100], 'total' => 100]));
        $this->assertNull(ReceiptKind::guess(['kinds' => ['passport'], 'items' => []]));
    }

    public function test_warns_only_when_chosen_work_type_clearly_differs(): void
    {
        $change = ['kind' => 'change_employer', 'reason' => 'fee_300'];
        $mou = ['kind' => 'mou_renew', 'reason' => 'fee_1800'];
        $notify = ['kind' => 'notify_in', 'reason' => 'bt_forms'];
        $this->assertFalse(ReceiptKind::contradicts($change, 'เปลี่ยนนายจ้าง'));
        $this->assertTrue(ReceiptKind::contradicts($change, 'ต่ออายุ MOU'));
        $this->assertTrue(ReceiptKind::contradicts($mou, 'เปลี่ยนนายจ้าง'));
        $this->assertFalse(ReceiptKind::contradicts($notify, 'เปลี่ยนนายจ้าง (แจ้งเข้า)'));
        // ชื่อที่ไม่รู้จัก / ไม่ได้เลือก / เดาไม่ได้ → ไม่เตือน
        $this->assertFalse(ReceiptKind::contradicts($change, 'ขึ้นทะเบียนใหม่'));
        $this->assertFalse(ReceiptKind::contradicts($change, null));
        $this->assertFalse(ReceiptKind::contradicts(null, 'ต่ออายุ MOU'));
    }
}
