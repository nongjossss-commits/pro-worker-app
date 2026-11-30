<?php

namespace Tests\Feature\Finance;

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
 * 2026-11-30:
 *  - a bill shows as "#job-bill" (#60-38); the Finance hub search now finds exactly that
 *    bill from "#60-38" / "60-38", and "38" means bill 38 or job 38 (not 138, 380…);
 *  - documents of different installments of the same job no longer share one file
 *    name and "No. DRAFT": the bill number is their No. and part of the file name.
 */
class BillNumberSearchAndDocNamesTest extends TestCase
{
    use RefreshDatabase;

    private ProductionOrder $order;
    private ProductionFinancialGroup $group;
    private int $itemId;
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $this->actingAs($u);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $employer = Employer::factory()->create(['employerNameTh' => 'นายจ้างทดสอบเลขบิล']);
        $this->order = ProductionOrder::create([
            'employer_id' => $employer->id,
            'work_type_id' => WorkType::create(['name' => 'Job', 'slug' => 'job-' . uniqid()])->id,
            'status' => 'active', 'project_name' => 'Bill number job',
        ]);
        $this->itemId = ProductionItem::create([
            'production_order_id' => $this->order->id,
            'employee_id' => Employee::factory()->create(['employer_id' => $employer->id])->id,
            'status' => 'pending',
        ])->id;
        $this->group = $this->order->financialGroups()->create(['name' => 'G', 'financial_data' => []]);
    }

    private function bill(float $amount, ?int $orderId = null): FinancialTransaction
    {
        return FinancialTransaction::create([
            'production_order_id' => $orderId ?? $this->order->id,
            'production_financial_group_id' => $this->group->id,
            'amount' => $amount, 'type' => 'installment', 'status' => 'pending',
        ]);
    }

    /** ids of the bills the Overview tab lists for a search */
    private function found(string $search): array
    {
        $html = $this->get(route('finance.index', ['tab' => 'overview', 'employer_filter_name' => $search]))->assertOk()->getContent();
        preg_match_all('/#(\d+)-(\d+)\s*</', $html, $m);

        // only this test's bills (other tests in the suite may leave rows behind)
        $ours = FinancialTransaction::whereIn('production_order_id', $this->orderIds)->pluck('id')->all();

        return array_values(array_intersect(array_unique(array_map('intval', $m[2])), $ours));
    }

    public function test_the_hub_finds_a_bill_by_the_number_it_shows(): void
    {
        // another job's 12 bills first: our bills get two-digit ids (13, 14) that the old
        // LIKE search would also have matched inside other numbers (job 1 → "1" in 13, 14…)
        $other = ProductionOrder::create(['employer_id' => $this->order->employer_id, 'status' => 'active', 'project_name' => 'Other job']);
        $this->orderIds = [$this->order->id, $other->id];
        foreach (range(1, 12) as $i) {
            $this->bill(10, $other->id);
        }
        $a = $this->bill(1000);
        $b = $this->bill(2000);
        $this->assertGreaterThan(9, $a->id);
        $noA = "#{$a->production_order_id}-{$a->id}";

        $this->assertSame([$a->id], $this->found($noA));
        $this->assertSame([$a->id], $this->found(ltrim($noA, '#')));
        $this->assertSame([$a->id], $this->found("{$a->production_order_id} - {$a->id}"));
        // the job number with another bill's id → nothing (not "any bill containing 1")
        $this->assertSame([], $this->found("#{$a->production_order_id}-99999"));
        // a plain number = that bill, or the bills of that job — nothing that merely contains it
        // ("#N" = bill N, or the bills of job N — ids differ when the whole suite runs)
        $exact = fn (int $no) => FinancialTransaction::whereIn('production_order_id', $this->orderIds)
            ->where(fn ($q) => $q->where('id', $no)->orWhere('production_order_id', $no))->pluck('id')->all();
        $this->assertContains($b->id, $exact($b->id));
        $this->assertEqualsCanonicalizing($exact($b->id), $this->found('#' . $b->id));
        // the job number: its bills (+ a bill with that id) — not bills whose id merely contains it
        $this->assertContains($a->id, $exact($this->order->id));
        $this->assertEqualsCanonicalizing($exact($this->order->id), $this->found('#' . $this->order->id));
        // (plain "1" still also searches the employers' ID / tax numbers as text, as before)

        // the suggestions show the same number and picking one searches exactly it
        $preview = $this->getJson(route('finance.preview_search_combined', ['q' => $noA]))->assertOk()->json();
        $bills = array_values(array_filter($preview, fn ($r) => ($r['value'] ?? null) === $noA));
        $this->assertCount(1, $bills);
        $this->assertStringContainsString($noA, $bills[0]['sub_label']);
        $this->assertSame($noA, collect($this->getJson(route('finance.preview_search', ['tab' => 'overview', 'q' => $noA]))->json())->pluck('value')->first());
        // text search still works
        $byName = $this->found('นายจ้างทดสอบเลขบิล');
        $this->assertContains($a->id, $byName);
        $this->assertContains($b->id, $byName);
    }

    public function test_each_installments_documents_have_their_own_number_and_file_name(): void
    {
        $a = $this->bill(1000);
        $b = $this->bill(2000);
        $base = "/production/{$this->order->id}/documents/invoice?group_id={$this->group->id}";

        $docA = $this->get("{$base}&transaction_ids={$a->id}")->assertOk()->getContent();
        $docB = $this->get("{$base}&transaction_ids={$b->id}")->assertOk()->getContent();
        $titleOf = fn ($html) => preg_match('/<title>(.*?)<\/title>/s', $html, $m) ? trim(html_entity_decode($m[1])) : '';
        $this->assertNotSame($titleOf($docA), $titleOf($docB));
        $this->assertStringEndsWith("_{$this->order->id}-{$a->id}", $titleOf($docA));
        $this->assertStringContainsString("#{$this->order->id}-{$a->id}", $docA);
        $this->assertStringNotContainsString('DRAFT', $docA);

        // both installments in one document: both numbers
        $both = $this->get("{$base}&transaction_ids={$a->id},{$b->id}")->assertOk()->getContent();
        $this->assertStringContainsString("_{$this->order->id}-{$a->id}+{$this->order->id}-{$b->id}", $titleOf($both));

        // the employee list of one installment keeps the number in its name too
        $list = $this->get("{$base}&transaction_ids={$a->id}&list_only=1")->assertOk()->getContent();
        $this->assertStringStartsWith('EmployeeList_', $titleOf($list));
        $this->assertStringEndsWith("_{$this->order->id}-{$a->id}", $titleOf($list));

        // no installment picked (Document Center draft) → still "DRAFT", name as before
        $draft = $this->get($base)->assertOk()->getContent();
        $this->assertStringContainsString('DRAFT', $draft);
        $this->assertStringEndsWith("_PROD-{$this->order->id}", $titleOf($draft));

        // a receipt of one payment: bill + payment
        $this->postJson("/production/transactions/{$a->id}/payments", ['amount' => 1000, 'paid_at' => now()->toDateString()])->assertOk();
        $pay = $a->fresh()->payments()->firstOrFail();
        $receipt = $this->get("/production/{$this->order->id}/documents/payment/{$pay->id}/receipt")->assertOk()->getContent();
        $this->assertStringContainsString("_{$this->order->id}-{$a->id}_PAY-{$pay->id}", $titleOf($receipt));
        $this->assertStringContainsString("#{$this->order->id}-{$a->id} / P{$pay->id}", $receipt);
    }
}
