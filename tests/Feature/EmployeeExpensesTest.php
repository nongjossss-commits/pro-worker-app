<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Employee;
use App\Models\EmployeeExpense;
use App\Models\Employer;
use App\Models\ExpenseClaim;
use App\Models\LedgerEntry;
use App\Models\PaymentChannel;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\ResolutionTab;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-11-27 — work expenses on job cards and expense claims:
 * record on a card (lines, QR / account, proof files) any number of times while
 * the card is open → bulk with ONE shared payment channel → accounting makes a
 * claim from selected employees → approve → pay (posted to the books) / undo /
 * cancel (expenses freed) → PDF (one file / one per person).
 */
class EmployeeExpensesTest extends TestCase
{
    use RefreshDatabase;

    private Employer $employer;
    private WorkType $wt;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Role::findOrCreate('super-admin');
        $u = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $u->assignRole('super-admin');
        $this->actingAs($u);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->employer = Employer::factory()->create(['employerNameTh' => 'บริษัท ทดสอบ จำกัด']);
        $this->wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-' . uniqid()]);
    }

    private function workflowItem(string $status = 'pending'): ProductionItem
    {
        $order = ProductionOrder::firstOrCreate(['employer_id' => $this->employer->id, 'work_type_id' => $this->wt->id, 'status' => 'active'], ['type' => 'employer']);

        return ProductionItem::create([
            'production_order_id' => $order->id,
            'employee_id' => Employee::factory()->create(['employer_id' => $this->employer->id])->id,
            'status' => $status,
        ]);
    }

    private function record(ProductionItem $item, array $extra = [])
    {
        return $this->post(route('employee-expenses.store'), array_merge([
            'employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id,
            'lines' => [['description' => 'ค่าเปลี่ยนนายจ้าง', 'amount' => 400], ['description' => 'ค่าประกัน', 'amount' => 590]],
            'channel_mode' => 'new', 'channel_kind' => 'qr', 'payee_name' => 'นาย ก',
            'channel_files' => [UploadedFile::fake()->image('qr.png', 300, 300)],
            'evidence' => [UploadedFile::fake()->image('proof1.jpg', 800, 600), UploadedFile::fake()->image('proof2.png', 600, 800)],
        ], $extra), ['Accept' => 'application/json']);
    }

    /** Maker ≠ checker: another authorised approver approves (2026-11-28). */
    private function approveByAnother(ExpenseClaim $claim): void
    {
        $me = auth()->user();
        $boss = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $boss->assignRole('super-admin');
        $this->actingAs($boss)->post(route('expense-claims.approve', $claim))->assertRedirect();
        $this->actingAs($me);
    }

    /**
     * The claim document is made in the background (Download Center, 2026-11-28):
     * start it, let it run (after the response), and give back the finished file.
     */
    private function claimDoc(ExpenseClaim $claim, string $mode = 'single', array $params = []): string
    {
        $res = $this->postJson(route('expense-claims.pdf', $claim), ($mode === 'per_person' ? ['mode' => 'per_person'] : []) + $params)->assertOk()->json();
        $task = \App\Models\DownloadTask::findOrFail($res['task_id']);
        $this->assertSame('completed', $task->status, (string) $task->error_message);
        $this->assertSame($mode === 'per_person' ? 'expense_claim_zip' : 'expense_claim_pdf', $task->type);
        $path = Storage::disk('local')->path($task->file_path);
        $this->assertFileExists($path);
        // handed out by the Download Center, to its owner only
        $this->get(route('admin.downloads.download', $task))->assertOk();

        return $path;
    }

    /** A transfer slip for every payment channel of the claim (needed before "paid"). */
    private function attachSlips(ExpenseClaim $claim): void
    {
        foreach ($claim->expenses()->get()->pluck('payment_channel_id')->unique() as $ch) {
            $this->post(route('expense-claims.proofs.store', $claim), ['channel' => $ch ?: 0, 'kind' => 'slip', 'files' => [UploadedFile::fake()->image('slip.jpg')]])->assertRedirect();
        }
    }

    public function test_record_on_a_card_many_times_until_it_is_finished(): void
    {
        $item = $this->workflowItem();
        $this->record($item)->assertOk()->assertJson(['success' => true]);
        $e = EmployeeExpense::firstOrFail();
        $this->assertSame('990.00', (string) $e->total);
        $this->assertSame('workflow', $e->menu);
        $this->assertSame(2, $e->lines()->count());
        $this->assertSame(2, $e->files()->count());
        Storage::disk('local')->assertExists($e->files->first()->path);
        $this->assertCount(1, $e->paymentChannel->files);
        $this->assertFalse($e->paymentChannel->is_shared);

        // a second one on the same card, reusing the QR already recorded
        $this->post(route('employee-expenses.store'), [
            'employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id,
            'lines' => [['description' => 'ค่าตีวีซ่า', 'amount' => 500]], 'channel_mode' => 'existing', 'channel_id' => $e->payment_channel_id,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(2, EmployeeExpense::where('payment_channel_id', $e->payment_channel_id)->count());

        $counts = $this->postJson(route('employee-expenses.counts'), ['cards' => [['employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id]]])->json();
        $c = $counts["production_item:{$item->id}:{$item->employee_id}"];
        $this->assertSame([2, 2, 0, 0, 1490.0], [$c['count'], $c['open'], $c['wait'], $c['paid'], (float) $c['total']]);

        $panel = $this->get(route('employee-expenses.panel', ['employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id]))->assertOk()->getContent();
        $this->assertStringContainsString('ค่าเปลี่ยนนายจ้าง', $panel);
        $this->assertStringContainsString('x-data="expenseForm(', $panel);

        // finished card: no new expenses (the old ones stay)
        $item->update(['status' => 'completed']);
        $this->record($item)->assertStatus(422);
        $this->assertSame(2, EmployeeExpense::count());

        // a card of someone else is refused
        $other = $this->workflowItem();
        $this->post(route('employee-expenses.store'), ['employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $other->id, 'lines' => [['description' => 'x', 'amount' => 1]], 'channel_mode' => 'none'], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_registration_and_renewal_cards(): void
    {
        $reg = ResolutionTab::create(['name' => 'มติ 24 ก.ค.', 'type' => 'registration', 'slug' => 'r1', 'sort_order' => 1]);
        $emp = Employee::factory()->create(['employer_id' => $this->employer->id, 'resolution_tab_id' => $reg->id, 'status' => 'registration_pending']);
        $this->post(route('employee-expenses.store'), ['employee_id' => $emp->id, 'context_type' => 'registration', 'context_id' => $reg->id, 'lines' => [['description' => 'ค่าธรรมเนียม', 'amount' => 1900]], 'channel_mode' => 'none'], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('มติลงทะเบียน › มติ 24 ก.ค.', EmployeeExpense::first()->context_label);

        // renewal through a link (still a registration employee)
        $ren = ResolutionTab::create(['name' => 'ต่ออายุ 1', 'type' => 'renewal', 'slug' => 'n1', 'sort_order' => 1]);
        \App\Models\EmployeeRenewalLink::create(['employee_id' => $emp->id, 'resolution_tab_id' => $ren->id, 'status' => 'renewal_pending']);
        $this->post(route('employee-expenses.store'), ['employee_id' => $emp->id, 'context_type' => 'renewal', 'context_id' => $ren->id, 'lines' => [['description' => 'ค่าต่ออายุ', 'amount' => 1000]], 'channel_mode' => 'none'], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('renewal', EmployeeExpense::latest('id')->first()->menu);

        // not on that tab
        $this->post(route('employee-expenses.store'), ['employee_id' => Employee::factory()->create()->id, 'context_type' => 'registration', 'context_id' => $reg->id, 'lines' => [['description' => 'x', 'amount' => 1]], 'channel_mode' => 'none'], ['Accept' => 'application/json'])->assertStatus(422);
    }

    /** What the group popup sends: lines + per person in / cells (amount per line or ''). */
    private function saveGroup(array $people, array $extra = [])
    {
        return $this->post(route('employee-expenses.bulk'), array_merge([
            'menu' => 'workflow', 'tab' => $this->wt->slug,
            'lines' => [['description' => 'ค่าเปลี่ยนนายจ้าง', 'amount' => 400], ['description' => 'ค่าประกัน', 'amount' => 590], ['description' => 'ค่าใบแพทย์', 'amount' => 100]],
            'people' => $people,
            'channel_mode' => 'later',
        ], $extra), ['Accept' => 'application/json']);
    }

    public function test_group_items_ticked_per_person_with_own_amounts_and_one_shared_channel(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        $c = $this->workflowItem();
        $noCard = Employee::factory()->create(['employer_id' => $this->employer->id]);

        $form = $this->post(route('employee-expenses.bulk-form'), ['menu' => 'workflow', 'tab' => $this->wt->slug, 'employee_ids' => [$a->employee_id, $b->employee_id, $noCard->id]])->assertOk()->getContent();
        $this->assertStringContainsString('expenseBulk(', $form);

        // everyone pays the change of employer fee; only A and B buy insurance (B a different price); only C the medical certificate
        $res = $this->saveGroup([
            ['id' => $a->employee_id, 'in' => 1, 'cells' => [400, 590, '']],
            ['id' => $b->employee_id, 'in' => 1, 'cells' => [400, 650, '']],
            ['id' => $c->employee_id, 'in' => 1, 'cells' => [400, '', 100]],
            ['id' => $noCard->id, 'in' => 1, 'cells' => [400, '', '']],
        ], ['channel_mode' => 'set', 'channel_kind' => 'qr', 'channel_files' => [UploadedFile::fake()->image('group-qr.png')],
            'evidence' => [$a->employee_id => [UploadedFile::fake()->image('a.jpg')]]])->assertOk()->json();
        $this->assertCount(1, $res['skipped'], 'the one without an open card here is skipped');

        $channel = PaymentChannel::firstOrFail();
        $this->assertTrue($channel->is_shared);
        $this->assertSame(3, $channel->expenses()->where('in_group', true)->count());
        $total = fn ($item) => (string) EmployeeExpense::where('employee_id', $item->employee_id)->first()->total;
        $this->assertSame('990.00', $total($a));
        $this->assertSame('1050.00', $total($b));
        $this->assertSame('500.00', $total($c));
        $this->assertSame(['ค่าเปลี่ยนนายจ้าง', 'ค่าใบแพทย์'], EmployeeExpense::where('employee_id', $c->employee_id)->first()->lines->pluck('description')->all());
        $this->assertSame(1, EmployeeExpense::where('employee_id', $a->employee_id)->first()->files()->count());
    }

    public function test_save_now_with_channel_later_then_carry_on_with_the_group(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        $c = $this->workflowItem();
        $this->saveGroup([
            ['id' => $a->employee_id, 'in' => 1, 'cells' => [400, '', '']],
            ['id' => $b->employee_id, 'in' => 1, 'cells' => [400, '', '']],
        ])->assertOk();
        $group = PaymentChannel::firstOrFail();
        $this->assertSame('none', $group->kind, 'payment channel to be filled in later');
        $this->assertFalse($group->isSpecified());

        // later: tick ONE member (+ someone new) → the popup offers the group
        $offer = $this->post(route('employee-expenses.bulk-form'), ['menu' => 'workflow', 'tab' => $this->wt->slug, 'employee_ids' => [$b->employee_id]])->assertOk()->getContent();
        $this->assertStringContainsString('openGroup(' . $group->id . ')', $offer);
        $open = $this->post(route('employee-expenses.bulk-form'), ['menu' => 'workflow', 'tab' => $this->wt->slug, 'group_id' => $group->id, 'employee_ids' => [$b->employee_id, $c->employee_id]])->assertOk()->getContent();
        $this->assertStringContainsString('&quot;member&quot;:true', $open);
        $this->assertStringContainsString('ค่าเปลี่ยนนายจ้าง', $open);

        // fill in the QR for everybody, add insurance for A, add C, take B out
        $this->saveGroup([
            ['id' => $a->employee_id, 'in' => 1, 'cells' => [400, 590, '']],
            ['id' => $b->employee_id, 'in' => 0, 'cells' => ['', '', '']],
            ['id' => $c->employee_id, 'in' => 1, 'cells' => [400, '', '']],
        ], ['group_id' => $group->id, 'channel_mode' => 'set', 'channel_kind' => 'bank', 'bank_name' => 'กสิกรไทย', 'account_number' => '123-4-56789-0'])->assertOk();
        $group->refresh();
        $this->assertSame('bank', $group->kind);
        $this->assertSame(1, PaymentChannel::count(), 'same group, no new one');
        $this->assertEqualsCanonicalizing([$a->employee_id, $c->employee_id], $group->expenses()->pluck('employee_id')->all());
        $this->assertSame('990.00', (string) EmployeeExpense::where('employee_id', $a->employee_id)->first()->total);

        // a member can still add their own expense on their card later (even through the group's account)
        $this->post(route('employee-expenses.store'), [
            'employee_id' => $a->employee_id, 'context_type' => 'production_item', 'context_id' => $a->id,
            'lines' => [['description' => 'ค่าตีวีซ่า', 'amount' => 500]], 'channel_mode' => 'existing', 'channel_id' => $group->id,
        ], ['Accept' => 'application/json'])->assertOk();
        $own = EmployeeExpense::where('employee_id', $a->employee_id)->where('in_group', false)->firstOrFail();
        $this->assertSame($group->id, $own->payment_channel_id);
        // the group's expense is changed only in the group popup
        $groupExpense = EmployeeExpense::where('employee_id', $a->employee_id)->where('in_group', true)->firstOrFail();
        $this->post(route('employee-expenses.update', $groupExpense), ['lines' => [['description' => 'x', 'amount' => 1]], 'channel_mode' => 'keep'], ['Accept' => 'application/json'])->assertStatus(422);
        $this->deleteJson(route('employee-expenses.destroy', $groupExpense))->assertStatus(422);
        $panel = $this->get(route('employee-expenses.panel', ['employee_id' => $a->employee_id, 'context_type' => 'production_item', 'context_id' => $a->id]))->getContent();
        $this->assertStringContainsString('expenseOpenGroup(' . $group->id, $panel);
    }

    public function test_group_partly_on_a_claim_keeps_those_and_its_channel(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        $this->saveGroup([
            ['id' => $a->employee_id, 'in' => 1, 'cells' => [400, '', '']],
            ['id' => $b->employee_id, 'in' => 1, 'cells' => [400, '', '']],
        ], ['channel_mode' => 'set', 'channel_kind' => 'bank', 'account_number' => '999'])->assertOk();
        $group = PaymentChannel::firstOrFail();
        $aExp = EmployeeExpense::where('employee_id', $a->employee_id)->first();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$aExp->id]])->assertOk();

        // B can still change; A (claimed) is not taken out of the group even if unticked
        $this->saveGroup([
            ['id' => $a->employee_id, 'in' => 0, 'cells' => ['', '', '']],
            ['id' => $b->employee_id, 'in' => 1, 'cells' => [500, '', '']],
        ], ['group_id' => $group->id, 'channel_mode' => 'keep'])->assertOk();
        $this->assertSame('400.00', (string) $aExp->fresh()->total);
        $this->assertNotNull($aExp->fresh()->expense_claim_id);
        $this->assertSame('500.00', (string) EmployeeExpense::where('employee_id', $b->employee_id)->first()->total);
        $this->assertSame('999', $group->fresh()->account_number);

        // 2026-12-23: while the claim waits for approval the channel can still be fixed …
        $this->saveGroup([
            ['id' => $a->employee_id, 'in' => 1, 'cells' => [450, '', '']],
            ['id' => $b->employee_id, 'in' => 1, 'cells' => [500, '', '']],
        ], ['group_id' => $group->id, 'channel_mode' => 'set', 'channel_kind' => 'bank', 'account_number' => '888'])->assertOk();
        $this->assertSame('888', $group->fresh()->account_number);
        $this->assertSame('450.00', (string) $aExp->fresh()->total);
        $this->assertSame('450.00', (string) ExpenseClaim::first()->total);   // the claim follows
        // … once approved it can't change any more
        $this->approveByAnother(ExpenseClaim::first());
        $this->saveGroup([['id' => $b->employee_id, 'in' => 1, 'cells' => [500, '', '']]], ['group_id' => $group->id, 'channel_mode' => 'later'])->assertStatus(422);
    }

    public function test_claim_approve_pay_undo_cancel_and_locking(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        $this->record($a)->assertOk();
        $this->record($b)->assertOk();
        $ids = EmployeeExpense::pluck('id')->all();

        $prep = $this->post(route('expense-claims.prepare'), ['employee_ids' => [$a->employee_id, $b->employee_id]])->assertOk()->getContent();
        $this->assertStringContainsString('expenseClaim(', $prep);

        $res = $this->postJson(route('expense-claims.store'), ['expense_ids' => $ids, 'note' => 'เบิกรอบ 1'])->assertOk()->json();
        $claim = ExpenseClaim::firstOrFail();
        $this->assertSame('pending', $claim->status);
        $this->assertSame('1980.00', (string) $claim->total);
        $this->assertStringContainsString($claim->claim_no, $res['message']);
        $this->assertMatchesRegularExpression('/^EC-\d{4}-0001$/', $claim->claim_no);

        // waiting for approval (2026-12-23): can still be edited (the claim total follows) but not deleted, no second claim
        $e = EmployeeExpense::first();
        $lines = $e->lines->map(fn ($l) => ['description' => $l->description, 'amount' => (float) $l->amount])->all();
        $this->post(route('employee-expenses.update', $e), ['lines' => $lines, 'channel_mode' => 'keep'], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('1980.00', (string) $claim->fresh()->total);
        $this->deleteJson(route('employee-expenses.destroy', $e))->assertStatus(422);
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e->id]])->assertStatus(422);
        // nothing left to claim for these people
        $this->assertStringNotContainsString('expense_ids', $this->post(route('expense-claims.prepare'), ['employee_ids' => [$a->employee_id]])->getContent());

        // pay only after approval
        $bank = BankAccount::create(['bank_name' => 'Test Bank', 'account_number' => '123', 'account_name' => 'Co', 'is_active' => true]);
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString(), 'bank_account_id' => $bank->id]);
        $this->assertSame('pending', $claim->fresh()->status);
        // the maker can't approve their own claim
        $this->post(route('expense-claims.approve', $claim))->assertRedirect();
        $this->assertSame('pending', $claim->fresh()->status);
        $this->approveByAnother($claim);
        $claim->refresh();
        $this->assertSame('approved', $claim->status);
        $this->assertSame('direct', $claim->approval_method);
        $this->assertNotSame($claim->created_by, $claim->approved_by);
        // approved → locked: no edit
        $this->post(route('employee-expenses.update', $e), ['lines' => [['description' => 'x', 'amount' => 1]], 'channel_mode' => 'keep'], ['Accept' => 'application/json'])->assertStatus(422);

        // no slip for the channels yet → not paid
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString(), 'bank_account_id' => $bank->id])->assertRedirect();
        $this->assertSame('approved', $claim->fresh()->status);
        $this->attachSlips($claim);
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString(), 'bank_account_id' => $bank->id, 'slip' => UploadedFile::fake()->image('slip.jpg')])->assertRedirect();
        $claim->refresh();
        $this->assertSame('paid', $claim->status);
        $entry = LedgerEntry::where('source_type', ExpenseClaim::class)->where('source_id', $claim->id)->firstOrFail();
        $this->assertSame('expense', $entry->type);
        $this->assertSame(1980.0, (float) $entry->gross_amount);

        // a paid claim can't be cancelled; undo payment first
        $this->post(route('expense-claims.cancel', $claim))->assertRedirect();
        $this->assertSame('paid', $claim->fresh()->status);
        $this->post(route('expense-claims.unpay', $claim))->assertRedirect();
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertNull(LedgerEntry::where('source_type', ExpenseClaim::class)->where('source_id', $claim->id)->first());

        $this->post(route('expense-claims.cancel', $claim), ['cancel_reason' => 'ยอดผิด'])->assertRedirect();
        $this->assertSame('cancelled', $claim->fresh()->status);
        $this->assertSame(2, EmployeeExpense::open()->count(), 'freed for another claim');
        $this->get(route('expense-claims.show', $claim))->assertOk()->assertSee('ยอดผิด');
        $this->postJson(route('expense-claims.store'), ['expense_ids' => $ids])->assertOk();
        $this->assertSame('EC-' . now()->format('Y') . '-0002', ExpenseClaim::latest('id')->first()->claim_no);
    }

    public function test_claim_pdf_one_file_and_one_per_person(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        $this->record($a)->assertOk();
        // b: a "PDF" proof file that isn't really a PDF → notice page, nothing breaks
        $this->record($b, ['evidence' => [UploadedFile::fake()->create('scan.pdf', 5, 'application/pdf')]])->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::first();

        $this->get(route('expense-claims.show', $claim))->assertOk()->assertSee($claim->claim_no)->assertSee('ค่าเปลี่ยนนายจ้าง');
        // View PDF (2026-11-30): the list and the claim page have a "view, don't download" button —
        // the same background PDF, opened in the viewer (data-bg-view)
        $viewForm = 'action="' . route('expense-claims.pdf', $claim) . '" data-pdf-parts data-bg-view="' . $claim->claim_no . '"';
        $this->assertStringContainsString($viewForm, $this->get(route('expense-claims.show', $claim))->getContent());
        $this->assertStringContainsString($viewForm, $this->get(route('expense-claims.index'))->getContent());

        $path = $this->claimDoc($claim);
        $this->assertStringEndsWith('.pdf', $path);
        $body = file_get_contents($path);
        $this->assertStringStartsWith('%PDF', $body);
        // summary + 2 channel pages + a: their details with the 1st picture under them, the 2nd picture
        // + b: their details, the notice page for the broken file = 7 (2026-11-30: the 1st picture shares the page)
        // 2026-12-23: the QR takes only the top quarter — each person's page goes under their channel's QR = 5
        $this->assertSame(5, preg_match_all('/\/Type\s*\/Page[^s]/', $body));

        $path = $this->claimDoc($claim, 'per_person');
        $z = new \ZipArchive();
        $this->assertTrue($z->open($path) === true);
        $this->assertSame(3, $z->numFiles, 'summary + one PDF per person');
        $z->close();
    }

    /** 2026-11-30: the user ticks what goes in the file besides the summary page */
    public function test_claim_pdf_only_the_ticked_documents(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        $this->record($a)->assertOk(); // 2 pictures of proof of work
        $this->record($b, ['evidence' => [UploadedFile::fake()->create('scan.pdf', 5, 'application/pdf')]])->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::first();
        $this->approveByAnother($claim);
        $this->attachSlips($claim); // a slip for each of the 2 channels

        // the window to tick them is on the claim page and the list
        foreach ([route('expense-claims.show', $claim), route('expense-claims.index')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('id="claimPdfPartsModal"', $html);
            foreach (['evidence', 'qr', 'slips', 'receipts', 'approval'] as $part) {
                $this->assertStringContainsString('value="' . $part . '" id="claimPart_' . $part . '"', $html);
            }
        }

        $pages = fn (string $path) => preg_match_all('/\/Type\s*\/Page[^s]/', file_get_contents($path));
        // nothing chosen (as before): summary + 2 channel pages + 2 slips + a (2) + b (2) = 9
        // 2026-12-23: a and b start under their channel's QR (top quarter) = 7
        $this->assertSame(7, $pages($this->claimDoc($claim)));
        // everything ticked = the same
        $this->assertSame(7, $pages($this->claimDoc($claim, 'single', ['parts_set' => 1, 'parts' => ['evidence', 'qr', 'slips', 'receipts', 'approval']])));
        // nothing ticked: the summary only
        $this->assertSame(1, $pages($this->claimDoc($claim, 'single', ['parts_set' => 1])));
        // only the QR pages
        $this->assertSame(3, $pages($this->claimDoc($claim, 'single', ['parts_set' => 1, 'parts' => ['qr']])));
        // only the slips (no QR pages)
        $this->assertSame(3, $pages($this->claimDoc($claim, 'single', ['parts_set' => 1, 'parts' => ['slips']])));
        // only the proof of work
        $this->assertSame(5, $pages($this->claimDoc($claim, 'single', ['parts_set' => 1, 'parts' => ['evidence']])));
        // QR + slips, no proof of work, an unknown part ignored — each slip under its QR (2026-12-23) = 3
        $this->assertSame(3, $pages($this->claimDoc($claim, 'single', ['parts_set' => 1, 'parts' => ['qr', 'slips', 'nonsense']])));

        // per person: still the summary + one PDF each; with nothing ticked each is just the person's page
        $path = $this->claimDoc($claim, 'per_person', ['parts_set' => 1]);
        $z = new \ZipArchive();
        $this->assertTrue($z->open($path) === true);
        $this->assertSame(3, $z->numFiles);
        for ($i = 1; $i < $z->numFiles; $i++) {
            $this->assertSame(1, preg_match_all('/\/Type\s*\/Page[^s]/', $z->getFromIndex($i)), $z->getNameIndex($i));
        }
        $z->close();
    }

    public function test_proof_of_payment_per_channel_slip_and_receipt(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        $c = $this->workflowItem();
        // A + B: one group QR; C: no payment channel
        $this->post(route('employee-expenses.bulk'), [
            'menu' => 'workflow', 'tab' => $this->wt->slug,
            'lines' => [['description' => 'ค่าเปลี่ยนนายจ้าง', 'amount' => 400]],
            'people' => [['id' => $a->employee_id, 'in' => 1, 'cells' => [400]], ['id' => $b->employee_id, 'in' => 1, 'cells' => [400]]],
            'channel_mode' => 'set', 'channel_kind' => 'qr', 'channel_files' => [UploadedFile::fake()->image('qr.png')],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->post(route('employee-expenses.store'), [
            'employee_id' => $c->employee_id, 'context_type' => 'production_item', 'context_id' => $c->id,
            'lines' => [['description' => 'ค่าใบแพทย์', 'amount' => 100]], 'channel_mode' => 'none',
        ], ['Accept' => 'application/json'])->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $group = PaymentChannel::firstOrFail();

        // not before approval
        $this->post(route('expense-claims.proofs.store', $claim), ['channel' => $group->id, 'kind' => 'slip', 'files' => [UploadedFile::fake()->image('slip.jpg')]]);
        $this->assertSame(0, $claim->proofs()->count());
        $this->approveByAnother($claim);

        // the group's slip + receipt once for everybody; and for the "no channel" part
        $this->post(route('expense-claims.proofs.store', $claim), ['channel' => $group->id, 'kind' => 'slip', 'files' => [UploadedFile::fake()->image('slip.jpg')]])->assertRedirect();
        $this->post(route('expense-claims.proofs.store', $claim), ['channel' => $group->id, 'kind' => 'receipt', 'files' => [UploadedFile::fake()->image('receipt1.jpg'), UploadedFile::fake()->image('receipt2.jpg')]])->assertRedirect();
        $this->post(route('expense-claims.proofs.store', $claim), ['channel' => 0, 'kind' => 'slip', 'files' => [UploadedFile::fake()->image('c-slip.jpg')]])->assertRedirect();
        $this->assertSame(4, $claim->proofs()->count());
        $this->assertSame(1, $claim->proofs()->whereNull('payment_channel_id')->count());
        // a channel that is not on this claim
        $other = PaymentChannel::create(['kind' => 'qr', 'is_shared' => false]);
        $this->post(route('expense-claims.proofs.store', $claim), ['channel' => $other->id, 'kind' => 'slip', 'files' => [UploadedFile::fake()->image('x.jpg')]]);
        $this->assertSame(4, $claim->proofs()->count());

        $show = $this->get(route('expense-claims.show', $claim))->assertOk()->getContent();
        $this->assertStringContainsString(route('expense-claims.proofs.file', $claim->proofs()->first()), $show);
        $this->get(route('expense-claims.proofs.file', $claim->proofs()->first()))->assertOk();

        // in the PDF: group channel page + its slip + 2 receipts, and the no-channel slip
        $body = file_get_contents($this->claimDoc($claim));
        $pages = preg_match_all('/\/Type\s*\/Page[^s]/', $body);
        $proof = $claim->proofs()->where('kind', 'receipt')->first();
        $this->delete(route('expense-claims.proofs.destroy', $proof))->assertRedirect();
        Storage::disk('local')->assertMissing($proof->path);
        $after = preg_match_all('/\/Type\s*\/Page[^s]/', file_get_contents($this->claimDoc($claim)));
        $this->assertSame($pages - 1, $after, 'each proof file is a page of the claim PDF');
    }

    public function test_finance_tab_shows_the_work_expenses_of_each_employee(): void
    {
        $item = $this->workflowItem();
        $this->record($item)->assertOk(); // 990
        $order = $item->order;
        $order->financialGroups()->create(['name' => 'G', 'financial_data' => ['pricing_mode' => 'per_head', 'pricing_tiers' => []]]);

        $html = html_entity_decode($this->get(route('production.finance_tab', $order->id))->assertOk()->getContent());
        $this->assertMatchesRegularExpression('/"id":' . $item->id . ',[^{]*?.*?"expense":\{"total":990,"n":1,"grp":0,"claimed":0\},"expense_ctx":\{"type":"production_item","id":' . $item->id . '\}/s', $html);
        $this->assertStringContainsString('billExpense(t)', $html);
        $this->assertStringContainsString('openItemExpense(item.id)', $html);

        // the bulk table shows passport / work permit / photo
        $form = html_entity_decode($this->post(route('employee-expenses.bulk-form'), ['menu' => 'workflow', 'tab' => $this->wt->slug, 'employee_ids' => [$item->employee_id]])->getContent());
        $this->assertStringContainsString('"passport":"' . $item->employee->employeePassport . '"', $form);
        $this->assertStringContainsString('"photo":', $form);
    }

    public function test_payment_channel_can_be_specified_on_the_claim(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        foreach ([$a, $b] as $it) {
            $this->post(route('employee-expenses.store'), [
                'employee_id' => $it->employee_id, 'context_type' => 'production_item', 'context_id' => $it->id,
                'lines' => [['description' => 'ค่าเปลี่ยนนายจ้าง', 'amount' => 400]], 'channel_mode' => 'none',
            ], ['Accept' => 'application/json'])->assertOk();
        }
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $this->get(route('expense-claims.show', $claim))->assertOk()->assertSee(route('expense-claims.channel', $claim));

        // the part without a channel gets ONE (shared) channel
        $this->post(route('expense-claims.channel', $claim), ['channel' => 0, 'channel_kind' => 'bank', 'bank_name' => 'กสิกรไทย', 'account_number' => '123'])->assertRedirect();
        $ch = PaymentChannel::firstOrFail();
        $this->assertTrue($ch->is_shared);
        $this->assertSame(2, EmployeeExpense::where('payment_channel_id', $ch->id)->count());
        // change it later, add a QR
        $this->post(route('expense-claims.channel', $claim), ['channel' => $ch->id, 'channel_kind' => 'qr', 'files' => [UploadedFile::fake()->image('qr.png')]])->assertRedirect();
        $this->assertSame('qr', $ch->fresh()->kind);
        $this->assertCount(1, $ch->fresh()->files);
        // nothing to give → refused
        $this->post(route('expense-claims.channel', $claim), ['channel' => $ch->id, 'channel_kind' => 'bank', 'remove_files' => [0]]);
        $this->assertCount(1, $ch->fresh()->files);

        // not once it is paid
        $this->approveByAnother($claim);
        $this->attachSlips($claim);
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString()]);
        $this->assertSame('paid', $claim->fresh()->status);
        $this->post(route('expense-claims.channel', $claim), ['channel' => $ch->id, 'channel_kind' => 'bank', 'account_number' => '999']);
        $this->assertNotSame('999', $ch->fresh()->account_number);
    }

    public function test_claims_page_waiting_list_period_report_and_hub(): void
    {
        $a = $this->workflowItem();
        $this->record($a)->assertOk(); // 990, waiting
        $page = $this->get(route('expense-claims.index', ['view' => 'waiting']))->assertOk()->getContent();
        // checkbox selection now also feeds the program-wide employee selection
        // (Advanced Edit / Export / Automated PDF), not just the local "picked" array (2026-12-02)
        $this->assertStringContainsString('toggle([' . $a->id . ']', $page);
        $this->assertStringContainsString($a->employee->employeePassport, $page);

        // today: made 990 → approved → carried forward 990 until paid
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $this->approveByAnother($claim);
        $r = \App\Services\Expenses\ExpenseClaimReport::for('day', now()->toDateString());
        $this->assertSame(1, $r->flows()['approved_direct']['n']);
        $this->assertSame(0, $r->flows()['approved_paper']['n']);
        $this->assertSame(['n' => 1, 'total' => 990.0], $r->flows()['made']);
        $this->assertSame(['n' => 1, 'total' => 990.0], $r->flows()['approved']);
        $this->assertSame(['n' => 0, 'total' => 0.0], $r->broughtForward());
        $this->assertSame(['n' => 1, 'total' => 990.0], $r->carriedForward());
        // tomorrow it is brought forward, until it is paid
        $tomorrow = \App\Services\Expenses\ExpenseClaimReport::for('day', now()->addDay()->toDateString());
        $this->assertSame(990.0, $tomorrow->broughtForward()['total']);
        $this->attachSlips($claim);
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString()]);
        $this->assertSame(0.0, \App\Services\Expenses\ExpenseClaimReport::for('day', now()->toDateString())->carriedForward()['total'], 'cleared → 0');
        $this->assertSame(['n' => 1, 'total' => 990.0], \App\Services\Expenses\ExpenseClaimReport::for('month', now()->toDateString())->flows()['paid']);

        $this->get(route('expense-claims.index', ['period' => 'week']))->assertOk();
        $hub = $this->get(route('finance.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('expense-claims.index', ['view' => 'waiting']), $hub);

        // the job menus have the "expenses recorded / not yet" filter
        $this->assertStringContainsString('js-xp-filter', $this->get(route('workflow.index', ['tab' => $this->wt->slug]))->getContent());
    }

    public function test_claim_page_edits_its_employees_and_has_a_clear_way_back(): void
    {
        $this->record($this->workflowItem())->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $this->approveByAnother($claim);
        $this->attachSlips($claim);
        $empId = $claim->expenses()->first()->employee_id;

        // the edit pop-up of the menus, opened per person from the claim (receipts / documents to the employee)
        $page = $this->get(route('expense-claims.show', $claim))->assertOk()->getContent();
        $this->assertStringContainsString('data-claim-edit-emp="' . $empId . '"', $page);
        $this->assertStringContainsString('data-emp-person="' . $empId . '"', $page);
        $this->assertStringContainsString('id="editEmployeeModal"', $page);
        $this->assertStringContainsString('window.editEmployeeLockedNewTab = true', $page);
        // thumbnail sizes come in <head>: a QR / slip picture must not show full size for a moment on load
        $head = strpos($page, '</head>');
        foreach (['.xp-thumb img', '.atb-tile > img'] as $css) {
            $this->assertNotFalse($at = strpos($page, $css), $css);
            $this->assertLessThan($head, $at, $css . ' must be in <head>');
        }
        // a clear way back at the top and a "Done" at the end — back to the list as it was left
        $this->assertStringContainsString(__('Back to expense claims'), $page);
        $this->assertStringContainsString('data-claim-done', $page);
        // the list remembers where it was left (2026-12-04: no longer the previous URL — after
        // recording a payment that was the claim itself, so "Back" went nowhere)
        $from = route('expense-claims.index', ['status' => 'approved']);
        $this->get($from)->assertOk();
        $back = $this->get(route('expense-claims.show', $claim))->getContent();
        $this->assertStringContainsString('href="' . e($from) . '" class="btn btn-success', $back);
        // the remove button of a slip sits in the bar under the picture (not on it)
        $this->assertMatchesRegularExpression('/class="atb-foot"><span class="atb-name">[^<]*<\/span>\s*<button type="button" class="atb-del"/', $page);

        // the edit form answers for the person on the claim
        $this->get(route('employees.edit', $empId), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        // without the right to edit employees: no button, no pop-up
        Permission::findOrCreate('view-finance'); Permission::findOrCreate('manage-expense-claims'); Permission::findOrCreate('edit-employees');
        $finance = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $finance->givePermissionTo(['view-finance', 'manage-expense-claims']);
        $plain = $this->actingAs($finance)->get(route('expense-claims.show', $claim))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-claim-edit-emp="', $plain);
        $this->assertStringNotContainsString('id="editEmployeeModal"', $plain);

        // a deleted employee stays on the claim, without the edit button
        Employee::findOrFail($empId)->delete();
        $u = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $u->assignRole('super-admin');
        $gone = $this->actingAs($u)->get(route('expense-claims.show', $claim))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-claim-edit-emp="' . $empId . '"', $gone);
        $this->assertStringContainsString(__('Employee deleted'), $gone);
    }

    public function test_claim_pdf_lists_people_with_photos_and_gives_pages_only_to_attachments(): void
    {
        Storage::fake('public');
        // 30 people, no proof-of-work files, no channel yet — one with a photo, the others show initials
        $items = collect(range(1, 30))->map(fn () => $this->workflowItem());
        Storage::disk('public')->put('employee_photos/p1.jpg', UploadedFile::fake()->image('p.jpg', 600, 800)->getContent());
        $items[0]->employee->forceFill(['employeePhoto' => 'employee_photos/p1.jpg'])->saveQuietly();
        foreach ($items as $it) {
            $this->record($it, ['channel_mode' => 'none', 'channel_files' => [], 'evidence' => []])->assertOk();
        }
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $countPages = fn ($path) => preg_match_all('/\/Type\s*\/Page[^s]/', file_get_contents($path));

        // the list runs over a few pages (30 rows) — not a page per person (it was 1 + 30)
        $pages = $countPages($this->claimDoc($claim));
        $this->assertGreaterThanOrEqual(2, $pages);
        $this->assertLessThanOrEqual(6, $pages);

        // one person gets a proof-of-work picture → exactly one page more (their details + the picture)
        $e = EmployeeExpense::firstOrFail();
        $e->files()->create(['path' => UploadedFile::fake()->image('proof.jpg', 800, 600)->store('employee_expenses/' . $e->id, 'local'), 'original_name' => 'proof.jpg', 'mime' => 'image/jpeg', 'size' => 1000]);
        $this->assertSame($pages + 1, $countPages($this->claimDoc($claim)));

        // the per-person ZIP still has a file for each person
        $z = new \ZipArchive();
        $this->assertTrue($z->open($this->claimDoc($claim, 'per_person')) === true);
        $this->assertSame(31, $z->numFiles, 'summary + 30 people');
        $z->close();
    }

    public function test_work_permit_type_shows_in_the_group_popup_and_on_the_claim(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        $a->employee->forceFill(['workPermitMOUGroup' => 'MOU'])->saveQuietly();
        $b->employee->forceFill(['workPermitMOUGroup' => 'อื่นๆ', 'workPermitMOUGroupOther' => 'มาตรา 59'])->saveQuietly();
        $this->assertSame('MOU', $a->employee->fresh()->workPermitTypeLabel());
        $this->assertSame('อื่นๆ (มาตรา 59)', $b->employee->fresh()->workPermitTypeLabel());
        $this->assertNull(Employee::factory()->create(['workPermitMOUGroup' => null])->workPermitTypeLabel());

        // the group popup (the people come as data for the table)
        $form = $this->post(route('employee-expenses.bulk-form'), ['menu' => 'workflow', 'tab' => $this->wt->slug, 'employee_ids' => [$a->employee_id, $b->employee_id]])->assertOk()->getContent();
        $this->assertStringContainsString('p.wp_type', $form);
        $decoded = html_entity_decode($form);
        $this->assertTrue(str_contains($decoded, '"wp_type":"MOU"') || str_contains($decoded, '&quot;wp_type&quot;:&quot;MOU&quot;'), 'wp_type in the people data');

        // the claim page
        $this->record($a)->assertOk();
        $this->record($b)->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $page = $this->get(route('expense-claims.show', ExpenseClaim::firstOrFail()))->assertOk()->getContent();
        $this->assertStringContainsString('<i class="bi bi-card-list me-1"></i>MOU</span>', $page);
        $this->assertStringContainsString('อื่นๆ (มาตรา 59)', $page);
    }

    public function test_permissions(): void
    {
        Permission::findOrCreate('create-employee-expenses');
        Permission::findOrCreate('manage-expense-claims');
        Permission::findOrCreate('approve-expense-claims');
        Permission::findOrCreate('view-finance');
        $item = $this->workflowItem();
        $staff = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $this->actingAs($staff);
        $this->record($item)->assertForbidden();
        $staff->givePermissionTo('create-employee-expenses');
        $this->record($item)->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertForbidden();

        $staff->givePermissionTo('manage-expense-claims');
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::first();
        $this->post(route('expense-claims.approve', $claim))->assertForbidden();
        $staff->givePermissionTo('approve-expense-claims');
        $this->post(route('expense-claims.approve', $claim))->assertRedirect();
        $this->assertSame('pending', $claim->fresh()->status, 'not their own claim');
        $checker = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $checker->givePermissionTo(['approve-expense-claims', 'view-finance']);
        $this->actingAs($checker)->post(route('expense-claims.approve', $claim))->assertRedirect();
        $this->assertSame('approved', $claim->fresh()->status);
        // an approver who is not a finance officer can't record payments
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString()])->assertForbidden();
    }

    public function test_admin_gets_claim_permissions_only_when_ticked(): void
    {
        Permission::findOrCreate('approve-expense-claims');
        Permission::findOrCreate('manage-expense-claims');
        Role::findOrCreate('admin');
        $admin = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $admin->assignRole('admin');
        $this->assertFalse($admin->can('approve-expense-claims'));
        $this->assertFalse($admin->can('manage-expense-claims'));
        $this->assertTrue($admin->can('some-other-ability'), 'admin still bypasses everything else');
        $admin->givePermissionTo('approve-expense-claims');
        $this->assertTrue($admin->fresh()->can('approve-expense-claims'));
        $this->assertFalse($admin->fresh()->can('manage-expense-claims'));
    }

    public function test_super_admin_approves_by_default_and_another_super_admin_can_take_it_away_and_give_it_back(): void
    {
        Permission::findOrCreate('approve-expense-claims');
        $editor = auth()->user(); // a super-admin (setUp)
        $other = User::factory()->create(['name' => 'SA Two', 'email' => 'sa2@example.test'])->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $other->assignRole('super-admin');
        $this->assertTrue($other->can('approve-expense-claims'), 'on by default');
        $this->assertTrue($other->can('manage-expense-claims'));

        // the edit page shows the box, ticked
        $page = $this->get(route('admin.users.edit', $other))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="sa_approve_expense_claims"[^>]*checked/s', $page);

        $save = fn (string $tick) => $this->put(route('admin.users.update', $other), [
            'name' => 'SA Two', 'email' => 'sa2@example.test', 'role_name' => 'super-admin', 'sa_approve_expense_claims' => $tick,
        ]);
        // taken away: no approving (in the system or as the signer of a paper approval) — everything else as before
        $save('0')->assertRedirect();
        $this->assertFalse($other->fresh()->can('approve-expense-claims'));
        $this->assertTrue($other->fresh()->can('manage-expense-claims'), 'only the approval is taken away');
        $this->assertTrue($other->fresh()->can('some-other-ability'));
        $this->record($this->workflowItem())->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $this->actingAs($other->fresh())->post(route('expense-claims.approve', $claim))->assertForbidden();
        $this->actingAs($editor);
        $this->assertStringNotContainsString('>SA Two<', $this->get(route('expense-claims.show', $claim))->getContent());

        // given back
        $save('1')->assertRedirect();
        $this->assertTrue($other->fresh()->can('approve-expense-claims'));
        $this->actingAs($other->fresh())->post(route('expense-claims.approve', $claim))->assertRedirect();
        $this->assertSame('approved', $claim->fresh()->status);
    }

    public function test_paper_approval_needs_an_authorised_signer_but_the_signed_document_is_optional(): void
    {
        $this->record($this->workflowItem())->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $show = $this->get(route('expense-claims.show', $claim))->assertOk()->getContent();
        $this->assertStringContainsString(route('expense-claims.approve-paper', $claim), $show);
        $this->assertStringNotContainsString('action="' . route('expense-claims.approve', $claim) . '"', $show, 'no Approve button for the maker');

        // no signed_at → refused (document stays optional, made so 2026-12-04)
        $this->post(route('expense-claims.approve-paper', $claim), ['signer_name' => 'คุณสมชาย (กรรมการ)'])->assertSessionHasErrors('signed_at');
        // a signer who is not an authorised approver → refused
        $nobody = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $this->post(route('expense-claims.approve-paper', $claim), ['signer_user_id' => $nobody->id, 'signed_at' => now()->toDateString(), 'document' => UploadedFile::fake()->image('signed.jpg')]);
        $this->assertSame('pending', $claim->fresh()->status);
        // signed in the future → refused
        $this->post(route('expense-claims.approve-paper', $claim), ['signer_name' => 'คุณสมชาย', 'signed_at' => now()->addDay()->toDateString(), 'document' => UploadedFile::fake()->image('signed.jpg')])->assertSessionHasErrors('signed_at');

        $this->post(route('expense-claims.approve-paper', $claim), ['signer_name' => 'คุณสมชาย (กรรมการ)', 'signed_at' => now()->subDay()->toDateString(), 'document' => UploadedFile::fake()->image('signed.jpg')])->assertRedirect();
        $claim->refresh();
        $this->assertSame('approved', $claim->status);
        $this->assertSame('paper', $claim->approval_method);
        $this->assertSame('คุณสมชาย (กรรมการ)', $claim->approval_signer_name);
        $this->assertSame(now()->subDay()->toDateString(), $claim->approval_signed_at->toDateString());
        $this->assertSame(auth()->id(), $claim->approval_recorded_by);
        Storage::disk('local')->assertExists($claim->approval_doc_path);
        $this->get(route('expense-claims.approval-doc', $claim))->assertOk();
        $this->get(route('expense-claims.show', $claim))->assertOk()->assertSee('คุณสมชาย (กรรมการ)')->assertSee(route('expense-claims.approval-doc', $claim), false);
        $this->assertSame(1, \App\Services\Expenses\ExpenseClaimReport::for('day', now()->toDateString())->flows()['approved_paper']['n']);

        // the PDF has the approval document after the cover
        $this->claimDoc($claim);

        // the payment channel changes after approval → approval again
        $doc = $claim->approval_doc_path;
        $ch = $claim->expenses()->first()->payment_channel_id;
        $this->post(route('expense-claims.channel', $claim), ['channel' => $ch, 'channel_kind' => 'bank', 'bank_name' => 'กสิกรไทย', 'account_number' => '999'])->assertRedirect();
        $claim->refresh();
        $this->assertSame('pending', $claim->status);
        $this->assertNull($claim->approval_method);
        $this->assertNull($claim->approved_at);
        Storage::disk('local')->assertMissing($doc);
    }

    public function test_paper_approval_succeeds_without_a_signed_document(): void
    {
        // 2026-12-04: the signed document attachment is optional now — the owner
        // decided the step shouldn't be mandatory; the field stays, but approving
        // with nothing attached must still work, and the claim must not then try
        // to show a broken "Signed approval document" link.
        $this->record($this->workflowItem())->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();

        $this->post(route('expense-claims.approve-paper', $claim), [
            'signer_name' => 'คุณสมชาย (กรรมการ)', 'signed_at' => now()->subDay()->toDateString(),
        ])->assertRedirect();

        $claim->refresh();
        $this->assertSame('approved', $claim->status);
        $this->assertSame('paper', $claim->approval_method);
        $this->assertNull($claim->approval_doc_path);

        $this->get(route('expense-claims.approval-doc', $claim))->assertNotFound();
        $this->get(route('expense-claims.show', $claim))->assertOk()
            ->assertSee('คุณสมชาย (กรรมการ)')
            ->assertSee(__('no signature saved'));

        // the claim PDF still builds fine with no approval document to append
        $this->claimDoc($claim);
    }

    public function test_signatures_come_from_the_linked_staff_record(): void
    {
        Storage::fake('public');
        $d = \App\Models\Delegate::create(['delegateNameTh' => 'นางสาว ผู้ขอ ทดสอบ', 'signature_path' => 'signatures/sig.png']);
        UploadedFile::fake()->image('sig.png', 300, 100)->storeAs('signatures', 'sig.png', 'public');
        $me = auth()->user();
        $me->forceFill(['delegate_id' => $d->id])->save();

        $s = \App\Support\Signatory::forUser($me->fresh());
        $this->assertSame('นางสาว ผู้ขอ ทดสอบ', $s->name);
        $this->assertNotNull($s->signaturePath);
        $plain = User::factory()->create(['name' => 'บัญชี ไม่ผูก'])->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $this->assertSame('บัญชี ไม่ผูก', \App\Support\Signatory::forUser($plain)->name);
        $this->assertNull(\App\Support\Signatory::forUser($plain)->signaturePath);

        $this->record($this->workflowItem())->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $this->get(route('expense-claims.show', $claim))->assertOk()->assertSee('นางสาว ผู้ขอ ทดสอบ')->assertSee('storage/signatures/sig.png', false);
        $this->claimDoc($claim);
        $this->approveByAnother($claim);
        $this->attachSlips($claim);
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString()])->assertRedirect();
        $this->assertSame('paid', $claim->fresh()->status);
        $this->claimDoc($claim);
    }

    public function test_attach_box_uploads_one_file_at_a_time_and_removes_with_json(): void
    {
        $this->record($this->workflowItem())->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $this->approveByAnother($claim);
        $ch = $claim->expenses()->first()->payment_channel_id;

        $page = $this->get(route('expense-claims.show', $claim))->assertOk()->getContent();
        $this->assertStringContainsString('data-attach-box', $page);
        $this->assertStringContainsString('data-upload-url="' . route('expense-claims.proofs.store', $claim) . '"', $page);

        // a big slip (40 MB — over the old 15 MB) is accepted, answered as JSON for the box
        $res = $this->post(route('expense-claims.proofs.store', $claim), ['channel' => $ch, 'kind' => 'slip', 'files' => [UploadedFile::fake()->create('slip.pdf', 40 * 1024, 'application/pdf')]], ['Accept' => 'application/json'])
            ->assertOk()->json();
        $this->assertCount(1, $res['files']);
        $this->assertSame('slip.pdf', $res['files'][0]['name']);
        $this->assertFalse($res['files'][0]['is_image']);
        $this->assertSame(route('expense-claims.proofs.file', $res['files'][0]['id']), $res['files'][0]['url']);
        // a 300 MB scan is fine too (no program limit below the server's) — only absurd sizes are refused
        $this->post(route('expense-claims.proofs.store', $claim), ['channel' => $ch, 'kind' => 'receipt', 'files' => [UploadedFile::fake()->create('big-scan.pdf', 300 * 1024, 'application/pdf')]], ['Accept' => 'application/json'])
            ->assertOk();
        $this->post(route('expense-claims.proofs.store', $claim), ['channel' => $ch, 'kind' => 'slip', 'files' => [UploadedFile::fake()->create('huge.pdf', 1100 * 1024, 'application/pdf')]], ['Accept' => 'application/json'])
            ->assertStatus(422);
        // a channel not on the claim → JSON error
        $this->post(route('expense-claims.proofs.store', $claim), ['channel' => 999999, 'kind' => 'slip', 'files' => [UploadedFile::fake()->image('x.jpg')]], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonStructure(['message']);

        $this->deleteJson($res['files'][0]['delete_url'])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(1, $claim->proofs()->count(), 'the receipt stays');
        $this->assertTrue(\App\Models\ActivityLog::where('description', 'like', '%ลบหลักฐานการชำระ%')->exists(), 'removals are logged');
    }

    public function test_claim_document_splits_into_parts_when_memory_runs_short_and_reports_failures(): void
    {
        $a = $this->workflowItem();
        $b = $this->workflowItem();
        $this->record($a)->assertOk();
        $this->record($b)->assertOk();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => EmployeeExpense::pluck('id')->all()])->assertOk();
        $claim = ExpenseClaim::firstOrFail();

        // memory "short" after every step → finished parts, given together in a ZIP — not a failure
        $service = new class extends \App\Services\Expenses\ExpenseClaimPdfService {
            protected function memoryLimitBytes(): int { return 1; }
        };
        $expenses = \App\Services\Expenses\ExpenseClaimPdfService::claimExpenses($claim);
        $dir = Storage::disk('local')->path('downloads/t_split');
        $ticks = [];
        [$path, $ext] = $service->toFile($claim->load('proofs'), $expenses, \App\Services\Expenses\ExpenseClaimPdfService::groupByChannel($expenses), 'single', $dir, function ($d, $t) use (&$ticks) { $ticks[] = "$d/$t"; });
        $this->assertSame('zip', $ext);
        $z = new \ZipArchive();
        $this->assertTrue($z->open($path) === true);
        $this->assertGreaterThan(1, $z->numFiles);
        $this->assertStringContainsString('part 1 of', $z->getNameIndex(0));
        $z->close();
        $this->assertSame(end($ticks), count($ticks) . '/' . count($ticks), 'progress reaches the end');
        $this->assertNotEmpty($service->notes);

        // the claim is gone by the time the job runs → the task says "failed", not "processing" forever
        $task = \App\Models\DownloadTask::create(['user_id' => auth()->id(), 'type' => 'expense_claim_pdf', 'status' => 'pending']);
        (new \App\Jobs\ProcessExpenseClaimPdf($task->id, 999999, 'single'))->handle();
        $this->assertSame('failed', $task->fresh()->status);
        $this->assertNotEmpty($task->fresh()->error_message);
    }

    public function test_attachment_cards_show_the_pages_of_the_attached_file(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        $pdf = asset('storage/employees/1/passport.pdf');
        $html = \Illuminate\Support\Facades\Blade::render('<x-file-input-group id="d1" name="employee_doc_1" label="Passport" value="employees/1/passport.pdf" variant="card" />');
        $this->assertStringContainsString('data-att-pages="/storage/employees/1/passport.pdf" data-att-kind="pdf"', $html);
        // Ctrl+V / drop on a card that has a file ADDS pages: the card knows its file
        $this->assertStringContainsString('data-att-existing="' . $pdf . '"', $html);
        $img = \Illuminate\Support\Facades\Blade::render('<x-file-input-group id="d2" name="employeePhoto" label="Photo" value="employees/1/photo.jpg" variant="card" />');
        $this->assertStringContainsString('data-att-kind="image"', $img);
        $none = \Illuminate\Support\Facades\Blade::render('<x-file-input-group id="d3" name="employee_doc_3" label="Visa" variant="card" />');
        $this->assertStringNotContainsString('data-att-pages', $none);
        $this->assertStringNotContainsString('data-att-existing', $none);

        // the employee / employer previews show the pages of each attached file too
        Storage::fake('public');
        Storage::disk('public')->put('employee_files/x/passport.pdf', '%PDF-1.4');
        Storage::disk('public')->put('employee_files/x/medical.pdf', '%PDF-1.4');
        Storage::disk('public')->put('employee_files/x/photo.jpg', 'jpg');
        $emp = \App\Models\Employee::factory()->create(['employer_id' => $this->employer->id, 'employee_doc_1' => 'employee_files/x/passport.pdf']);
        $emp->forceFill(['medical_certificate_path' => 'employee_files/x/medical.pdf', 'employeePhoto' => 'employee_files/x/photo.jpg'])->saveQuietly();
        $pv = $this->get(route('global.preview', ['type' => 'employee', 'id' => $emp->id]))->assertOk()->getContent();
        $this->assertStringContainsString('data-att-pages="/storage/employee_files/x/passport.pdf"', $pv);
        // the medical certificate shows its pages too, like on the edit page
        $this->assertStringContainsString('data-att-pages="/storage/employee_files/x/medical.pdf"', $pv);
        // the photo opens in the viewer (pop-up), not a new tab
        $this->assertMatchesRegularExpression('/<a [^>]*data-photo-view/', $pv);
    }

    public function test_one_paid_and_one_unclaimed_expense_show_both_statuses(): void
    {
        $item = $this->workflowItem();
        $this->record($item)->assertOk();                         // 990 → will be claimed and paid
        $first = EmployeeExpense::firstOrFail();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$first->id]])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $this->approveByAnother($claim);
        $this->attachSlips($claim);
        $this->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString()])->assertRedirect();
        $this->assertSame('paid', $claim->fresh()->status);
        $this->record($item, ['lines' => [['description' => 'ค่าตรวจโรค', 'amount' => 500]]])->assertOk(); // 500, not claimed

        $key = "production_item:{$item->id}:{$item->employee_id}";
        $c = $this->postJson(route('employee-expenses.counts'), ['cards' => [['employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id]]])->json()[$key];
        $this->assertSame([2, 1, 0, 1], [$c['count'], $c['open'], $c['wait'], $c['paid']]);
        $this->assertSame([500.0, 990.0], [(float) $c['open_total'], (float) $c['paid_total']]);
        $this->assertSame('paid', $first->fresh()->stage());

        // the pop-up says so, links the claim (Finance) and shows its proof of payment
        $panel = $this->get(route('employee-expenses.panel', ['employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id]))->assertOk()->getContent();
        $this->assertStringContainsString(__('Partly paid: :paid of :all expenses paid — :rest still to be paid.', ['paid' => 1, 'all' => 2, 'rest' => 1]), $panel);
        $this->assertStringContainsString(route('expense-claims.show', $claim), $panel);
        $proof = $claim->proofs()->firstOrFail();
        $this->assertStringContainsString('data-att-view="' . route('expense-claims.proofs.file', $proof) . '"', $panel);

        // Finance menu locked by its password → no proof files here, only the way to the claim
        \Illuminate\Support\Facades\DB::table('super_admin_settings')->updateOrInsert(['key' => 'finance'], ['access_password' => \Illuminate\Support\Facades\Hash::make('1234'), 'is_visible' => 1]);
        \Illuminate\Support\Facades\Cache::forget(\App\Services\SuperAdminService::CACHE_KEY);
        $locked = $this->get(route('employee-expenses.panel', ['employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id]))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('expense-claims.proofs.file', $proof), $locked);
        $this->assertStringContainsString(__('View them on the claim (Finance password)'), $locked);

        // the job menus have the status filters
        $page = $this->get(route('workflow.index', ['tab' => $this->wt->slug]))->getContent();
        foreach (['open', 'wait', 'partly', 'paid'] as $f) {
            $this->assertStringContainsString('data-xp-filter="' . $f . '"', $page);
        }
    }

    public function test_super_admin_links_a_user_to_a_staff_record(): void
    {
        Role::findOrCreate('staff');
        Role::findOrCreate('admin');
        $d = \App\Models\Delegate::create(['delegateNameTh' => 'นาย ผู้อนุมัติ']);
        $u1 = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $u1->assignRole('staff');
        $u2 = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $u2->assignRole('staff');
        $form = fn ($u, $extra = []) => array_merge(['name' => $u->name, 'email' => $u->email, 'role_name' => 'staff'], $extra);

        $this->put(route('admin.users.update', $u1), $form($u1, ['delegate_id' => $d->id]))->assertSessionHasNoErrors();
        $this->assertSame($d->id, (int) $u1->fresh()->delegate_id);
        // one staff record signs for one account only
        $this->put(route('admin.users.update', $u2), $form($u2, ['delegate_id' => $d->id]))->assertSessionHasErrors('delegate_id');
        $this->assertNull($u2->fresh()->delegate_id);
        // an Admin can't change the link
        $admin = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-no-permissions'));
        $admin->assignRole('admin');
        $this->actingAs($admin)->put(route('admin.users.update', $u1), $form($u1, ['delegate_id' => null]));
        $this->assertSame($d->id, (int) $u1->fresh()->delegate_id);
        $this->assertSame('นาย ผู้อนุมัติ', \App\Support\Signatory::forUser($u1->fresh())->name);
    }
}
