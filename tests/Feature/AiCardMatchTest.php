<?php

namespace Tests\Feature;

use App\Services\AiAssistant\CardMatcher;
use App\Models\Employee;
use App\Models\EmployeeRequestNumber;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\ResolutionTab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 2026-12-09 — จับคู่ใบเสร็จ/ใบรับคำขอ (ตามเลขที่คำขอ) กับการ์ดงานที่เปิดอยู่
 * ลูกจ้างย้ายจากนายจ้างเก่า AAA มา BBB: เอกสารชื่อ AAA ห้ามเอาเลขคำขอไปลงการ์ดของ BBB
 */
class AiCardMatchTest extends TestCase
{
    use RefreshDatabase;

    private const AAA = '0135562026928';

    private const BBB = '0145563001031';

    private function card(array $o = []): array
    {
        return array_merge(['key' => 'item:1', 'menu' => 'workflow', 'work_type_id' => 3, 'employee_id' => 1, 'name' => 'AUNG THU MIN',
            'refs' => ['6920000085177', 'RA17609279281391657'], 'employer_id' => 20, 'employer_name' => 'BBB', 'employer_ids' => [self::BBB], 'request_no' => ''], $o);
    }

    private function doc(array $o = []): array
    {
        return array_merge(['employer_tax_ids' => [self::BBB], 'foreign_ref' => '6920000085177', 'name' => 'AUNGTHUMIN', 'kinds' => ['gov_receipt', 'gov_receipt'], 'total' => 400.0], $o);
    }

    public function test_change_employer_receipt_of_new_employer_fills_request_no(): void
    {
        $p = CardMatcher::plan(['69144400814344' => $this->doc()], [$this->card()])[0];
        $this->assertSame('certain', $p['level']);
        $this->assertSame(['set_request_no', 'attach'], $p['actions']);
        $this->assertContains('foreign_ref', $p['evidence']);
    }

    public function test_old_employer_document_never_writes_request_no(): void
    {
        $p = CardMatcher::plan(['69125200623574' => $this->doc(['employer_tax_ids' => [self::AAA], 'kinds' => ['temp_permit']])], [$this->card()])[0];
        $this->assertSame('old_employer', $p['level']);
        $this->assertSame(['attach'], $p['actions'], 'may be attached as history if a person ticks it, never the request no');
        $this->assertContains('doc_employer_differs', $p['notes']);
    }

    public function test_existing_request_no_on_card(): void
    {
        // ตรงกัน → แนบไฟล์อย่างเดียว
        $p = CardMatcher::plan(['69144400814344' => $this->doc()], [$this->card(['request_no' => '69144400814344'])])[0];
        $this->assertSame('certain', $p['level']);
        $this->assertSame(['attach'], $p['actions']);
        // ไม่ตรง แต่คนเดียวกัน นายจ้างตรง (เช่น บต.52/55 แจ้งเข้า หลังยื่นเปลี่ยนนายจ้าง) → ไม่ทับเลข แต่แนบไฟล์ได้
        $p = CardMatcher::plan(['69155200377787' => $this->doc()], [$this->card(['request_no' => '69144400814344'])])[0];
        $this->assertSame('other_request', $p['level']);
        $this->assertSame(['attach'], $p['actions']);
        // ไม่ตรง และยืนยันตัวคนไม่ได้ → ไม่ทำอะไร
        $p = CardMatcher::plan(['69155200377787' => $this->doc(['foreign_ref' => '', 'name' => 'AUNG TU MYIN'])], [$this->card(['request_no' => '69144400814344'])])[0];
        $this->assertSame('conflict', $p['level']);
        $this->assertSame([], $p['actions']);
    }

    public function test_unreadable_employer_or_loose_name_asks_human(): void
    {
        $p = CardMatcher::plan(['69144400814344' => $this->doc(['employer_tax_ids' => []])], [$this->card()])[0];
        $this->assertSame('probable', $p['level']);
        $this->assertContains('doc_employer_unreadable', $p['notes']);

        $p = CardMatcher::plan(['69144400814344' => $this->doc(['foreign_ref' => '', 'name' => 'AUNG TU MYIN'])], [$this->card()])[0];
        $this->assertSame('probable', $p['level']);
    }

    public function test_two_possible_cards_or_nobody(): void
    {
        $cards = [$this->card(), $this->card(['key' => 'item:2', 'employee_id' => 2, 'name' => 'AUNG THU MIN', 'refs' => []])];
        $p = CardMatcher::plan(['69144400814344' => $this->doc(['foreign_ref' => ''])], $cards)[0];
        $this->assertSame('ambiguous', $p['level']);
        $this->assertCount(2, $p['candidates']);
        // เลข RA ชี้คนเดียวชัด → ไม่กำกวม
        $p = CardMatcher::plan(['69144400814344' => $this->doc()], $cards)[0];
        $this->assertSame('certain', $p['level']);

        $p = CardMatcher::plan(['69144400814344' => $this->doc(['foreign_ref' => '6999999999999', 'name' => 'SOMEONE ELSE'])], $cards)[0];
        $this->assertSame('none', $p['level']);
        $this->assertContains('not_found', $p['notes']);
    }

    public function test_loads_open_cards_from_workflow_and_resolution_tabs(): void
    {
        $bbb = Employer::factory()->create(['employerId' => self::BBB]);
        $e = Employee::factory()->create(['employer_id' => $bbb->id, 'employeeNameEn' => 'AUNG THU MIN', 'employee_id_number' => '6920000085177']);
        $order = ProductionOrder::create(['employer_id' => $bbb->id, 'status' => 'pending', 'type' => 'employer']);
        ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $e->id, 'status' => 'pending']);
        $done = ProductionOrder::create(['employer_id' => $bbb->id, 'status' => 'completed', 'type' => 'employer']);
        ProductionItem::create(['production_order_id' => $done->id, 'employee_id' => $e->id, 'status' => 'completed']);

        $cards = CardMatcher::cards('workflow', $bbb->id);
        $this->assertCount(1, $cards, 'completed jobs are not offered');
        $this->assertContains(self::BBB, $cards[0]['employer_ids']);
        $this->assertSame('certain', CardMatcher::plan(['69144400814344' => $this->doc()], $cards)[0]['level']);
        $this->assertCount(0, CardMatcher::cards('pre_production', $bbb->id));

        $tab = ResolutionTab::create(['name' => 'ลงทะเบียน', 'type' => 'registration', 'slug' => 'reg-test']);
        $e->update(['resolution_tab_id' => $tab->id]);
        EmployeeRequestNumber::create(['employee_id' => $e->id, 'resolution_tab_id' => $tab->id, 'request_number' => '6812 5200 623574']);
        $cards = CardMatcher::cards('registration', $bbb->id);
        $this->assertSame('68125200623574', $cards[0]['request_no']);
        $this->assertCount(0, CardMatcher::cards('renewal', $bbb->id));
    }

    public function test_bt52_with_several_people_is_split_per_person_by_work_permit(): void
    {
        $cards = [
            $this->card(['key' => 'item:1', 'employee_id' => 1, 'name' => 'THIDAR SOE', 'refs' => ['0569030010640']]),
            $this->card(['key' => 'item:2', 'employee_id' => 2, 'name' => 'EI PHYU THEINT', 'refs' => ['0569030003762']]),
        ];
        $g = ['employer_tax_ids' => [self::BBB], 'foreign_ref' => '', 'name' => '', 'kinds' => ['bt52', 'bt_back'], 'people' => [
            ['name' => 'EI PHYU THEINT', 'work_permit' => '0569030003762', 'passport' => ''],
            ['name' => 'HNIN NANDAR YI', 'work_permit' => '2506630246344', 'passport' => 'CC8399753'],
            ['name' => 'THIDAR SOE', 'work_permit' => '0569030010640', 'passport' => 'MK571760'],
        ]];
        $p = collect(CardMatcher::plan(['69155200377787' => $g], $cards));
        $this->assertCount(3, $p);
        $this->assertSame(['certain', 'none', 'certain'], $p->pluck('level')->all());
        $this->assertSame([2, null, 1], $p->map(fn ($l) => $l['card']['employee_id'] ?? null)->all());
        $this->assertContains('shared_form', $p[0]['notes']);
    }

    public function test_appointment_slip_fills_empty_appointment_only(): void
    {
        $doc = $this->doc(['kinds' => ['appointment'], 'appointment' => ['date' => '2026-12-18', 'time' => '11:00', 'location' => 'Nonthaburi']]);
        $p = CardMatcher::plan(['69125300235853' => $doc], [$this->card()])[0];
        $this->assertContains('set_appointment', $p['actions']);
        $p = CardMatcher::plan(['69125300235853' => $doc], [$this->card(['appointment' => '2026-12-01 09:00'])])[0];
        $this->assertNotContains('set_appointment', $p['actions']);
    }
}
