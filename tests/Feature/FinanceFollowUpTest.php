<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeExpense;
use App\Models\Employer;
use App\Models\ExpenseClaim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * กล่องฝ่ายบัญชี (2026-12-23): ผู้มีอำนาจอนุมัติ/จ่ายใบเบิกออนไลน์ → ฝ่ายบัญชีที่ได้รับมอบหมายทุกคนเห็น
 * คนใดคนหนึ่งกด "เสร็จสิ้น" → หายจากทุกคน + บันทึกว่าใครกด
 */
class FinanceFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private User $maker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->maker = User::factory()->create()->assignRole(Role::findOrCreate('test-staff'));
    }

    private function user(string $name, array $perms): User
    {
        $u = User::factory()->create(['name' => $name])->assignRole(Role::findOrCreate('test-staff'));
        foreach ($perms as $p) {
            $u->givePermissionTo(Permission::findOrCreate($p));
        }

        return $u;
    }

    private function boss(): User
    {
        return $this->user('ท่านประธาน', ['approve-expense-claims', 'manage-expense-claims', 'view-expense-claims']);
    }

    private function accountant(string $name): User
    {
        return $this->user($name, ['receive-expense-claim-updates', 'view-expense-claims']);
    }

    private function claim(string $employerName = 'บริษัท เอ จำกัด'): ExpenseClaim
    {
        $employer = Employer::factory()->create(['employerNameTh' => $employerName]);
        $emp = Employee::factory()->create(['employer_id' => $employer->id]);
        $c = ExpenseClaim::create([
            'claim_no' => 'EC-F-'.uniqid(), 'title' => 'ค่าเดินทาง '.$employerName, 'status' => 'pending', 'total' => 400,
            'snapshot' => [], 'created_by' => $this->maker->id,
        ]);
        $e = EmployeeExpense::create(['employee_id' => $emp->id, 'employer_id' => $employer->id, 'menu' => 'workflow', 'context_type' => 'production_item', 'context_id' => 0, 'context_label' => 'งานทดสอบ',
            'expense_claim_id' => $c->id, 'total' => 400, 'created_by' => $this->maker->id]);
        $e->lines()->create(['description' => 'ค่ารถ', 'amount' => 400, 'sort' => 0]);

        return $c;
    }

    public function test_online_approval_reaches_every_assigned_accountant_and_one_done_clears_it_for_all(): void
    {
        $boss = $this->boss();
        $a1 = $this->accountant('บัญชี หนึ่ง');
        $a2 = $this->accountant('บัญชี สอง');
        $other = $this->user('พนักงานทั่วไป', ['view-expense-claims']);
        $c = $this->claim();

        $this->actingAs($boss)->post(route('expense-claims.approve', $c))->assertRedirect();
        $c->refresh();
        $this->assertSame('approved', $c->status);
        $this->assertNotNull($c->finance_notice_at);
        $this->assertSame('approved', $c->finance_notice_reason);

        foreach ([$a1, $a2] as $a) {
            $this->actingAs($a)->getJson(route('approvals.count'))->assertJson(['count' => 1]);
            $this->actingAs($a)->get(route('approvals.index'))->assertOk()
                ->assertSee('บริษัท เอ จำกัด')->assertSee('ท่านประธาน')->assertSee(route('approvals.finance-done', $c->id), false);
        }
        // not assigned → no box, no count
        $this->actingAs($other)->get(route('approvals.index'))->assertForbidden();
        $this->actingAs($other)->getJson(route('approvals.count'))->assertJson(['count' => 0]);
        $this->actingAs($other)->post(route('approvals.finance-done', $c))->assertForbidden();

        // a2 presses Done → gone for a1 too, and the claim records who
        $this->actingAs($a2)->post(route('approvals.finance-done', $c))->assertRedirect()->assertSessionHas('success');
        $c->refresh();
        $this->assertSame($a2->id, $c->finance_done_by);
        $this->assertNotNull($c->finance_done_at);
        $this->actingAs($a1)->getJson(route('approvals.count'))->assertJson(['count' => 0]);
        $this->actingAs($a1)->get(route('approvals.index'))->assertOk()->assertDontSee('ค่าเดินทาง บริษัท เอ จำกัด');
        // a1 pressing again (stale page) → says who already did it
        $this->actingAs($a1)->post(route('approvals.finance-done', $c))->assertSessionHas('error');
        $this->assertSame($a2->id, $c->fresh()->finance_done_by);
        // the claim page shows who checked it
        $this->actingAs($boss)->get(route('expense-claims.show', $c))->assertOk()->assertSee('บัญชี สอง');
        $this->assertDatabaseHas('activity_logs', ['subject_type' => ExpenseClaim::class, 'subject_id' => $c->id, 'user_id' => $a2->id]);
    }

    public function test_paper_approval_and_accountant_actions_do_not_notify(): void
    {
        $boss = $this->boss();
        $acc = $this->accountant('บัญชี หนึ่ง');
        $acc->givePermissionTo(Permission::findOrCreate('approve-expense-claims'));

        // accounting approves it themselves → they already know
        $c1 = $this->claim();
        $this->actingAs($acc)->post(route('expense-claims.approve', $c1))->assertRedirect();
        $this->assertSame('approved', $c1->fresh()->status);
        $this->assertNull($c1->fresh()->finance_notice_at);

        // paper approval recorded by staff → accounting records it from the paper anyway
        $c2 = $this->claim('บริษัท บี จำกัด');
        $this->actingAs($boss)->post(route('expense-claims.approve-paper', $c2), [
            'signer_name' => 'ท่านประธาน', 'signed_at' => now()->toDateString(),
        ])->assertSessionHas('success');
        $this->assertSame('approved', $c2->fresh()->status);
        $this->assertSame('paper', $c2->fresh()->approval_method);
        $this->assertNull($c2->fresh()->finance_notice_at);
        $this->actingAs($acc)->getJson(route('approvals.count'))->assertJson(['count' => 0]);
    }

    public function test_paying_after_done_brings_it_back_and_cancel_or_unapprove_removes_it(): void
    {
        $boss = $this->boss();
        $acc = $this->accountant('บัญชี หนึ่ง');
        $c = $this->claim();
        $this->actingAs($boss)->post(route('expense-claims.approve', $c));
        $this->actingAs($acc)->post(route('approvals.finance-done', $c))->assertSessionHas('success');

        // the boss pays it himself → new thing to check → back in the box
        $c->proofs()->create(['kind' => 'slip', 'path' => 'x.jpg', 'original_name' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => 1, 'created_by' => $boss->id]);
        $this->actingAs($boss)->post(route('expense-claims.pay', $c), ['paid_at' => now()->toDateString()])->assertSessionHas('success');
        $c->refresh();
        $this->assertSame('paid', $c->status);
        $this->assertSame('paid', $c->finance_notice_reason);
        $this->assertNull($c->finance_done_at);
        $this->actingAs($acc)->getJson(route('approvals.count'))->assertJson(['count' => 1]);
        $this->actingAs($acc)->get(route('approvals.index', ['state' => 'paid']))->assertOk()->assertSee($c->claim_no);
        $this->actingAs($acc)->get(route('approvals.index', ['state' => 'approved']))->assertOk()->assertDontSee($c->claim_no);

        // undo payment → approved again (still waiting); cancel → leaves the box
        $this->actingAs($boss)->post(route('expense-claims.unpay', $c));
        $this->assertSame('approved', $c->fresh()->status);
        $c->fresh()->update(['status' => 'cancelled']);
        $this->actingAs($acc)->getJson(route('approvals.count'))->assertJson(['count' => 0]);
    }

    public function test_super_admin_does_not_get_it_unless_ticked_and_both_tabs_show_for_approver_accountant(): void
    {
        $super = User::factory()->create()->assignRole(Role::findOrCreate('super-admin'));
        $this->assertFalse($super->can('receive-expense-claim-updates'));

        $both = $this->user('ผู้จัดการบัญชี', ['approve-expense-claims', 'receive-expense-claim-updates', 'view-expense-claims']);
        $boss = $this->boss();
        $this->claim('บริษัท รออนุมัติ');                       // pending → approve tab
        $c = $this->claim('บริษัท อนุมัติแล้ว');
        $this->actingAs($boss)->post(route('expense-claims.approve', $c));   // → finance tab

        $this->actingAs($both)->getJson(route('approvals.count'))->assertJson(['count' => 2]);
        $this->actingAs($both)->get(route('approvals.index'))->assertOk()
            ->assertSee(route('approvals.index', ['tab' => 'finance']), false)->assertSee('บริษัท รออนุมัติ');
        $this->actingAs($both)->get(route('approvals.index', ['tab' => 'finance']))->assertOk()
            ->assertSee('บริษัท อนุมัติแล้ว')->assertDontSee('ค่าเดินทาง บริษัท รออนุมัติ')
            ->assertSee('form-check-input employee-checkbox', false)->assertSee('id="claim-people-bar"', false);   // tick boxes + toolbar (2026-12-26)
    }
}
