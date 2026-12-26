<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeExpense;
use App\Models\EmployeeRequestNumber;
use App\Models\Employer;
use App\Models\ExpenseClaim;
use App\Models\ExpenseClaimProof;
use App\Models\PaymentChannel;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\RegistrationStep;
use App\Models\ResolutionTab;
use App\Models\User;
use App\Models\WorkType;
use App\Models\WorkTypeStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The work of a claim done on the claim page (2026-12-23 owner):
 *  - each person's job card: request / RA number to copy, the card's steps ticked there = ticked in the menu
 *  - files attached to a person from the claim page (claim approved, not paid) → also the claim's receipts,
 *    in order; emptied / replaced slot → its copy goes; elsewhere or after payment → nothing linked
 */
class ClaimWorkTest extends TestCase
{
    use RefreshDatabase;

    private Employer $employer;
    private PaymentChannel $channel;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Storage::fake('private');
        Role::findOrCreate('super-admin');
        $this->actingAs(User::factory()->create()->assignRole('super-admin'));
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->employer = Employer::factory()->create(['employerNameTh' => 'บริษัท ทดสอบ จำกัด']);
        $this->channel = PaymentChannel::create(['kind' => 'qr', 'payee_name' => 'สำนักงาน', 'is_shared' => true, 'created_by' => auth()->id()]);
    }

    private function workflowPerson(WorkType $wt, string $name, ?string $requestNo = null): EmployeeExpense
    {
        $order = ProductionOrder::firstOrCreate(['employer_id' => $this->employer->id, 'work_type_id' => $wt->id, 'status' => 'active'], ['type' => 'employer']);
        $emp = Employee::factory()->create(['employer_id' => $this->employer->id, 'employeeNameEn' => $name, 'name_list_number' => 'RA-'.$name]);
        $item = ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $emp->id, 'status' => 'pending', 'request_number' => $requestNo]);

        return EmployeeExpense::create(['employee_id' => $emp->id, 'employer_id' => $this->employer->id, 'menu' => 'workflow',
            'context_type' => 'production_item', 'context_id' => $item->id, 'context_label' => 'Workflow', 'payment_channel_id' => $this->channel->id,
            'total' => 400, 'created_by' => auth()->id()]);
    }

    private function claim(array $expenses, string $status = 'approved'): ExpenseClaim
    {
        $c = ExpenseClaim::create(['claim_no' => 'EC-W-'.uniqid(), 'status' => $status, 'total' => 400 * count($expenses), 'snapshot' => [], 'created_by' => auth()->id()]);
        foreach ($expenses as $e) {
            $e->update(['expense_claim_id' => $c->id]);
        }

        return $c;
    }

    /** what the claim page's "Edit employee / attach documents" popup sends */
    private function saveEmployee(Employee $emp, array $fields, ?ExpenseClaim $from)
    {
        return $this->put(route('employees.update', $emp), array_merge([
            'employer_id' => $emp->employer_id, 'employeeNameEn' => $emp->employeeNameEn,
        ], $from ? ['expense_claim_id' => $from->id] : [], $fields), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    }

    public function test_claim_page_shows_the_job_card_numbers_and_ticks_its_steps_through_the_menu(): void
    {
        $wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-'.uniqid()]);
        $s1 = WorkTypeStep::create(['work_type_id' => $wt->id, 'name' => 'ยื่นคำขอ', 'order' => 1]);
        $s2 = WorkTypeStep::create(['work_type_id' => $wt->id, 'name' => 'ชำระเงินแล้ว', 'order' => 2]);
        $a = $this->workflowPerson($wt, 'AUNG KO', 'REQ-777');
        $tab = ResolutionTab::create(['name' => 'มติ ก.ค.', 'type' => 'registration', 'slug' => 'reg-'.uniqid()]);
        $r1 = RegistrationStep::create(['name' => 'ส่งเอกสาร', 'order' => 1, 'type' => 'registration', 'resolution_tab_id' => $tab->id]);
        $empB = Employee::factory()->create(['employer_id' => $this->employer->id, 'employeeNameEn' => 'MYA', 'name_list_number' => 'RA-MYA',
            'resolution_tab_id' => $tab->id, 'status' => 'registration_pending']);
        EmployeeRequestNumber::create(['employee_id' => $empB->id, 'resolution_tab_id' => $tab->id, 'request_number' => 'REG-55']);
        $b = EmployeeExpense::create(['employee_id' => $empB->id, 'employer_id' => $this->employer->id, 'menu' => 'registration',
            'context_type' => 'registration', 'context_id' => $tab->id, 'context_label' => 'มติ', 'payment_channel_id' => $this->channel->id, 'total' => 400, 'created_by' => auth()->id()]);
        $claim = $this->claim([$a, $b]);

        $html = $this->get(route('expense-claims.show', $claim))->assertOk()->getContent();
        foreach (['REQ-777', 'RA-AUNG KO', 'REG-55', 'RA-MYA', 'ยื่นคำขอ', 'ชำระเงินแล้ว', 'ส่งเอกสาร'] as $txt) {
            $this->assertStringContainsString($txt, $html);
        }
        $itemUrl = route('workflow.step.toggle', $a->context_id);
        $this->assertStringContainsString('data-wc-url="'.$itemUrl.'"', $html);
        $this->assertStringContainsString('data-wc-url="'.route('production.registration.progress.update', [$tab->id, $empB->id]).'"', $html);

        // the page posts {step_id, completed} to that URL — the same endpoint as the Workflow card
        $this->postJson($itemUrl, ['step_id' => $s2->id, 'completed' => true])->assertOk()->assertJson(['success' => true]);
        $this->assertTrue(ProductionItem::find($a->context_id)->completedWorkTypeSteps()->where('work_type_step_id', $s2->id)->exists());
        $this->assertMatchesRegularExpression('/btn-success[^>]*>\s*<input[^>]*data-wc-step="'.$s2->id.'"[^>]*checked/', $this->get(route('expense-claims.show', $claim))->getContent());
    }

    public function test_files_attached_from_the_claim_page_become_its_receipts_in_order_and_follow_removal(): void
    {
        $wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-'.uniqid()]);
        $a = $this->workflowPerson($wt, 'AUNG KO');
        $b = $this->workflowPerson($wt, 'MYA THIDA');
        $claim = $this->claim([$a, $b]);
        $empA = $a->employee;
        $empB = $b->employee;

        // person 1: two receipts in two slots
        $res = $this->saveEmployee($empA, [
            'employee_doc_9' => UploadedFile::fake()->create('rc1.pdf', 20, 'application/pdf'),
            'employee_doc_10' => UploadedFile::fake()->image('rc2.jpg'),
        ], $claim)->json();
        $this->assertSame(['added' => 2, 'removed' => 0, 'claim_no' => $claim->claim_no], $res['claim_receipts']);
        // person 2: one receipt → after person 1's
        $this->saveEmployee($empB, ['employee_doc_9' => UploadedFile::fake()->create('rc3.pdf', 20, 'application/pdf')], $claim);

        $proofs = ExpenseClaimProof::where('expense_claim_id', $claim->id)->orderBy('id')->get();
        $this->assertCount(3, $proofs);
        $this->assertSame([$empA->id, $empA->id, $empB->id], $proofs->pluck('employee_id')->all());
        $this->assertSame(['receipt'], $proofs->pluck('kind')->unique()->values()->all());
        // into the claim's combined receipts — one place, not per payment channel (2026-12-23)
        $this->assertSame([null], $proofs->pluck('payment_channel_id')->unique()->values()->all());
        $this->assertSame([true], $proofs->pluck('combined')->unique()->values()->all());
        $this->assertStringStartsWith('AUNG KO — ', $proofs[0]->original_name);
        foreach ($proofs as $p) {   // a copy of its own: the claim keeps it whatever happens to the employee's file
            Storage::disk('local')->assertExists($p->path);
        }
        // the claim page shows them in the receipt box
        $this->get(route('expense-claims.show', $claim))->assertOk()->assertSee('AUNG KO — ');

        // person 1 replaces slot 10 (wrong file) and empties slot 9 → those copies go, the new one comes
        $old10 = $proofs[1];
        $this->saveEmployee($empA->fresh(), [
            'employee_doc_10' => UploadedFile::fake()->image('rc2-right.jpg'),
            'remove_employee_doc_9' => '1',
        ], $claim);
        $this->assertDatabaseMissing('expense_claim_proofs', ['id' => $proofs[0]->id]);
        $this->assertDatabaseMissing('expense_claim_proofs', ['id' => $old10->id]);
        Storage::disk('local')->assertMissing($old10->path);
        $left = ExpenseClaimProof::where('expense_claim_id', $claim->id)->orderBy('id')->get();
        $this->assertSame([$empB->id, $empA->id], $left->pluck('employee_id')->all());
        $this->assertSame('employee_doc_10', $left[1]->source_field);

        // the photo is not a receipt; a save with nothing attached changes nothing
        $this->saveEmployee($empB->fresh(), ['employeePhoto' => UploadedFile::fake()->image('me.jpg')], $claim);
        $this->saveEmployee($empB->fresh(), ['name_list_number' => 'RA-NEW'], $claim);
        $this->assertSame(2, ExpenseClaimProof::where('expense_claim_id', $claim->id)->count());
    }

    public function test_slips_of_many_qr_codes_go_in_one_place_and_let_the_payment_be_recorded(): void
    {
        $wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-'.uniqid()]);
        // 3 people, 3 QR codes of their own
        $people = collect([1, 2, 3])->map(function ($n) use ($wt) {
            $e = $this->workflowPerson($wt, 'P'.$n);
            $ch = PaymentChannel::create(['kind' => 'qr', 'payee_name' => 'QR '.$n, 'created_by' => auth()->id(),
                'files' => [['path' => 'payment_channels/q'.$n.'.png', 'name' => 'q.png', 'mime' => 'image/png']]]);
            Storage::disk('local')->put('payment_channels/q'.$n.'.png', 'x');
            $e->update(['payment_channel_id' => $ch->id]);

            return $e;
        });
        $claim = $this->claim($people->all());

        $page = $this->get(route('expense-claims.show', $claim))->assertOk()->getContent();
        $this->assertStringContainsString('data-combined-proofs', $page);
        $this->assertMatchesRegularExpression('/<button[^>]*data-pay-btn[^>]*disabled/', $page);   // no slip yet

        // three slips at once in the whole-claim box (the attach box sends one file per request)
        foreach ([1, 2, 3] as $n) {
            $this->postJson(route('expense-claims.proofs.store', $claim), ['combined' => 1, 'kind' => 'slip',
                'files' => [UploadedFile::fake()->image("slip$n.jpg")]])->assertOk();
        }
        $this->assertSame(3, $claim->proofs()->where('combined', true)->where('kind', 'slip')->whereNull('payment_channel_id')->count());
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*data-pay-btn[^>]*disabled/', $this->get(route('expense-claims.show', $claim))->getContent());

        // enough to record the payment — no slip per QR needed
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString()])->assertSessionHas('success');
        $this->assertSame('paid', $claim->fresh()->status);

        // the PDF has them: one page each after the channels (3 more pages than without them)
        $pages = function () use ($claim) {
            $res = $this->postJson(route('expense-claims.pdf', $claim))->assertOk()->json();
            $task = \App\Models\DownloadTask::findOrFail($res['task_id']);
            $this->assertSame('completed', $task->status, (string) $task->error_message);

            return preg_match_all('/\/Type\s*\/Page[^s]/', Storage::disk('local')->get($task->file_path));
        };
        $with = $pages();
        $claim->proofs()->where('combined', true)->delete();
        $this->assertSame($with - 3, $pages());
    }

    public function test_combined_proofs_never_move_to_a_channel_and_per_channel_still_works(): void
    {
        $wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-'.uniqid()]);
        $a = $this->workflowPerson($wt, 'AUNG');
        $a->update(['payment_channel_id' => null]);   // "not specified yet"
        $claim = $this->claim([$a]);
        $this->postJson(route('expense-claims.proofs.store', $claim), ['combined' => 1, 'kind' => 'receipt', 'files' => [UploadedFile::fake()->image('r.jpg')]])->assertOk();
        $this->postJson(route('expense-claims.proofs.store', $claim), ['channel' => 0, 'kind' => 'slip', 'files' => [UploadedFile::fake()->image('s.jpg')]])->assertOk();
        $this->assertSame(1, $claim->proofs()->where('combined', false)->whereNull('payment_channel_id')->count());

        // the "not specified" part gets a channel: its own slip follows it, the combined receipt stays the claim's
        $this->post(route('expense-claims.channel', $claim), ['channel' => 0, 'channel_kind' => 'bank', 'payee_name' => 'X', 'account_number' => '123'])->assertRedirect();
        $chId = $a->fresh()->payment_channel_id;
        $this->assertNotNull($chId);
        $this->assertSame(1, $claim->proofs()->where('combined', false)->where('payment_channel_id', $chId)->count());
        $this->assertSame(1, $claim->proofs()->where('combined', true)->whereNull('payment_channel_id')->count());
        // a channel slip still lets the payment be recorded, as before (a changed channel asks for approval again)
        $claim->refresh()->update(['status' => 'approved']);
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString()])->assertSessionHas('success');
    }

    /** Print Screen → crop → Ctrl+V too early: the browser can hand over an EMPTY picture (2026-12-23 bug) */
    public function test_an_empty_or_broken_pasted_picture_is_refused_clearly_and_never_saved(): void
    {
        $claim = $this->claim([$this->workflowPerson(WorkType::create(['name' => 'w', 'slug' => 'w-'.uniqid()]), 'P1')]);
        $real = function (string $name, string $bytes) {   // a real upload, so the file is really looked at
            $p = tempnam(sys_get_temp_dir(), 'pp');
            file_put_contents($p, $bytes);

            return new UploadedFile($p, $name, 'image/png', null, true);
        };
        $im = imagecreatetruecolor(500, 800);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        foreach (['empty' => '', 'half' => substr($png, 0, intdiv(strlen($png), 2)), 'header only' => substr($png, 0, 40)] as $case => $bytes) {
            $r = $this->postJson(route('expense-claims.proofs.store', $claim), ['combined' => 1, 'kind' => 'slip', 'files' => [$real('pasted-1.png', $bytes)]]);
            $r->assertStatus(422);
            $this->assertStringContainsString('paste', strtolower($r->json('message')), $case);
        }
        $this->assertSame(0, ExpenseClaimProof::count());
        // a good screenshot goes in
        $this->postJson(route('expense-claims.proofs.store', $claim), ['combined' => 1, 'kind' => 'slip', 'files' => [$real('pasted-2.png', $png)]])->assertOk();
        $this->assertSame(1, ExpenseClaimProof::count());
        // the page shows the message in Thai for Thai users
        app()->setLocale('th');
        $this->assertStringContainsString('Ctrl+V', __('The picture was empty or could not be read (:n) — wait a moment and press Ctrl+V again, or attach the file.'));
    }

    public function test_nothing_is_linked_outside_the_claim_page_or_outside_approved(): void
    {
        $wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-'.uniqid()]);
        $a = $this->workflowPerson($wt, 'AUNG KO');
        $stranger = Employee::factory()->create(['employer_id' => $this->employer->id]);
        $claim = $this->claim([$a]);

        // from the Workflow / Employees menu (no claim sent with the save)
        $this->saveEmployee($a->employee, ['employee_doc_9' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')], null);
        // someone not on this claim
        $this->saveEmployee($stranger, ['employee_doc_9' => UploadedFile::fake()->create('y.pdf', 5, 'application/pdf')], $claim);
        $this->assertSame(0, ExpenseClaimProof::count());

        // after payment: finished, nothing more is linked; same while still waiting for approval
        foreach (['paid', 'pending'] as $status) {
            $claim->update(['status' => $status]);
            $res = $this->saveEmployee($a->employee->fresh(), ['employee_doc_11' => UploadedFile::fake()->create('z.pdf', 5, 'application/pdf')], $claim)->json();
            $this->assertNull($res['claim_receipts']);
        }
        $this->assertSame(0, ExpenseClaimProof::count());

        // a receipt copied while approved stays when the employee's file is changed after payment
        $claim->update(['status' => 'approved']);
        $this->saveEmployee($a->employee->fresh(), ['employee_doc_12' => UploadedFile::fake()->create('r.pdf', 5, 'application/pdf')], $claim);
        $claim->update(['status' => 'paid']);
        $this->saveEmployee($a->employee->fresh(), ['remove_employee_doc_12' => '1'], $claim);
        $this->assertSame(1, ExpenseClaimProof::count());
    }

    /** 2026-12-26: the claim page has the same tick boxes + toolbar; the box stays when a person is refreshed in place */
    public function test_claim_page_people_can_be_ticked_with_their_job_card(): void
    {
        $wt = WorkType::create(['name' => 'ย้ายนายจ้าง', 'slug' => 'move-'.uniqid()]);
        $e = $this->workflowPerson($wt, 'TICK', 'REQ-9');
        $claim = $this->claim([$e]);
        $html = $this->get(route('expense-claims.show', $claim))->assertOk()
            ->assertSee('id="claim-people-bar"', false)->assertSee('cp-bulk-card-images-btn', false)->assertSee('cp-bulk-advanced-edit-btn', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/employee-checkbox[^>]*value="'.$e->employee_id.'"[^>]*data-request-context="item:'.$e->context_id.'"[^>]*data-production-item-id="'.$e->context_id.'"/s', $html);
        // 🔍 preview after the employee name and the employer name (2026-12-26)
        $this->assertStringContainsString('data-model-type="employee" data-model-id="'.$e->employee_id.'"', $html);
        $this->assertStringContainsString('data-model-type="employer" data-model-id="'.$e->employer_id.'"', $html);
        // outside [data-emp-person] (that part is swapped after an employee save)
        $this->assertMatchesRegularExpression('/employee-checkbox[^>]*value="'.$e->employee_id.'"[^>]*>\s*<div class="flex-grow-1">\s*<div class="d-flex gap-2 align-items-start"\s+data-emp-person/s', $html);
    }
}
