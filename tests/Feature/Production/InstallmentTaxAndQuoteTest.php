<?php

namespace Tests\Feature\Production;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\FinancialTransaction;
use App\Models\ProductionFinancialGroup;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-11-30: each installment has its own VAT / WHT for the documents made
 * from it; the tab's settings are for the Document Center (and are copied onto
 * new installments). The amounts an installment collects never change. The
 * Document Center can make a quotation from the price tiers (people per tier,
 * or employees picked by name).
 */
class InstallmentTaxAndQuoteTest extends TestCase
{
    use RefreshDatabase;

    private ProductionOrder $order;
    private ProductionFinancialGroup $group;
    private Employer $employer;
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $this->actingAs($u);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->employer = Employer::factory()->create();
        $this->order = ProductionOrder::create([
            'employer_id' => $this->employer->id,
            'work_type_id' => WorkType::create(['name' => 'Job', 'slug' => 'job-' . uniqid()])->id,
            'status' => 'active', 'project_name' => 'Quoted job',
        ]);
        foreach (range(1, 3) as $i) {
            $this->ids[] = ProductionItem::create([
                'production_order_id' => $this->order->id,
                'employee_id' => Employee::factory()->create(['employer_id' => $this->employer->id, 'employeeNameEn' => "TAXPERSON {$i}"])->id,
                'status' => 'pending',
            ])->id;
        }
        $this->group = $this->order->financialGroups()->create(['name' => 'G', 'financial_data' => [
            'pricing_mode' => 'per_head',
            'pricing_tiers' => [['id' => 'tA', 'price' => 1000, 'note' => 'MOU', 'item_ids' => []], ['id' => 'tB', 'price' => 2500, 'note' => 'ม.64', 'item_ids' => []]],
            'vat_enabled' => true, 'vat_included' => false, 'vat_rate' => 7, 'wht_enabled' => true, 'wht_rate' => 3,
        ]]);
    }

    private function bill(float $amount = 1000): FinancialTransaction
    {
        $id = $this->postJson("/production/{$this->order->id}/transactions", [
            'amount' => $amount, 'type' => 'installment', 'financial_group_id' => $this->group->id,
            'item_ids' => [$this->ids[0]], 'item_tiers' => [$this->ids[0] => ['tier' => 'tA', 'price' => 1000]],
        ])->assertOk()->json('transaction.id');

        return FinancialTransaction::findOrFail($id);
    }

    private function doc(string $query): string
    {
        return $this->get("/production/{$this->order->id}/documents/invoice?group_id={$this->group->id}&{$query}")->assertOk()->getContent();
    }

    public function test_a_new_installment_starts_with_the_tabs_tax_and_its_documents_use_its_own(): void
    {
        $bill = $this->bill();
        $this->assertSame(['vat_enabled' => true, 'vat_included' => false, 'vat_rate' => 7.0, 'wht_enabled' => true, 'wht_rate' => 3.0], $bill->fresh()->taxSettings());

        // this installment: no VAT, WHT 5 % — the amounts it collects stay as they are
        $this->postJson("/production/transactions/{$bill->id}", [
            'tax_vat_enabled' => '0', 'tax_vat_included' => '0', 'tax_vat_rate' => '7', 'tax_wht_enabled' => '1', 'tax_wht_rate' => '5',
        ])->assertOk();
        $fresh = $bill->fresh();
        $this->assertSame([false, true, 5.0], [$fresh->tax_vat_enabled, $fresh->tax_wht_enabled, (float) $fresh->tax_wht_rate]);
        $this->assertSame(1000.0, (float) $fresh->amount);
        $this->assertSame('pending', $fresh->status);

        // its invoice (from the installment): no VAT, WHT 5 % of 1,000
        $own = $this->doc("transaction_ids={$bill->id}&tax_from=bill");
        $this->assertStringNotContainsString('VAT (7%)', $own);
        $this->assertStringContainsString('Less WHT (5% on Service)', $own);
        $this->assertStringContainsString('-50.00', $own);
        // the Document Center's invoice of the same installment: the tab's settings (VAT 7 %, WHT 3 %)
        $central = $this->doc("transaction_ids={$bill->id}");
        $this->assertStringContainsString('VAT (7%)', $central);
        $this->assertStringContainsString('1,070.00', $central);
        $this->assertStringContainsString('Less WHT (3% on Service)', $central);

        // a receipt of one payment = a document of the installment
        $this->postJson("/production/transactions/{$bill->id}/payments", ['amount' => 1000, 'paid_at' => now()->toDateString()])->assertOk();
        $pay = $bill->fresh()->payments()->firstOrFail();
        $receipt = $this->get("/production/{$this->order->id}/documents/payment/{$pay->id}/receipt")->assertOk()->getContent();
        $this->assertStringNotContainsString('VAT (7%)', $receipt);
        $this->assertStringContainsString('Less WHT (5% on Service)', $receipt);
    }

    public function test_changing_the_tabs_tax_later_leaves_existing_installments_alone(): void
    {
        $bill = $this->bill();
        $before = $this->doc("transaction_ids={$bill->id}&tax_from=bill");
        $data = $this->group->fresh()->financial_data;
        $data['vat_enabled'] = false;
        $data['wht_enabled'] = false;
        $this->group->update(['financial_data' => $data]);
        $this->assertSame($before, $this->doc("transaction_ids={$bill->id}&tax_from=bill"), 'the installment keeps the tax it had');
        // a new one starts with the new settings
        $this->assertFalse($this->bill()->fresh()->taxSettings()['vat_enabled']);
    }

    /**
     * The deploy copies the tab's settings onto every existing installment
     * (taxColumnsFrom) — its documents must come out exactly as before, for
     * every kind of setting, including a tab that never saved any.
     */
    public function test_the_copied_settings_print_exactly_what_the_tabs_settings_printed(): void
    {
        $variants = [
            [],
            ['vat_enabled' => false],
            ['vat_enabled' => true, 'vat_included' => true, 'vat_rate' => 7],
            ['vat_enabled' => true, 'vat_rate' => 10, 'wht_enabled' => true, 'wht_rate' => 5],
            ['vat_enabled' => true, 'vat_rate' => '', 'wht_enabled' => true, 'wht_rate' => null],
        ];
        foreach ($variants as $i => $tax) {
            $data = array_merge(['pricing_mode' => 'per_head', 'pricing_tiers' => $this->group->financial_data['pricing_tiers']], $tax);
            $this->group->update(['financial_data' => $data]);
            $bill = FinancialTransaction::create(['production_order_id' => $this->order->id, 'production_financial_group_id' => $this->group->id,
                'type' => 'installment', 'amount' => 1234.5, 'status' => 'pending']);
            $bill->forceFill(FinancialTransaction::taxColumnsFrom($data))->save();
            $this->assertSame(
                $this->doc("transaction_ids={$bill->id}"),
                $this->doc("transaction_ids={$bill->id}&tax_from=bill"),
                'variant ' . $i
            );
        }
    }

    public function test_quotation_from_the_price_tiers(): void
    {
        $emps = ProductionItem::whereIn('id', $this->ids)->pluck('employee_id')->all();
        $stranger = Employee::factory()->create(['employeeNameEn' => 'NOT OF THIS EMPLOYER'])->id;
        $quote = base64_encode(json_encode(['lines' => [
            ['tier' => 'tA', 'qty' => 3, 'employees' => []],                          // 3 × 1,000
            ['tier' => 'tB', 'qty' => 0, 'employees' => [$emps[0], $emps[1], $stranger]], // 2 picked × 2,500 (the stranger is ignored)
            ['tier' => 'nope', 'qty' => 9, 'employees' => []],                       // not a tier of this tab
        ]]));
        $html = $this->get("/production/{$this->order->id}/documents/quotation?group_id={$this->group->id}&mode=service_only&include_employee_list=1&quote=" . urlencode($quote))->assertOk()->getContent();
        $this->assertStringContainsString('3 Employees @', $html);
        $this->assertStringContainsString('2 Employees @', $html);
        $this->assertStringContainsString('(MOU)', $html);
        $this->assertStringContainsString('(ม.64)', $html);
        $this->assertStringContainsString('8,000.00', $html);              // 3,000 + 5,000 before tax
        $this->assertStringContainsString('VAT (7%)', $html);              // the tab's tax settings
        $this->assertStringContainsString('8,560.00', $html);
        $this->assertStringContainsString('TAXPERSON 1', $html);           // the list of the people picked
        $this->assertStringContainsString('TAXPERSON 2', $html);
        $this->assertStringNotContainsString('TAXPERSON 3', $html);
        $this->assertStringNotContainsString('NOT OF THIS EMPLOYER', $html);

        // without a total: per-head rates
        $rates = $this->get("/production/{$this->order->id}/documents/quotation?group_id={$this->group->id}&mode=service_only&show_total=0&quote=" . urlencode($quote))->assertOk()->getContent();
        $this->assertStringContainsString('/ head', $rates);
    }
}
