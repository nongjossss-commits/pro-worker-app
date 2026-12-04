<?php

namespace Tests\Feature;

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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-02 additions to Expense Claims (ใบเบิก):
 *  - a claim can have a title (shown in the list, searchable, optional at the
 *    API level so other callers aren't forced to supply one)
 *  - the "claims" tab's filters (status + search + date range) also drive
 *    the PDF / Excel export of that filtered list
 *  - the "waiting to be claimed" list exposes the same edit/delete already on
 *    the job card, via <x-expense-button>
 */
class ExpenseClaimFeaturesTest extends TestCase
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
        $this->employer = Employer::factory()->create(['employerNameTh' => 'บริษัท ทดสอบ จำกัด']);
        $this->wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-' . uniqid()]);
    }

    private function workflowItem(): ProductionItem
    {
        $order = ProductionOrder::firstOrCreate(['employer_id' => $this->employer->id, 'work_type_id' => $this->wt->id, 'status' => 'active'], ['type' => 'employer']);

        return ProductionItem::create([
            'production_order_id' => $order->id,
            'employee_id' => Employee::factory()->create(['employer_id' => $this->employer->id])->id,
            'status' => 'pending',
        ]);
    }

    private function record(ProductionItem $item): EmployeeExpense
    {
        $this->post(route('employee-expenses.store'), [
            'employee_id' => $item->employee_id, 'context_type' => 'production_item', 'context_id' => $item->id,
            'lines' => [['description' => 'ค่าเดินทาง', 'amount' => 400]],
            'channel_mode' => 'new', 'channel_kind' => 'qr', 'payee_name' => 'นาย ก',
            'channel_files' => [UploadedFile::fake()->image('qr.png', 300, 300)],
        ], ['Accept' => 'application/json'])->assertOk();

        return EmployeeExpense::where('employee_id', $item->employee_id)->latest('id')->firstOrFail();
    }

    public function test_store_saves_a_title_and_leaves_it_null_without_one(): void
    {
        $withTitle = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$withTitle->id], 'title' => '  ค่าเดินทางประจำเดือนธันวาคม  '])->assertOk();
        $this->assertSame('ค่าเดินทางประจำเดือนธันวาคม', ExpenseClaim::firstOrFail()->title);

        $withoutTitle = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$withoutTitle->id]])->assertOk();
        $this->assertNull(ExpenseClaim::orderByDesc('id')->first()->title);
    }

    public function test_index_search_matches_title_as_well_as_claim_no(): void
    {
        $e = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e->id], 'title' => 'ค่าน้ำมันรถตรวจงาน'])->assertOk();
        $claim = ExpenseClaim::firstOrFail();

        $byTitle = $this->get(route('expense-claims.index', ['view' => 'claims', 'q' => 'น้ำมัน']));
        $byTitle->assertOk()->assertSee($claim->claim_no);

        $byNo = $this->get(route('expense-claims.index', ['view' => 'claims', 'q' => $claim->claim_no]));
        $byNo->assertOk()->assertSee('ค่าน้ำมันรถตรวจงาน');

        $noMatch = $this->get(route('expense-claims.index', ['view' => 'claims', 'q' => 'ไม่มีจริง']));
        $noMatch->assertOk()->assertDontSee($claim->claim_no);
    }

    public function test_index_date_range_filters_claims(): void
    {
        $e = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e->id], 'title' => 'ทดสอบช่วงวันที่'])->assertOk();
        $claim = ExpenseClaim::firstOrFail();

        $inRange = $this->get(route('expense-claims.index', ['view' => 'claims', 'from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()]));
        $inRange->assertOk()->assertSee($claim->claim_no);

        $outOfRange = $this->get(route('expense-claims.index', ['view' => 'claims', 'from' => now()->subDays(10)->toDateString(), 'to' => now()->subDays(5)->toDateString()]));
        $outOfRange->assertOk()->assertDontSee($claim->claim_no);
    }

    public function test_export_pdf_and_excel_return_the_filtered_list(): void
    {
        $e1 = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e1->id], 'title' => 'ใบเบิกที่หนึ่ง'])->assertOk();
        $e2 = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e2->id], 'title' => 'ใบเบิกที่สอง'])->assertOk();
        $this->assertSame(2, ExpenseClaim::count());

        $pdf = $this->get(route('expense-claims.export.pdf', ['from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()]));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $excel = $this->get(route('expense-claims.export.excel', ['from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()]));
        $excel->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $excel->headers->get('Content-Type'));

        // status filter narrows the export the same way it narrows the list
        $pendingOnly = $this->get(route('expense-claims.export.pdf', ['status' => 'pending', 'from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()]));
        $pendingOnly->assertOk();
    }

    public function test_waiting_list_offers_the_jobcard_expense_button_per_row(): void
    {
        $item = $this->workflowItem();
        $this->record($item);

        $res = $this->get(route('expense-claims.index', ['view' => 'waiting']));
        $res->assertOk();
        $res->assertSee('data-employee-id="' . $item->employee_id . '"', false);
        $res->assertSee('data-context-type="production_item"', false);
        $res->assertSee('data-context-id="' . $item->id . '"', false);
    }

    /**
     * 2026-12-02 — the "waiting" table's checkboxes feed the same program-wide
     * employee selection every other menu uses (so Advanced Edit / Export /
     * Automated PDF show up here too), and the claim title is now asked for in
     * a popup when creating the claim rather than a field sitting in the toolbar.
     */
    public function test_waiting_list_renders_the_shared_bulk_toolbar_and_title_popup(): void
    {
        $item = $this->workflowItem();
        $this->record($item);

        $res = $this->get(route('expense-claims.index', ['view' => 'waiting']));
        $res->assertOk();
        $res->assertSee('id="expense-claims-bulk-bar"', false);
        $res->assertSee('id="ec-bulk-advanced-edit-btn"', false);
        $res->assertSee('id="ec-bulk-advanced-export-btn"', false);
        $res->assertSee('id="ec-bulk-generate-pdf-btn"', false);
        $res->assertSee('id="createClaimModal"', false);
        $res->assertSee('id="advancedExportModal"', false);
        // no inline title input sitting in the toolbar any more — only inside the popup
        $res->assertSee('openCreateModal()', false);
    }

    /** Same render check for a user who can manage claims but not edit-employees — the
     *  page must still include the Advanced Export modal itself (not relying on the
     *  layout's own copy, which only renders for edit-employees users). */
    public function test_waiting_list_renders_for_a_claims_manager_without_edit_employees(): void
    {
        $item = $this->workflowItem();
        $this->record($item); // recorded as the super-admin from setUp()

        $manager = User::factory()->create()->assignRole(\Spatie\Permission\Models\Role::findOrCreate('test-claims-manager'));
        $manager->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('manage-expense-claims'));
        $this->actingAs($manager);

        $res = $this->get(route('expense-claims.index', ['view' => 'waiting']));
        $res->assertOk();
        $res->assertSee('id="advancedExportModal"', false);
    }

    /**
     * 2026-12-04 additions:
     *  - one person can be taken off a combined (multi-person) claim; the
     *    claim's total is recalculated and that expense can be claimed again
     *  - taking off the last person is the same as cancelling the whole claim
     *  - taking a person off an already-approved claim sends it back to pending
     *    (the amount changed) · refused once the claim is paid
     *  - the claim title can be edited any time from the claim's own page
     *  - the Excel export's status-breakdown sheet dates each status by its
     *    own date (made by created_at, approved by approved_at, paid by paid_at)
     */
    public function test_removing_one_person_from_a_combined_claim_recalculates_the_total(): void
    {
        $e1 = $this->record($this->workflowItem());
        $e2 = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e1->id, $e2->id], 'title' => 'ใบเบิกรวม'])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $fullTotal = (float) $claim->total;

        $this->post(route('expense-claims.expenses.remove', [$claim, $e1]))->assertRedirect();

        $claim->refresh();
        $e1->refresh();
        $this->assertNull($e1->expense_claim_id);
        $this->assertSame('pending', $claim->status);
        $this->assertEquals(round((float) $e2->total, 2), (float) $claim->total);
        $this->assertLessThan($fullTotal, (float) $claim->total);
    }

    public function test_removing_the_last_person_cancels_the_claim(): void
    {
        $e1 = $this->record($this->workflowItem());
        $e2 = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e1->id, $e2->id], 'title' => 'ใบเบิกรวม'])->assertOk();
        $claim = ExpenseClaim::firstOrFail();

        $this->post(route('expense-claims.expenses.remove', [$claim, $e1]))->assertRedirect();
        $this->post(route('expense-claims.expenses.remove', [$claim, $e2]))->assertRedirect();

        $claim->refresh();
        $this->assertSame('cancelled', $claim->status);
        $this->assertNull($e2->refresh()->expense_claim_id);
    }

    public function test_removing_a_person_is_refused_once_the_claim_is_paid(): void
    {
        $e1 = $this->record($this->workflowItem());
        $e2 = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e1->id, $e2->id], 'title' => 'ใบเบิกรวม'])->assertOk();
        $claim = ExpenseClaim::firstOrFail();

        // paid() itself requires a slip per payment channel first — not what this
        // guard test is about, so the "paid" state is simulated directly (2026-12-04).
        ExpenseClaim::where('id', $claim->id)->update(['status' => 'paid', 'paid_at' => now()]);
        $claim->refresh();
        $this->assertSame('paid', $claim->status);

        $res = $this->post(route('expense-claims.expenses.remove', [$claim, $e1]));
        $res->assertRedirect();
        $claim->refresh();
        $this->assertSame('paid', $claim->status);
        $this->assertSame($claim->id, $e1->refresh()->expense_claim_id);
    }

    public function test_removing_a_person_from_an_approved_claim_resets_approval(): void
    {
        $e1 = $this->record($this->workflowItem());
        $e2 = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e1->id, $e2->id], 'title' => 'ใบเบิกรวม'])->assertOk();
        $claim = ExpenseClaim::firstOrFail();

        $approver = User::factory()->create()->assignRole(Role::findOrCreate('test-approver'));
        $approver->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('approve-expense-claims'));
        $this->actingAs($approver)->post(route('expense-claims.approve', $claim))->assertRedirect();
        $claim->refresh();
        $this->assertSame('approved', $claim->status);

        $this->actingAs($this->superAdminUser())->post(route('expense-claims.expenses.remove', [$claim, $e1]))->assertRedirect();

        $claim->refresh();
        $this->assertSame('pending', $claim->status);
        $this->assertNull($claim->approved_at);
    }

    private function superAdminUser(): User
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->firstOrFail();
    }

    public function test_claim_title_can_be_edited_from_the_claim_page(): void
    {
        $e = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e->id]])->assertOk();
        $claim = ExpenseClaim::firstOrFail();
        $this->assertNull($claim->title);

        $this->get(route('expense-claims.show', $claim))->assertOk()->assertSee(__('Add a title'));

        $this->post(route('expense-claims.title.update', $claim), ['title' => '  ค่าน้ำมันเดือนธันวาคม  '])->assertRedirect();
        $this->assertSame('ค่าน้ำมันเดือนธันวาคม', $claim->refresh()->title);

        $this->get(route('expense-claims.show', $claim))->assertOk()->assertSee('ค่าน้ำมันเดือนธันวาคม');

        $this->post(route('expense-claims.title.update', $claim), ['title' => ''])->assertRedirect();
        $this->assertNull($claim->refresh()->title);
    }

    public function test_excel_export_status_breakdown_dates_each_status_by_its_own_date(): void
    {
        $e = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e->id], 'title' => 'ข้ามเดือน'])->assertOk();
        $claim = ExpenseClaim::firstOrFail();

        // made in October, approved in October, paid in November — each status sheet
        // must bucket this one claim under its OWN date, not all under created_at.
        // paid()'s own slip requirement isn't the concern here, so "paid" is simulated
        // directly, same as the removal guard test above (2026-12-04).
        ExpenseClaim::where('id', $claim->id)->update([
            'status' => 'paid', 'created_at' => '2026-10-10 10:00:00', 'approved_at' => '2026-10-12 09:00:00', 'paid_at' => '2026-11-05 00:00:00',
        ]);

        $res = $this->get(route('expense-claims.export.excel', ['from' => '2026-10-01', 'to' => '2026-11-30', 'period' => 'month']));
        $res->assertOk();

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $res->streamedContent());
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmp);
        @unlink($tmp);

        $this->assertSame(['รายการใบเบิก', 'สรุปรวม', 'สรุปแยกตามสถานะ'], $spreadsheet->getSheetNames());

        $byStatusText = [];
        foreach ($spreadsheet->getSheetByName('สรุปแยกตามสถานะ')->toArray() as $r) {
            $byStatusText[] = implode('|', array_map(fn ($v) => (string) $v, $r));
        }
        $flat = implode("\n", $byStatusText);
        $this->assertStringContainsString('October 2026', $flat); // made + approved: October
        $this->assertStringContainsString('November 2026', $flat); // paid: November
    }

    /** Load a streamed xlsx response into a PhpSpreadsheet instance for assertions (2026-12-04). */
    private function loadXlsx($response): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $response->streamedContent());
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmp);
        @unlink($tmp);

        return $spreadsheet;
    }

    /**
     * 2026-12-04 additions: the Export popup's own status tick-boxes (decoupled from the
     * single-select status dropdown that only drives the on-screen "claims" tab), plus
     * styling (status-coloured cells, zebra banding, borders, autofilter, frozen header).
     */
    public function test_export_popup_renders_status_checkboxes_and_period_select(): void
    {
        $this->record($this->workflowItem());

        $res = $this->get(route('expense-claims.index', ['view' => 'claims']));
        $res->assertOk();
        $res->assertSee('id="exportClaimsModal"', false);
        $res->assertSee('name="statuses[]"', false);
        $res->assertSee('id="exp-period"', false);
    }

    public function test_excel_export_combines_whichever_statuses_are_ticked(): void
    {
        $eOne = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$eOne->id], 'title' => 'ใบที่หนึ่ง'])->assertOk();

        $eTwo = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$eTwo->id], 'title' => 'ใบที่สอง'])->assertOk();
        $claimTwo = ExpenseClaim::orderByDesc('id')->first();
        $approver = User::factory()->create()->assignRole(Role::findOrCreate('test-approver2'));
        $approver->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('approve-expense-claims'));
        $this->actingAs($approver)->post(route('expense-claims.approve', $claimTwo))->assertRedirect();
        $this->actingAs($this->superAdminUser());

        $eThree = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$eThree->id], 'title' => 'ใบที่สาม'])->assertOk();
        // paid() itself needs a slip per channel first — not the concern here, so "paid" is
        // simulated directly, same as the other guard tests above (2026-12-04).
        ExpenseClaim::where('id', ExpenseClaim::orderByDesc('id')->first()->id)->update(['status' => 'paid', 'paid_at' => now()]);

        $range = ['from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()];

        // tick pending + approved only — the paid one must not appear
        $tickedTwo = $this->get(route('expense-claims.export.excel', $range + ['statuses' => ['pending', 'approved']]));
        $tickedTwo->assertOk();
        $flat = implode("\n", array_map(fn ($r) => implode('|', $r), $this->loadXlsx($tickedTwo)->getSheetByName('รายการใบเบิก')->toArray()));
        $this->assertStringContainsString('ใบที่หนึ่ง', $flat);
        $this->assertStringContainsString('ใบที่สอง', $flat);
        $this->assertStringNotContainsString('ใบที่สาม', $flat);

        // nothing ticked — everything, same as before this feature existed
        $tickedNone = $this->get(route('expense-claims.export.excel', $range));
        $tickedNone->assertOk();
        $flatAll = implode("\n", array_map(fn ($r) => implode('|', $r), $this->loadXlsx($tickedNone)->getSheetByName('รายการใบเบิก')->toArray()));
        $this->assertStringContainsString('ใบที่หนึ่ง', $flatAll);
        $this->assertStringContainsString('ใบที่สอง', $flatAll);
        $this->assertStringContainsString('ใบที่สาม', $flatAll);
    }

    public function test_excel_export_shows_one_subtotal_per_ticked_status_when_two_or_more_are_ticked(): void
    {
        // 2026-12-04: ticking 2+ statuses in the export popup used to blend them
        // into one grand total only — the owner asked for a subtotal per ticked
        // status too (e.g. pending's own total + approved's own total), on top
        // of (not instead of) the existing combined grand total row.
        $eOne = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$eOne->id], 'title' => 'ใบที่หนึ่ง'])->assertOk();
        $claimOne = ExpenseClaim::orderByDesc('id')->first();

        $eTwo = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$eTwo->id], 'title' => 'ใบที่สอง'])->assertOk();
        $claimTwo = ExpenseClaim::orderByDesc('id')->first();
        $approver = User::factory()->create()->assignRole(Role::findOrCreate('test-approver3'));
        $approver->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('approve-expense-claims'));
        $this->actingAs($approver)->post(route('expense-claims.approve', $claimTwo))->assertRedirect();
        $this->actingAs($this->superAdminUser());

        $eThree = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$eThree->id], 'title' => 'ใบที่สาม'])->assertOk();
        $claimThree = ExpenseClaim::orderByDesc('id')->first();

        $range = ['from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()];

        // Only one status ticked: no breakdown rows — the grand total already IS that one status,
        // and it keeps the plain "รวม N รายการ" wording (unchanged from before this feature).
        $tickedOne = $this->get(route('expense-claims.export.excel', $range + ['statuses' => ['pending']]));
        $flatOne = implode("\n", array_map(fn ($r) => implode('|', $r), $this->loadXlsx($tickedOne)->getSheetByName('รายการใบเบิก')->toArray()));
        $this->assertStringNotContainsString('รวมทั้งหมด', $flatOne);
        $this->assertStringContainsString('รวม 2 รายการ', $flatOne);

        // Two ticked: pending's own subtotal (claims 1 + 3) + approved's own subtotal (claim 2),
        // plus the combined grand total.
        $tickedTwo = $this->get(route('expense-claims.export.excel', $range + ['statuses' => ['pending', 'approved']]));
        $tickedTwo->assertOk();
        $rows = $this->loadXlsx($tickedTwo)->getSheetByName('รายการใบเบิก')->toArray();
        $flatTwo = implode("\n", array_map(fn ($r) => implode('|', $r), $rows));
        $this->assertStringContainsString('รวม ' . $claimOne->statusLabel() . ': 2 รายการ', $flatTwo);
        $this->assertStringContainsString('รวม ' . $claimTwo->fresh()->statusLabel() . ': 1 รายการ', $flatTwo);
        $this->assertStringContainsString('รวมทั้งหมด 3 รายการ', $flatTwo);
        // the "approved" subtotal matches only claim two's amount, not the blended total.
        $subtotalRow = collect($rows)->first(fn ($r) => str_contains((string) $r[0], $claimTwo->fresh()->statusLabel() . ': 1'));
        $this->assertEqualsWithDelta((float) $claimTwo->total, (float) $subtotalRow[6], 0.001);

        // Three ticked: a third subtotal row appears (paid), still alongside the grand total.
        ExpenseClaim::where('id', $claimThree->id)->update(['status' => 'paid', 'paid_at' => now()]);
        $tickedThree = $this->get(route('expense-claims.export.excel', $range + ['statuses' => ['pending', 'approved', 'paid']]));
        $tickedThree->assertOk();
        $flatThree = implode("\n", array_map(fn ($r) => implode('|', $r), $this->loadXlsx($tickedThree)->getSheetByName('รายการใบเบิก')->toArray()));
        $this->assertStringContainsString('รวม ' . $claimThree->fresh()->statusLabel() . ': 1 รายการ', $flatThree);
        $this->assertStringContainsString('รวมทั้งหมด 3 รายการ', $flatThree);
    }

    public function test_excel_export_status_cell_is_coloured_and_the_table_has_borders_filter_and_frozen_header(): void
    {
        $e = $this->record($this->workflowItem());
        $this->postJson(route('expense-claims.store'), ['expense_ids' => [$e->id], 'title' => 'สีสถานะ'])->assertOk();
        ExpenseClaim::where('id', ExpenseClaim::firstOrFail()->id)->update(['status' => 'paid', 'paid_at' => now()]);

        $res = $this->get(route('expense-claims.export.excel', ['from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString(), 'statuses' => ['paid']]));
        $res->assertOk();
        $sheet = $this->loadXlsx($res)->getSheetByName('รายการใบเบิก');

        // header row 4, first data row 5 (see exportExcel()) — status column D, paid = success/green
        $this->assertSame('D4EDDA', $sheet->getStyle('D5')->getFill()->getStartColor()->getRGB());
        $this->assertNotSame('', $sheet->getAutoFilter()->getRange());
        $this->assertSame('A5', $sheet->getFreezePane());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, $sheet->getStyle('A4')->getBorders()->getTop()->getBorderStyle());
    }
}
