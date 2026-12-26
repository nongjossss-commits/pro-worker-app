<?php

namespace Tests\Feature;

use App\Models\ApprovalVote;
use App\Models\Employee;
use App\Models\EmployeeExpense;
use App\Models\Employer;
use App\Models\ExpenseClaim;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * ตรวจใบเบิกทีละลูกจ้าง ผ่าน/ไม่ผ่าน + ตีกลับให้แก้ + ส่งตรวจอีกครั้ง (2026-12-23)
 */
class ClaimReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $maker;
    private User $recorder;
    private User $boss;
    private User $acc;
    private Employer $employer;
    private WorkType $wt;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->employer = Employer::factory()->create(['employerNameTh' => 'บริษัท ทดสอบ จำกัด']);
        $this->wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-'.uniqid()]);
        $this->maker = $this->user('คนสร้างใบเบิก', ['manage-expense-claims', 'view-expense-claims', 'create-employee-expenses']);
        $this->recorder = $this->user('คนบันทึกรายการ', ['create-employee-expenses']);
        $this->boss = $this->user('ผู้ตรวจ', ['approve-expense-claims', 'view-expense-claims']);
        $this->acc = $this->user('ฝ่ายบัญชี', ['receive-expense-claim-updates', 'create-employee-expenses', 'view-expense-claims']);
    }

    private function user(string $name, array $perms): User
    {
        $u = User::factory()->create(['name' => $name])->assignRole(Role::findOrCreate('test-staff'));
        foreach ($perms as $p) {
            $u->givePermissionTo(Permission::findOrCreate($p));
        }

        return $u;
    }

    private function record(): EmployeeExpense
    {
        $order = ProductionOrder::firstOrCreate(['employer_id' => $this->employer->id, 'work_type_id' => $this->wt->id, 'status' => 'active'], ['type' => 'employer']);
        $item = ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => Employee::factory()->create(['employer_id' => $this->employer->id])->id, 'status' => 'pending']);
        $this->actingAs($this->recorder)->post(route('employee-expenses.store'), [
            'employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id,
            'lines' => [['description' => 'ค่าเปลี่ยนนายจ้าง', 'amount' => 400]],
            'channel_mode' => 'new', 'channel_kind' => 'qr', 'payee_name' => 'นาย ก',
            'channel_files' => [UploadedFile::fake()->image('qr.png', 300, 300)],
            'evidence' => [UploadedFile::fake()->image('proof.jpg', 800, 600)],
        ], ['Accept' => 'application/json'])->assertOk();

        return EmployeeExpense::latest('id')->first();
    }

    /** @return array{0: ExpenseClaim, 1: EmployeeExpense, 2: EmployeeExpense} */
    private function claimOfTwo(): array
    {
        $a = $this->record();
        $b = $this->record();
        $this->actingAs($this->maker)->postJson(route('expense-claims.store'), ['expense_ids' => [$a->id, $b->id], 'title' => 'ค่าแจ้งเข้า'])->assertOk();

        return [ExpenseClaim::firstOrFail(), $a, $b];
    }

    public function test_one_not_pass_sends_the_claim_back_to_everyone_then_only_that_one_is_checked_again(): void
    {
        [$claim, $a, $b] = $this->claimOfTwo();
        $stranger = $this->user('คนอื่น', ['create-employee-expenses']);
        $this->actingAs($this->boss)->getJson(route('approvals.count'))->assertJson(['count' => 1]);
        $this->actingAs($this->boss)->get(route('approvals.index'))->assertOk()->assertSee(route('approvals.review', $claim), false);
        // the QR and proof of work of each person, in one viewer per claim (person by person) — 2026-12-23
        $html = $this->actingAs($this->boss)->get(route('approvals.index'))->getContent();
        $this->assertStringContainsString('data-att-gallery', $html);
        foreach ([$a, $b] as $e) {
            $this->assertStringContainsString(route('payment-channels.file', [$e->payment_channel_id, 0]).'?for='.$e->id, $html);
            $this->assertStringContainsString(route('employee-expenses.file', $e->files()->first()), $html);
        }
        $this->assertLessThan(strpos($html, route('employee-expenses.file', $b->files()->first())), strpos($html, route('employee-expenses.file', $a->files()->first())));

        // A passes, B doesn't (wrong name)
        $this->actingAs($this->boss)->post(route('approvals.review', $claim), [
            'results' => [$a->id => 'pass', $b->id => 'fail'], 'notes' => [$b->id => 'ชื่อสะกดผิด'],
        ])->assertSessionHas('success');
        $claim->refresh();
        $this->assertSame('pending', $claim->status);            // not approved
        $this->assertTrue($claim->isReturned());
        $this->assertSame('passed', $a->fresh()->review_status);
        $this->assertSame('failed', $b->fresh()->review_status);
        $this->assertSame('ชื่อสะกดผิด', $b->fresh()->review_note);
        $this->assertSame(0, ApprovalVote::count());
        $this->actingAs($this->boss)->getJson(route('approvals.count'))->assertJson(['count' => 0]);   // out of the approval inbox

        // the same item for accounting, the claim maker and whoever recorded B
        foreach ([$this->acc, $this->maker, $this->recorder] as $who) {
            $this->actingAs($who)->getJson(route('approvals.count'))->assertJson(['count' => 1]);
            $this->actingAs($who)->get(route('approvals.index', ['tab' => 'returned']))->assertOk()
                ->assertSee($claim->claim_no)->assertSee('ชื่อสะกดผิด')->assertSee('js-expense-btn', false)
                ->assertSee('value="'.$b->employee_id.'"', false)->assertSee('data-model-type="employee" data-model-id="'.$b->employee_id.'"', false)->assertSee('employee-checkbox', false)->assertSee('id="claim-people-bar"', false);   // tick boxes + toolbar (2026-12-26)
        }
        $this->actingAs($stranger)->getJson(route('approvals.count'))->assertJson(['count' => 0]);
        $this->actingAs($stranger)->get(route('approvals.index'))->assertForbidden();
        $this->actingAs($stranger)->post(route('approvals.resubmit', $claim))->assertForbidden();
        // the claim page says so too
        $this->actingAs($this->maker)->get(route('expense-claims.show', $claim))->assertOk()->assertSee('ชื่อสะกดผิด')->assertSee(route('approvals.resubmit', $claim), false);
        // can't approve while it waits for fixes
        $this->actingAs($this->boss)->post(route('expense-claims.approve', $claim))->assertSessionHas('error');
        $this->assertSame('pending', $claim->fresh()->status);

        // the recorder fixes B (amount too) → the claim total follows
        $this->actingAs($this->recorder)->post(route('employee-expenses.update', $b), [
            'lines' => [['description' => 'ค่าเปลี่ยนนายจ้าง', 'amount' => 450]], 'channel_mode' => 'keep',
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('850.00', (string) $claim->fresh()->total);
        $this->assertSame('failed', $b->fresh()->review_status);   // still to be sent back

        // accounting sends it back — gone from everybody's returned list
        $this->actingAs($this->acc)->post(route('approvals.resubmit', $claim))->assertSessionHas('success');
        $claim->refresh();
        $this->assertFalse($claim->isReturned());
        $this->assertSame($this->acc->id, $claim->resubmitted_by);
        $this->assertSame('fixed', $b->fresh()->review_status);
        foreach ([$this->acc, $this->maker, $this->recorder] as $who) {
            $this->actingAs($who)->getJson(route('approvals.count'))->assertJson(['count' => 0]);
        }
        $this->actingAs($this->boss)->get(route('approvals.index'))->assertOk()->assertSee('ชื่อสะกดผิด');   // last time's reason

        // only B is to be ticked now: missing B → refused; B pass → approved
        $this->actingAs($this->boss)->post(route('approvals.review', $claim), ['results' => [$a->id => 'pass']])->assertSessionHas('error');
        $this->actingAs($this->boss)->post(route('approvals.review', $claim), ['results' => [$b->id => 'pass']])->assertSessionHas('success');
        $claim->refresh();
        $this->assertSame('approved', $claim->status);
        $this->assertSame('passed', $b->fresh()->review_status);
        // approved → locked again
        $this->actingAs($this->recorder)->post(route('employee-expenses.update', $b), [
            'lines' => [['description' => 'x', 'amount' => 1]], 'channel_mode' => 'keep',
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_approve_button_passes_everyone_and_edits_reset_a_pass_and_votes(): void
    {
        [$claim, $a, $b] = $this->claimOfTwo();
        \App\Services\Approvals\ApprovalInbox::savePolicy(['expense_claim' => 2]);
        $boss2 = $this->user('ผู้ตรวจ 2', ['approve-expense-claims', 'view-expense-claims']);

        // first approver: everybody passes (1 of 2)
        $this->actingAs($this->boss)->post(route('approvals.approve', ['expense_claim', $claim->id]))->assertSessionHas('success');
        $this->assertSame('pending', $claim->fresh()->status);
        $this->assertSame(1, ApprovalVote::count());
        $this->assertSame('passed', $a->fresh()->review_status);

        // A is changed while it waits → their pass and the vote start again
        $this->actingAs($this->recorder)->post(route('employee-expenses.update', $a), [
            'lines' => [['description' => 'ค่าเปลี่ยนนายจ้าง', 'amount' => 500]], 'channel_mode' => 'keep',
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertNull($a->fresh()->review_status);
        $this->assertSame('passed', $b->fresh()->review_status);
        $this->assertSame(0, ApprovalVote::count());
        $this->assertSame('900.00', (string) $claim->fresh()->total);
        // an expense on a claim still can't be deleted
        $this->actingAs($this->recorder)->deleteJson(route('employee-expenses.destroy', $a))->assertStatus(422);

        $this->actingAs($boss2)->post(route('approvals.review', $claim), ['results' => [$a->id => 'pass']])->assertSessionHas('success');
        $this->actingAs($this->boss)->post(route('approvals.review', $claim), ['results' => [$a->id => 'pass']])->assertSessionHas('success');
        $this->assertSame('approved', $claim->fresh()->status);
    }

    public function test_taking_the_failed_person_off_sends_it_back_by_itself_and_paper_waits(): void
    {
        [$claim, $a, $b] = $this->claimOfTwo();
        $this->actingAs($this->boss)->post(route('approvals.review', $claim), ['results' => [$a->id => 'pass', $b->id => 'fail']])->assertSessionHas('success');
        $this->assertTrue($claim->fresh()->isReturned());

        // a paper approval can't be recorded while it waits for fixes
        $this->actingAs($this->maker)->post(route('expense-claims.approve-paper', $claim), [
            'signer_name' => 'ท่านประธาน', 'signed_at' => now()->toDateString(),
        ])->assertSessionHas('error');
        $this->assertSame('pending', $claim->fresh()->status);

        // B taken off the claim → nobody left to fix → back in the approval inbox
        $this->actingAs($this->maker)->post(route('expense-claims.expenses.remove', [$claim, $b]))->assertSessionHas('success');
        $this->assertFalse($claim->fresh()->isReturned());
        $this->assertNull($b->fresh()->expense_claim_id);
        $this->assertNull($b->fresh()->review_status);
        $this->actingAs($this->boss)->getJson(route('approvals.count'))->assertJson(['count' => 1]);
        $this->actingAs($this->maker)->getJson(route('approvals.count'))->assertJson(['count' => 0]);
    }
}
