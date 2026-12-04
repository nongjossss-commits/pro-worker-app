<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeExpense;
use App\Models\Employer;
use App\Models\ExpenseClaim;
use App\Models\PaymentChannel;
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
 * 2026-12-04 — Expense Claims:
 *  - every expense not on a claim can be deleted: one, the ticked ones, one person
 *    out of a group, a whole group — nothing stays "waiting to be claimed";
 *    expenses already on a claim are never touched
 *  - shortcuts job card ⇄ Expense Claims page (ticked, ready to claim / back to the card)
 *  - "Back to expense claims" after recording a payment goes back to the list (bug)
 */
class ExpenseDeleteAndShortcutsTest extends TestCase
{
    use RefreshDatabase;

    private Employer $employer;
    private WorkType $wt;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Role::findOrCreate('super-admin');
        $u = User::factory()->create()->assignRole(Role::findOrCreate('test-no-permissions'));
        $u->assignRole('super-admin');
        $this->actingAs($u);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->employer = Employer::factory()->create();
        $this->wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-' . uniqid()]);
    }

    private function item(): ProductionItem
    {
        $order = ProductionOrder::firstOrCreate(['employer_id' => $this->employer->id, 'work_type_id' => $this->wt->id, 'status' => 'active'], ['type' => 'employer']);

        return ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => Employee::factory()->create(['employer_id' => $this->employer->id])->id, 'status' => 'pending']);
    }

    private function single(ProductionItem $item): EmployeeExpense
    {
        $this->post(route('employee-expenses.store'), [
            'employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id,
            'lines' => [['description' => 'ค่าเอกสาร', 'amount' => 150]], 'channel_mode' => 'none',
            'evidence' => [UploadedFile::fake()->image('p.jpg')],
        ], ['Accept' => 'application/json'])->assertOk();

        return EmployeeExpense::where('employee_id', $item->employee_id)->latest('id')->firstOrFail();
    }

    /** @return PaymentChannel the group of these cards' employees */
    private function group(array $items): PaymentChannel
    {
        $this->post(route('employee-expenses.bulk'), [
            'menu' => 'workflow', 'tab' => $this->wt->slug,
            'lines' => [['description' => 'ค่าเปลี่ยนนายจ้าง', 'amount' => 350]],
            'people' => array_map(fn ($i) => ['id' => $i->employee_id, 'in' => 1, 'cells' => [350]], $items),
            'channel_mode' => 'later',
        ], ['Accept' => 'application/json'])->assertOk();

        return PaymentChannel::where('is_shared', true)->latest('id')->firstOrFail();
    }

    public function test_one_person_out_of_a_group_leaves_nothing_waiting(): void
    {
        [$a, $b, $c] = [$this->item(), $this->item(), $this->item()];
        $g = $this->group([$a, $b, $c]);
        $bExp = EmployeeExpense::where('employee_id', $b->employee_id)->firstOrFail();
        $file = $bExp->files()->create(['path' => 'employee_expenses/x.jpg', 'original_name' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => 1]);

        $this->postJson(route('employee-expenses.destroy-many'), ['expense_ids' => [$bExp->id]])->assertOk()->assertJson(['deleted' => 1]);

        $this->assertSoftDeleted($bExp);
        $this->assertSame(0, $file->newQuery()->where('id', $file->id)->count());
        // the others stay in the group, untouched
        $this->assertSame(2, $g->expenses()->where('in_group', true)->count());
        $this->assertSame(['350.00', '350.00'], $g->expenses()->pluck('total')->map(fn ($t) => (string) $t)->all());
        // not on the waiting list any more
        $page = $this->get(route('expense-claims.index', ['view' => 'waiting']))->assertOk();
        $this->assertSame(2, $page->viewData('waiting')->count());
        $this->assertFalse($page->viewData('waiting')->contains('employee_id', $b->employee_id));
    }

    public function test_delete_a_whole_group_and_the_ticked_ones(): void
    {
        [$a, $b] = [$this->item(), $this->item()];
        $g = $this->group([$a, $b]);
        $this->postJson(route('employee-expenses.destroy-group', $g))->assertOk()->assertJson(['deleted' => 2]);
        $this->assertSame(0, EmployeeExpense::count());
        $this->assertSoftDeleted($g); // the group itself goes too

        // several single ones at once (from the waiting list's "Delete selected")
        $x = $this->single($this->item());
        $y = $this->single($this->item());
        $keep = $this->single($this->item());
        $this->postJson(route('employee-expenses.destroy-many'), ['expense_ids' => [$x->id, $y->id]])->assertOk()->assertJson(['deleted' => 2]);
        $this->assertSame([$keep->id], EmployeeExpense::pluck('id')->all());
        $this->assertSame('150.00', (string) $keep->fresh()->total);
        $this->assertSame(1, $keep->files()->count());
    }

    public function test_expenses_on_a_claim_are_never_deleted(): void
    {
        [$a, $b] = [$this->item(), $this->item()];
        $g = $this->group([$a, $b]);
        $onClaim = EmployeeExpense::where('employee_id', $a->employee_id)->firstOrFail();
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$onClaim->id]])->assertOk();
        $claim = ExpenseClaim::firstOrFail();

        $res = $this->postJson(route('employee-expenses.destroy-group', $g))->assertOk()->json();
        $this->assertSame(1, $res['deleted']);
        $this->assertSame([$onClaim->id], $res['locked']);
        $this->assertStringContainsString($claim->claim_no, $res['message']);
        $this->assertNotNull($onClaim->fresh());
        $this->assertSame($claim->id, $onClaim->fresh()->expense_claim_id);
        $this->assertSame('350.00', (string) $claim->fresh()->total);
        $this->assertNotSoftDeleted($g); // still used by the claimed one
    }

    public function test_who_may_delete(): void
    {
        $e = $this->single($this->item());
        foreach (['view-finance', 'manage-expense-claims', 'create-employee-expenses'] as $p) {
            Permission::findOrCreate($p);
        }
        $viewer = User::factory()->create()->assignRole(Role::findOrCreate('test-no-permissions'));
        $viewer->givePermissionTo('view-finance');
        $this->actingAs($viewer)->postJson(route('employee-expenses.destroy-many'), ['expense_ids' => [$e->id]])->assertForbidden();
        $this->assertNotNull($e->fresh());

        // accounting (Expense Claims page) may
        $acc = User::factory()->create()->assignRole(Role::findOrCreate('test-no-permissions'));
        $acc->givePermissionTo(['view-finance', 'manage-expense-claims']);
        $this->actingAs($acc)->postJson(route('employee-expenses.destroy-many'), ['expense_ids' => [$e->id]])->assertOk();
        $this->assertSoftDeleted($e);
    }

    public function test_shortcuts_between_the_job_card_and_expense_claims(): void
    {
        [$a, $b, $c] = [$this->item(), $this->item(), $this->item()];
        $g = $this->group([$a, $b]);
        $single = $this->single($c);

        // the card's popup: to the claims page (the group / this expense) and to the card itself
        $panel = $this->get(route('employee-expenses.panel', ['employee_id' => $a->employee_id, 'context_type' => 'production_item', 'context_id' => $a->id]))->assertOk()->getContent();
        $this->assertStringContainsString(e(route('expense-claims.index', ['view' => 'waiting', 'wgroup' => $g->id])), $panel);
        $this->assertStringContainsString(__('Remove from group'), $panel);
        $this->assertStringContainsString('highlight_employee_id=' . $a->employee_id, html_entity_decode($panel));
        $panelC = $this->get(route('employee-expenses.panel', ['employee_id' => $c->employee_id, 'context_type' => 'production_item', 'context_id' => $c->id]))->getContent();
        $this->assertStringContainsString(e(route('expense-claims.index', ['view' => 'waiting', 'wexp' => [$single->id]])), $panelC);

        // the claims page shows just that group, ticked
        $page = $this->get(route('expense-claims.index', ['view' => 'waiting', 'wgroup' => $g->id]))->assertOk();
        $this->assertEqualsCanonicalizing(EmployeeExpense::where('payment_channel_id', $g->id)->pluck('id')->all(), $page->viewData('waiting')->pluck('id')->all());
        $this->assertTrue($page->viewData('shortcut'));
        $html = $page->getContent();
        $this->assertStringContainsString(__('Show everything waiting'), $html);
        $this->assertStringContainsString(__('Delete the whole group'), $html);
        // ... and each row links back to its job card in Workflow
        $this->assertStringContainsString(e(route('workflow.index', ['tab' => $this->wt->slug, 'order' => $a->production_order_id, 'item' => $a->id, 'highlight_employer_id' => $this->employer->id, 'highlight_employee_id' => $a->employee_id])), $html);

        // ticked employees from a menu (selection bar): only theirs; someone with nothing waiting is named
        $none = Employee::factory()->create(['employer_id' => $this->employer->id]);
        $page = $this->get(route('expense-claims.index', ['view' => 'waiting', 'wemp' => [$c->employee_id, $none->id]]))->assertOk();
        $this->assertSame([$single->id], $page->viewData('waiting')->pluck('id')->all());
        $this->assertTrue($page->viewData('shortcutInfo')['without']->contains('id', $none->id));
        // the selection bar of the menus offers it
        $this->assertStringContainsString('js-expense-goto-claims', view('employee_expenses._selection_items', ['menu' => 'workflow', 'tab' => $this->wt->slug])->render());

        // without a shortcut: everything waiting
        $this->assertSame(3, $this->get(route('expense-claims.index', ['view' => 'waiting']))->viewData('waiting')->count());
    }

    public function test_registration_card_links_back_to_its_tab(): void
    {
        $emp = Employee::factory()->create(['employer_id' => $this->employer->id]);
        $e = new EmployeeExpense(['employee_id' => $emp->id, 'employer_id' => $this->employer->id, 'context_type' => 'registration', 'context_id' => 7]);
        $this->assertSame(route('production.registration.operations', ['resolutionTab' => 7, 'highlight_employer_id' => $this->employer->id, 'highlight_employee_id' => $emp->id]), $e->cardUrl());
        $e->context_type = 'production_item';
        $e->context_id = 999999;
        $this->assertNull($e->cardUrl()); // card gone: no link, no error
    }

    public function test_back_to_the_list_after_recording_a_payment(): void
    {
        $e = $this->single($this->item());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e->id]])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $me = auth()->user();
        $boss = User::factory()->create()->assignRole(Role::findOrCreate('test-no-permissions'));
        $boss->assignRole('super-admin');
        $this->actingAs($boss)->post(route('expense-claims.approve', $claim));
        $this->actingAs($me);
        $this->post(route('expense-claims.proofs.store', $claim), ['channel' => 0, 'kind' => 'slip', 'files' => [UploadedFile::fake()->image('slip.jpg')]]);

        $list = route('expense-claims.index', ['status' => 'approved', 'view' => 'claims']); // (fullUrl() sorts the query)
        $this->get($list)->assertOk();
        $show = route('expense-claims.show', $claim);
        $this->get($show)->assertOk();
        // record the payment: back to the claim page...
        $this->from($show)->post(route('expense-claims.pay', $claim), ['paid_at' => now()->toDateString()])->assertRedirect($show);
        $this->assertSame('paid', $claim->fresh()->status);
        // ... whose "Back" goes to the list as it was left — not to the claim itself (the bug)
        $page = $this->from($show)->get($show)->assertOk()->getContent();
        $this->assertStringContainsString('href="' . e($list) . '" class="btn btn-secondary', $page);
        $this->assertStringNotContainsString('href="' . e($show) . '" class="btn btn-secondary', $page);

        // never been to the list in this session: the plain list
        $this->flushSession();
        $this->actingAs($me);
        $plain = $this->get($show)->getContent();
        $this->assertStringContainsString('href="' . e(route('expense-claims.index')) . '" class="btn btn-secondary', $plain);
    }
}
