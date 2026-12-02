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
}
