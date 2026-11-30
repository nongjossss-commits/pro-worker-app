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
use App\Services\FinancialStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-11-30: price tiers are only the price options of a finance tab. Every
 * employee of the job card can go on an installment straight away; each one's
 * tier is picked on the bill — then or later. Someone put in a tier before
 * keeps that tier (and price); bills issued before keep their prices.
 */
class PriceTiersPickedOnBillTest extends TestCase
{
    use RefreshDatabase;

    private ProductionOrder $order;
    private ProductionFinancialGroup $group;
    private Employer $employer;
    /** @var int[] item ids */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $user = User::factory()->create();
        $user->assignRole('super-admin');
        $this->actingAs($user);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);

        $this->employer = Employer::factory()->create();
        $this->order = ProductionOrder::create([
            'employer_id' => $this->employer->id,
            'work_type_id' => WorkType::create(['name' => 'Job', 'slug' => 'job-' . uniqid()])->id,
            'status' => 'active',
        ]);
        foreach (range(1, 4) as $i) {
            $this->ids[] = ProductionItem::create([
                'production_order_id' => $this->order->id,
                'employee_id' => Employee::factory()->create(['employer_id' => $this->employer->id, 'employeeNameEn' => "WORKER {$i}"])->id,
                'status' => 'pending',
            ])->id;
        }
        // two price options — WORKER 4 was put in the 1,500 tier before (the old way)
        $this->group = $this->order->financialGroups()->create(['name' => 'G', 'financial_data' => [
            'pricing_mode' => 'per_head',
            'pricing_tiers' => [
                ['id' => 'tA', 'price' => 1500, 'note' => 'MOU', 'item_ids' => [$this->ids[3]]],
                ['id' => 'tB', 'price' => 2000, 'note' => 'มาตรา 64', 'item_ids' => []],
            ],
        ]]);
    }

    private function create(array $payload)
    {
        return $this->postJson("/production/{$this->order->id}/transactions", array_merge([
            'type' => 'installment', 'financial_group_id' => $this->group->id,
        ], $payload));
    }

    private function prices(FinancialTransaction $bill): array
    {
        return $bill->fresh()->items->mapWithKeys(fn ($i) => [$i->id => [
            $i->pivot->unit_price === null ? null : (float) $i->pivot->unit_price, $i->pivot->price_tier_id,
        ]])->all();
    }

    public function test_employees_go_on_an_installment_without_a_tier_and_get_their_price_then_or_later(): void
    {
        // WORKER 1 → tB, WORKER 2 → no price yet, WORKER 4 → (not picked) keeps the tier from before
        $id = $this->create([
            'amount' => 3500, 'item_ids' => [$this->ids[0], $this->ids[1], $this->ids[3]],
            'item_tiers' => [$this->ids[0] => ['tier' => 'tB', 'price' => 2000], $this->ids[1] => ['tier' => '', 'price' => 0]],
        ])->assertOk()->json('transaction.id');
        $bill = FinancialTransaction::findOrFail($id);
        $this->assertSame([
            $this->ids[0] => [2000.0, 'tB'],
            $this->ids[1] => [null, null],
            $this->ids[3] => [1500.0, 'tA'],
        ], $this->prices($bill));

        // the price of WORKER 2 picked later (Payment History → Edit Employees)
        $this->postJson("/production/transactions/{$bill->id}", [
            'sync_items' => 1, 'item_ids' => [$this->ids[0], $this->ids[1], $this->ids[3]], 'amount' => 5000,
            'item_tiers_json' => json_encode([$this->ids[1] => ['tier' => 'tA', 'price' => 1500]]),
        ])->assertOk();
        $this->assertSame([1500.0, 'tA'], $this->prices($bill)[$this->ids[1]]);

        // and back to "no price yet" — the tier from before does not come back for WORKER 4 either
        $this->postJson("/production/transactions/{$bill->id}", [
            'sync_items' => 1, 'item_ids' => [$this->ids[0], $this->ids[1], $this->ids[3]], 'amount' => 3500,
            'item_tiers_json' => json_encode([$this->ids[3] => ['tier' => '', 'price' => 0]]),
        ])->assertOk();
        $this->assertSame([null, null], $this->prices($bill)[$this->ids[3]]);
        $this->assertNotContains($this->ids[3], $this->group->fresh()->financial_data['pricing_tiers'][0]['item_ids']);

        // a price that is not the SAVED price of the tier (unsaved settings) is refused
        $this->create(['amount' => 1, 'item_ids' => [$this->ids[2]], 'item_tiers' => [$this->ids[2] => ['tier' => 'tB', 'price' => 1999]]])->assertStatus(422);
        $this->create(['amount' => 1, 'item_ids' => [$this->ids[2]], 'item_tiers' => [$this->ids[2] => ['tier' => 'nope', 'price' => 1]]])->assertStatus(422);
    }

    public function test_someone_of_the_card_not_yet_an_item_goes_on_with_their_tier(): void
    {
        $emp = Employee::factory()->create(['employer_id' => $this->employer->id]);
        $id = $this->create([
            'amount' => 2000, 'employee_ids' => [$emp->id],
            'item_tiers' => ['emp_' . $emp->id => ['tier' => 'tB', 'price' => 2000]],
        ])->assertOk()->json('transaction.id');
        $item = FinancialTransaction::findOrFail($id)->items()->firstOrFail();
        $this->assertSame($emp->id, $item->employee_id);
        $this->assertSame([2000.0, 'tB'], [(float) $item->pivot->unit_price, $item->pivot->price_tier_id]);
    }

    public function test_saving_the_prices_keeps_ids_and_who_was_in_a_tier_before(): void
    {
        // the screen sends old / different item_ids — the saved ones are kept; a new tier gets an id
        $this->putJson("/production/{$this->order->id}/financial-groups/{$this->group->id}", [
            'pricing_mode' => 'per_head',
            'pricing_tiers' => [
                ['id' => 'tA', 'price' => 1600, 'note' => 'MOU', 'item_ids' => [$this->ids[0], $this->ids[1]]],
                ['id' => 'tB', 'price' => 2000, 'note' => 'มาตรา 64', 'item_ids' => [$this->ids[2]]],
                ['price' => 2500, 'note' => 'ใหม่', 'item_ids' => []],
            ],
        ])->assertOk();
        $tiers = $this->group->fresh()->financial_data['pricing_tiers'];
        $this->assertSame([$this->ids[3]], $tiers[0]['item_ids']);
        $this->assertSame([], $tiers[1]['item_ids']);
        $this->assertSame(1600, (int) $tiers[0]['price']);
        $this->assertNotEmpty($tiers[2]['id']);
        $this->assertSame([], $tiers[2]['item_ids']);

        // an older tab whose tiers have no id: they are "idx0", "idx1" until saved, then keep them
        $this->group->update(['financial_data' => ['pricing_mode' => 'per_head', 'pricing_tiers' => [
            ['price' => 900, 'item_ids' => [$this->ids[0]]], ['price' => 1200, 'item_ids' => []],
        ]]]);
        $this->putJson("/production/{$this->order->id}/financial-groups/{$this->group->id}", [
            'pricing_mode' => 'per_head',
            'pricing_tiers' => [['id' => 'idx1', 'price' => 1200, 'item_ids' => []]], // the 1st one deleted on the screen
        ])->assertOk();
        $tiers = $this->group->fresh()->financial_data['pricing_tiers'];
        $this->assertSame(['idx1'], array_column($tiers, 'id'));
        $this->assertSame([], $tiers[0]['item_ids'], 'the deleted tier\'s people do not move to another one');
    }

    public function test_a_bill_from_before_keeps_its_prices(): void
    {
        // a bill made the old way: WORKER 4 priced from the tier they were put in, no tier id on the bill
        $bill = FinancialTransaction::create(['production_order_id' => $this->order->id, 'production_financial_group_id' => $this->group->id,
            'type' => 'installment', 'amount' => 1500, 'status' => 'pending']);
        $bill->items()->attach($this->ids[3], ['unit_price' => 1500]);
        // the tier's price changes later
        $data = $this->group->fresh()->financial_data;
        $data['pricing_tiers'][0]['price'] = 1800;
        $this->group->update(['financial_data' => $data]);

        $tiers = \App\Support\PerHeadPricing::tiers($this->group->fresh()->financial_data);
        $item = $bill->fresh()->items->first();
        $this->assertSame(1500.0, \App\Support\PerHeadPricing::itemPrice($tiers, $item));
        $this->assertSame('tA', \App\Support\PerHeadPricing::itemTier($tiers, $item)['id']);

        // an invoice shows the tier's note and the billed price
        $html = $this->get("/production/{$this->order->id}/documents/invoice?transaction_ids={$bill->id}")->assertOk()->getContent();
        $this->assertStringContainsString('(MOU)', $html);
        $this->assertStringContainsString('1,500.00', $html);
    }

    public function test_card_status_changes_only_when_on_an_installment_and_the_invoice_leaves_out_no_price_yet(): void
    {
        $order = $this->order->fresh(['financialGroups.transactions.items', 'items.employee']);
        $emp = fn ($i) => ProductionItem::find($this->ids[$i])->employee_id;
        $st = FinancialStatusService::calculateStatusForEmployees($order, [$emp(0), $emp(3)]);
        $this->assertSame('none', $st[$emp(0)], 'a tier with nobody in it no longer makes everyone "priced"');
        $this->assertSame('priced', $st[$emp(3)], 'in a tier from before');

        $id = $this->create(['amount' => 2000, 'item_ids' => [$this->ids[0], $this->ids[1]],
            'item_tiers' => [$this->ids[0] => ['tier' => 'tB', 'price' => 2000]]])->assertOk()->json('transaction.id');
        $st = FinancialStatusService::calculateStatusForEmployees($this->order->fresh(['financialGroups.transactions.items', 'items.employee']), [$emp(0), $emp(1)]);
        $this->assertSame('installment_created', $st[$emp(0)]);
        $this->assertSame('installment_created', $st[$emp(1)], 'on an installment, price still to pick');

        // the invoice: only the priced employee is a line (1 × 2,000), with the tier's note
        $html = $this->get("/production/{$this->order->id}/documents/invoice?transaction_ids={$id}")->assertOk()->getContent();
        $this->assertStringContainsString('(มาตรา 64)', $html);
        $this->assertStringContainsString('1 Employees @', $html);
    }

    public function test_finance_hub_total_is_the_priced_people_on_the_bills(): void
    {
        $this->create(['amount' => 3500, 'item_ids' => [$this->ids[0], $this->ids[1], $this->ids[3]],
            'item_tiers' => [$this->ids[0] => ['tier' => 'tB', 'price' => 2000]]])->assertOk();
        $order = $this->order->fresh();
        $hub = app(\App\Http\Controllers\FinancialHubController::class);
        $m = new \ReflectionMethod($hub, 'calculateOrderFinancials');
        $m->setAccessible(true);
        $m->invoke($hub, $order, 4);
        $this->assertSame(3500.0, (float) $order->total_amount, '2,000 (picked) + 1,500 (tier from before); WORKER 2 has no price yet');
        $this->assertSame(2, $order->priced_employees_count);
        $this->assertSame(2, $order->unpriced_employees_count, 'WORKER 2 (no price) + WORKER 3 (not billed)');
    }
}
