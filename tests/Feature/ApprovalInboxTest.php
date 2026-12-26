<?php

namespace Tests\Feature;

use App\Models\ApprovalVote;
use App\Models\Employee;
use App\Models\EmployeeExpense;
use App\Models\Employer;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Services\Approvals\ApprovalInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * กล่องรออนุมัติของผู้บริหาร + ซ่อนแชทภายใน (2026-12-21)
 */
class ApprovalInboxTest extends TestCase
{
    use RefreshDatabase;

    private User $maker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->maker = User::factory()->create()->assignRole(Role::findOrCreate('test-staff'));
    }

    private function approver(string $name = 'ผู้บริหาร'): User
    {
        $u = User::factory()->create(['name' => $name])->assignRole(Role::findOrCreate('test-approver'));
        $u->givePermissionTo(Permission::findOrCreate('approve-expense-claims'));

        return $u;
    }

    private function claim(string $employerName = 'บริษัท เอ จำกัด', string $menu = 'workflow', ?User $by = null): ExpenseClaim
    {
        $employer = Employer::factory()->create(['employerNameTh' => $employerName]);
        $emp = Employee::factory()->create(['employer_id' => $employer->id]);
        $c = ExpenseClaim::create([
            'claim_no' => 'EC-T-'.uniqid(), 'title' => 'ค่าเดินทาง '.$employerName, 'status' => 'pending', 'total' => 400,
            'snapshot' => [], 'created_by' => ($by ?? $this->maker)->id,
        ]);
        $e = EmployeeExpense::create(['employee_id' => $emp->id, 'employer_id' => $employer->id, 'menu' => $menu, 'context_type' => 'production_item', 'context_id' => 0, 'context_label' => 'งานทดสอบ',
            'expense_claim_id' => $c->id, 'total' => 400, 'created_by' => $this->maker->id]);
        $e->lines()->create(['description' => 'ค่ารถ', 'amount' => 400, 'sort' => 0]);

        return $c;
    }

    public function test_inbox_only_for_approvers_and_badge_counts(): void
    {
        $this->claim();
        $this->claim('บริษัท บี จำกัด');
        $this->claim('บริษัท ซี จำกัด', 'workflow', $boss = $this->approver());   // made by the boss → not in their inbox

        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('test-staff')))->get(route('approvals.index'))->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('test-staff')))->getJson(route('approvals.count'))->assertOk()->assertJson(['count' => 0]);

        $this->actingAs($boss)->getJson(route('approvals.count'))->assertJson(['count' => 2]);
        $this->actingAs($boss)->get(route('approvals.index'))->assertOk()
            ->assertSee('บริษัท เอ จำกัด')->assertSee('บริษัท บี จำกัด')->assertDontSee('ค่าเดินทาง บริษัท ซี จำกัด')
            ->assertSee('ค่ารถ');
        // top-bar button only for approvers
        $this->actingAs($boss)->get(route('approvals.index'))->assertSee('approvalInboxBtn', false);
    }

    public function test_filters_by_employer_and_work(): void
    {
        $a = $this->claim('บริษัท เอ จำกัด', 'workflow');
        $this->claim('บริษัท บี จำกัด', 'renewal');
        $boss = $this->approver();
        $empA = EmployeeExpense::where('expense_claim_id', $a->id)->value('employer_id');

        $this->actingAs($boss)->get(route('approvals.index', ['employer' => $empA]))->assertOk()
            ->assertSee('ค่าเดินทาง บริษัท เอ จำกัด')->assertDontSee('ค่าเดินทาง บริษัท บี จำกัด');
        $this->actingAs($boss)->get(route('approvals.index', ['work' => 'renewal']))->assertOk()
            ->assertSee('ค่าเดินทาง บริษัท บี จำกัด')->assertDontSee('ค่าเดินทาง บริษัท เอ จำกัด');
    }

    public function test_approve_from_inbox_and_item_disappears_when_someone_else_approves(): void
    {
        $c1 = $this->claim();
        $c2 = $this->claim('บริษัท บี จำกัด');
        $boss = $this->approver();
        $finance = $this->approver('การเงิน');

        $this->actingAs($boss)->post(route('approvals.approve', ['expense_claim', $c1->id]))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('approved', $c1->refresh()->status);
        $this->assertSame($boss->id, $c1->approved_by);

        // finance approves c2 on the claim page → gone from the boss's inbox
        $this->actingAs($finance)->post(route('expense-claims.approve', $c2))->assertRedirect();
        $this->assertSame('approved', $c2->refresh()->status);
        $this->actingAs($boss)->getJson(route('approvals.count'))->assertJson(['count' => 0]);

        // the maker cannot approve their own via the inbox
        $own = $this->claim('บริษัท ดี จำกัด', 'workflow', $boss);
        $this->actingAs($boss)->post(route('approvals.approve', ['expense_claim', $own->id]))->assertSessionHas('error');
        $this->assertSame('pending', $own->refresh()->status);
    }

    public function test_two_approvers_required_when_super_admin_sets_it(): void
    {
        Role::findOrCreate('super-admin');
        $sa = User::factory()->create()->assignRole('super-admin');
        $this->actingAs($sa)->post(route('approvals.settings'), ['required' => ['expense_claim' => 2]])->assertRedirect();
        $this->assertSame(2, ApprovalInbox::required('expense_claim'));

        $c = $this->claim();
        $a = $this->approver('คนที่หนึ่ง');
        $b = $this->approver('คนที่สอง');

        $this->actingAs($a)->post(route('approvals.approve', ['expense_claim', $c->id]))->assertSessionHas('success');
        $this->assertSame('pending', $c->refresh()->status);
        $this->assertSame(1, ApprovalVote::count());
        // a no longer sees it; b still does
        $this->actingAs($a)->getJson(route('approvals.count'))->assertJson(['count' => 0]);
        $this->actingAs($b)->getJson(route('approvals.count'))->assertJson(['count' => 1]);
        $this->actingAs($b)->get(route('approvals.index'))->assertSee('คนที่หนึ่ง');
        // a cannot approve twice
        $this->actingAs($a)->post(route('expense-claims.approve', $c))->assertSessionHas('error');

        $this->actingAs($b)->post(route('approvals.approve', ['expense_claim', $c->id]))->assertSessionHas('success');
        $this->assertSame('approved', $c->refresh()->status);

        // non-super-admin cannot change the setting
        $this->actingAs($a)->post(route('approvals.settings'), ['required' => ['expense_claim' => 1]])->assertForbidden();
    }

    public function test_internal_chat_hidden_by_default_and_can_be_shown_again(): void
    {
        $u = $this->approver();
        $this->actingAs($u)->get(route('approvals.index'))->assertOk()->assertDontSee('chatManager()', false);

        \App\Models\SuperAdminSetting::where('key', 'internal_chat')->update(['is_visible' => true]);
        \Illuminate\Support\Facades\Cache::forget(\App\Services\SuperAdminService::CACHE_KEY);
        $this->actingAs($u)->get(route('approvals.index'))->assertOk()->assertSee('chatManager()', false);
    }

    /** 2026-12-26: each employee row can be ticked → the usual selection toolbar (download / export / PDF / card images) */
    public function test_inbox_rows_can_be_ticked_and_show_the_selection_toolbar(): void
    {
        $c = $this->claim('บริษัท ติ๊ก จำกัด');
        $empId = $c->expenses()->value('employee_id');
        $html = $this->actingAs($this->approver())->get(route('approvals.index'))->assertOk()
            ->assertSee('id="claim-people-bar"', false)
            ->assertSee('data-claim-pick-all', false)
            ->assertSee('cp-bulk-advanced-export-btn', false)
            ->assertSee('cp-bulk-generate-pdf-btn', false)
            ->assertSee('cp-bulk-card-images-btn', false)
            ->assertSee('advancedExportModal', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/<input class="form-check-input employee-checkbox[^>]*value="'.$empId.'"[^>]*data-request-context="item:0"/s', $html);
        // 🔍 preview after the employee and employer names (2026-12-26)
        $this->assertStringContainsString('data-model-type="employee" data-model-id="'.$empId.'"', $html);
        $this->assertStringContainsString('data-model-type="employer" data-model-id="'.$c->expenses()->value('employer_id').'"', $html);
        // the tick box is not sent with the pass / not-pass form
        $this->assertDoesNotMatchRegularExpression('/<input class="form-check-input employee-checkbox[^>]*\sname=/s', $html);
    }
}
