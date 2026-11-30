<?php

namespace Tests\Feature\Finance;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\FinanceWaiver;
use App\Models\FinancialTransaction;
use App\Models\ProductionFinancialGroup;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WorkType;
use App\Services\FinancialStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-11-30 "ไม่คิดค่าใช้จ่าย": employees of a job closed in one finance tab without a
 * bill or income (the company bears it / charged on another bill) — requested with a
 * reason, takes effect only when ANOTHER person with the right approves it; can be
 * cancelled; every step recorded. Bills, amounts and reports are not touched.
 */
class FinanceWaiverTest extends TestCase
{
    use RefreshDatabase;

    private User $maker;
    private User $checker;
    private ProductionOrder $order;
    private ProductionFinancialGroup $group;
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Role::findOrCreate('super-admin');
        Role::findOrCreate('admin');
        Role::findOrCreate('staff');
        $this->maker = User::factory()->create(['name' => 'Maker']);
        $this->maker->assignRole('super-admin');
        $this->checker = User::factory()->create(['name' => 'Checker']);
        $this->checker->assignRole('super-admin');
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $employer = Employer::factory()->create();
        $this->order = ProductionOrder::create([
            'employer_id' => $employer->id,
            'work_type_id' => WorkType::create(['name' => 'Job', 'slug' => 'job-' . uniqid()])->id,
            'status' => 'active', 'project_name' => 'Waiver job',
        ]);
        foreach (range(1, 3) as $i) {
            $this->items[] = ProductionItem::create([
                'production_order_id' => $this->order->id,
                'employee_id' => Employee::factory()->create(['employer_id' => $employer->id, 'employeeNameEn' => "WAIVE PERSON {$i}"])->id,
                'status' => 'pending',
            ]);
        }
        $this->group = $this->order->financialGroups()->create(['name' => 'Service', 'financial_data' => [
            'pricing_mode' => 'per_head',
            'pricing_tiers' => [['id' => 'tA', 'price' => 1000, 'note' => 'MOU', 'item_ids' => []]],
        ]]);
    }

    private function request(User $as, array $items, array $extra = [])
    {
        return $this->actingAs($as)->post(route('finance.waivers.store', $this->order->id), array_merge([
            'financial_group_id' => $this->group->id,
            'item_ids' => collect($items)->pluck('id')->all(),
            'kind' => 'company',
            'reason' => 'งานแก้ไขที่บริษัทรับผิดชอบเอง',
        ], $extra), ['Accept' => 'application/json']);
    }

    private function statuses(): array
    {
        return FinancialStatusService::calculateStatusForEmployees($this->order->fresh(), collect($this->items)->pluck('employee_id'));
    }

    private function bill(User $as, ProductionItem $item)
    {
        return $this->actingAs($as)->postJson("/production/{$this->order->id}/transactions", [
            'amount' => 1000, 'type' => 'installment', 'financial_group_id' => $this->group->id,
            'item_ids' => [$item->id], 'item_tiers' => [$item->id => ['tier' => 'tA', 'price' => 1000]],
        ]);
    }

    public function test_request_then_another_person_approves_then_cancel(): void
    {
        [$a, $b, $c] = $this->items;
        $res = $this->request($this->maker, [$a, $b], [
            'reference' => '#99-1',
            'files' => [UploadedFile::fake()->image('damage.jpg')],
        ])->assertOk()->json();
        $this->assertTrue($res['success']);
        $w = FinanceWaiver::firstOrFail();
        $this->assertSame('pending', $w->status);
        $this->assertSame(['#99-1', 1], [$w->reference, count($w->files)]);
        Storage::disk('local')->assertExists($w->files[0]['path']);

        // waiting: still "not billed" on the cards (shown as waiting), and held — can't be billed meanwhile
        $st = $this->statuses();
        $this->assertSame(['waiver_pending', 'waiver_pending', 'none'], [$st[$a->employee_id], $st[$b->employee_id], $st[$c->employee_id]]);
        $this->bill($this->maker, $a)->assertStatus(422);
        $this->bill($this->maker, $c)->assertOk(); // someone else: fine
        $this->assertSame(1, FinancialTransaction::count());

        // the maker can't approve their own request
        $this->actingAs($this->maker)->postJson(route('finance.waivers.approve', $w))->assertForbidden();
        $this->assertSame('pending', $w->fresh()->status);

        // another person approves → closed with no charge; no bill, no amount anywhere
        $this->actingAs($this->checker)->postJson(route('finance.waivers.approve', $w), ['note' => 'ok'])->assertOk();
        $w->refresh();
        $this->assertSame(['approved', $this->checker->id], [$w->status, $w->decided_by]);
        $st = $this->statuses();
        $this->assertSame(['waived', 'waived', 'installment_created'], [$st[$a->employee_id], $st[$b->employee_id], $st[$c->employee_id]]);
        $this->assertSame(1, FinancialTransaction::count());
        $this->assertSame(1000.0, (float) FinancialTransaction::sum('amount'));

        // files are served (inline) to finance users
        $this->actingAs($this->checker)->get(route('finance.waivers.file', [$w, 0]))->assertOk();

        // the finance tab shows it, the list page too
        $html = $this->actingAs($this->checker)->get(route('production.finance_tab', $this->order->id))->assertOk()->getContent();
        $this->assertStringContainsString('withFinanceWaivers(financialManager(', $html);
        $this->assertStringContainsString('x-ref="waiverModal"', $html);
        $list = $this->get(route('finance.waivers.index', ['status' => 'approved']))->assertOk()->getContent();
        $this->assertStringContainsString('WAIVE PERSON 1', $list);
        $this->assertStringContainsString('งานแก้ไขที่บริษัทรับผิดชอบเอง', $list);

        // cancel (with a reason) → back to "not billed", and they can be billed again
        $this->actingAs($this->checker)->postJson(route('finance.waivers.cancel', $w), [])->assertStatus(422);
        $this->actingAs($this->checker)->postJson(route('finance.waivers.cancel', $w), ['reason' => 'ลูกค้าจะจ่ายเอง'])->assertOk();
        $this->assertSame('cancelled', $w->fresh()->status);
        $this->assertSame('none', $this->statuses()[$a->employee_id]);
        $this->bill($this->maker, $a)->assertOk();

        // every step is in the Activity Log
        $actions = ActivityLog::where('subject_type', FinanceWaiver::class)->where('subject_id', $w->id)->pluck('action')->all();
        $this->assertSame(['finance_waiver_create', 'finance_waiver_approve', 'finance_waiver_cancel'], $actions);
    }

    public function test_rules_who_and_which_employees(): void
    {
        [$a, $b, $c] = $this->items;
        // on a bill in this tab → not possible
        $this->bill($this->maker, $a)->assertOk();
        $this->request($this->maker, [$a])->assertStatus(422);
        // a reason is required
        $this->request($this->maker, [$b], ['reason' => ''])->assertStatus(422);
        // on another waiting request → not possible
        $this->request($this->maker, [$b])->assertOk();
        $this->request($this->checker, [$b])->assertStatus(422);
        $w = FinanceWaiver::firstOrFail();

        // reject needs a note; the employees are free again
        $this->actingAs($this->checker)->postJson(route('finance.waivers.reject', $w), [])->assertStatus(422);
        $this->actingAs($this->checker)->postJson(route('finance.waivers.reject', $w), ['note' => 'ต้องเก็บเงิน'])->assertOk();
        $this->assertSame('rejected', $w->fresh()->status);
        $this->assertSame('none', $this->statuses()[$b->employee_id]);

        // the requester can withdraw their own waiting request (nobody else)
        $this->request($this->maker, [$b])->assertOk();
        $w2 = FinanceWaiver::latest('id')->firstOrFail();
        $this->actingAs($this->checker)->postJson(route('finance.waivers.withdraw', $w2))->assertForbidden();
        $this->actingAs($this->maker)->postJson(route('finance.waivers.withdraw', $w2))->assertOk();
        $this->assertSame('cancelled', $w2->fresh()->status);

        // staff / admin without the right: no; admin given it: yes
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $this->request($staff, [$c])->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->request($admin, [$c])->assertForbidden();
        $admin->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('waive-charges'));
        $this->request($admin->fresh(), [$c])->assertOk();

        // a candidate employee with no job item yet (Registration / Renewal lists) gets one
        $newEmp = Employee::factory()->create(['employer_id' => $this->order->employer_id]);
        $this->actingAs($this->maker)->post(route('finance.waivers.store', $this->order->id), [
            'financial_group_id' => $this->group->id, 'employee_ids' => [$newEmp->id], 'kind' => 'elsewhere', 'reason' => 'เก็บรวมกับบิลเปลี่ยนนายจ้าง',
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertTrue(ProductionItem::where('production_order_id', $this->order->id)->where('employee_id', $newEmp->id)->exists());
    }

    public function test_hub_counts_a_job_closed_only_by_waivers_as_dealt_with(): void
    {
        $this->request($this->maker, $this->items)->assertOk();
        $w = FinanceWaiver::firstOrFail();
        $notBilled = fn () => $this->actingAs($this->checker)->get(route('finance.index', ['tab' => 'workflow', 'billing_status' => 'not_billed']))->assertOk()->getContent();
        $this->assertStringContainsString('Waiver job', $notBilled(), 'waiting: still not billed');
        $this->actingAs($this->checker)->postJson(route('finance.waivers.approve', $w))->assertOk();
        $this->assertStringNotContainsString('Waiver job', $notBilled());
        $billed = $this->get(route('finance.index', ['tab' => 'workflow', 'billing_status' => 'billed']))->assertOk()->getContent();
        $this->assertStringContainsString('Waiver job', $billed);
        // the hub's tab shows the pending count; the list page works for each status
        foreach (['pending', 'approved', 'rejected', 'cancelled', 'all'] as $s) {
            $this->get(route('finance.waivers.index', ['status' => $s, 'search' => 'Waiver']))->assertOk();
        }
    }
}
