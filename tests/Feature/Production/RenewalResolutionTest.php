<?php

namespace Tests\Feature\Production;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use App\Models\SystemConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RenewalResolutionTest extends TestCase
{
    protected $tab;
    use RefreshDatabase;

    protected $user;
    protected $employer;

    protected function setUp(): void
    {
        parent::setUp();

        // Registration / Renewal became multi-tab menus (one ResolutionTab per
        // resolution) - every route now carries {resolutionTab}. One tab here,
        // set as the default route parameter, so route(...) keeps working.
        $this->tab = \App\Models\ResolutionTab::create(['name' => 'Test renewal', 'type' => 'renewal', 'slug' => 'test-renewal', 'sort_order' => 1, 'is_default' => true]);
        \Illuminate\Support\Facades\URL::defaults(['resolutionTab' => $this->tab->id]);

        // Create Admin User
        $this->user = User::factory()->create();
        $role = Role::create(['name' => 'admin']);
        $this->user->assignRole($role);
        $this->user->givePermissionTo(Permission::create(['name' => 'view-employers']));
        $this->user->givePermissionTo(Permission::create(['name' => 'edit-employees']));
        $this->user->givePermissionTo(Permission::create(['name' => 'edit-employers']));

        // Create Employer
        $this->employer = Employer::factory()->create();
    }

    public function test_can_view_renewal_dashboard()
    {
        $response = $this->actingAs($this->user)->get(route('production.renewal.operations'));
        $response->assertStatus(200);
        $response->assertSee('Renewal Resolution');
    }

    public function test_can_configure_expiry_date_and_auto_import()
    {
        // Create an employee with specific expiry
        $targetDate = now()->addDays(30)->format('Y-m-d');
        $employee = Employee::factory()->create(['resolution_tab_id' => $this->tab->id, 
            'employer_id' => $this->employer->id,
            'workPermitExpiryDate' => $targetDate,
            'status' => 'active'
        ]);

        // Post Configuration
        $response = $this->actingAs($this->user)->post(route('production.renewal.configure_expiry'), [
            'target_expiry_date' => $targetDate
        ]);

        $response->assertRedirect(route('production.renewal.index'));
        $response->assertSessionHas('success');

        // Check Config
        $this->assertEquals($targetDate, SystemConfig::where('key', 'renewal_target_expiry_date_' . $this->tab->id)->value('value'));

        // Check Employee Status Updated
        $this->assertEquals('renewal_pending', $employee->fresh()->status);
    }

    public function test_observer_auto_imports_on_update()
    {
        // Set Config First
        $targetDate = '2025-12-31';
        SystemConfig::create(['key' => 'renewal_target_expiry_date_' . $this->tab->id, 'value' => $targetDate]); // per-tab key

        // Create Employee (Not matching)
        $employee = Employee::factory()->create(['resolution_tab_id' => $this->tab->id, 
            'employer_id' => $this->employer->id,
            'workPermitExpiryDate' => '2024-01-01',
            'status' => 'active'
        ]);

        // Update Employee to match
        $employee->update(['workPermitExpiryDate' => $targetDate]);

        // Check Status
        $this->assertEquals('renewal_pending', $employee->fresh()->status);
    }

    public function test_observer_ignores_mou()
    {
        // Set Config First
        $targetDate = '2025-12-31';
        SystemConfig::create(['key' => 'renewal_target_expiry_date_' . $this->tab->id, 'value' => $targetDate]); // per-tab key

        // Create Employee (Matching Date but MOU)
        $employee = Employee::factory()->create(['resolution_tab_id' => $this->tab->id, 
            'employer_id' => $this->employer->id,
            'workPermitExpiryDate' => $targetDate,
            'workPermitMOUGroup' => 'MOU 2025',
            'status' => 'active'
        ]);

        // Trigger update (Observer runs on update/create)
        $employee->update(['employeeNameTh' => 'Test Update']);

        // Check Status should NOT change
        $this->assertNotEquals('renewal_pending', $employee->fresh()->status);
    }

    public function test_cancelled_employers_badge_matches_the_filtered_list_for_a_dual_listed_only_employer()
    {
        // 2026-12-04: an employer whose ONLY presence in this renewal tab is a
        // dual-listed employee (via EmployeeRenewalLink — no direct Employee
        // row with resolution_tab_id = this tab) could get its ProductionOrder
        // cancelled via cancelEmployer(), but $cancelledEmployersQuery (the
        // "Cancelled Employers" badge) required a DIRECT employee row and
        // missed it, while the ?filter=cancelled_employer click-through reused
        // $employerQuery's base scope (which DOES fold in dual-listed
        // employers) and still showed the card — badge said 0, filter showed 1.
        $employee = Employee::factory()->create([
            'employer_id' => $this->employer->id,
            'resolution_tab_id' => null,
            'status' => 'registration_pending',
        ]);
        \App\Models\EmployeeRenewalLink::create([
            'employee_id' => $employee->id,
            'resolution_tab_id' => $this->tab->id,
            'status' => 'renewal_pending',
        ]);
        \App\Models\ProductionOrder::create([
            'employer_id' => $this->employer->id,
            'resolution_tab_id' => $this->tab->id,
            'status' => 'renewal_resolution',
            'type' => 'employer',
            'project_name' => 'Renewal Resolution - ' . $this->employer->employerNameTh,
            'financial_data' => [],
        ]);

        $this->actingAs($this->user)
            ->post(route('production.renewal.cancel_employer', ['employer' => $this->employer->id]))
            ->assertStatus(302);

        $response = $this->actingAs($this->user)->get(route('production.renewal.operations'));
        $this->assertEquals(1, $response->viewData('cancelledEmployersCount'));

        $this->actingAs($this->user)
            ->get(route('production.renewal.operations', ['filter' => 'cancelled_employer']))
            ->assertSee($this->employer->employerNameTh);
    }

    public function test_not_started_never_counts_completed_employees()
    {
        // 2026-12-04: "ยังไม่เริ่ม" used to also count renewal_completed
        // employees who never ticked step 1 — the project owner confirmed
        // this is wrong (completed is completed, full stop), same rule as
        // Workflow/Pre-Production.
        $step1 = \App\Models\RegistrationStep::create([
            'resolution_tab_id' => $this->tab->id, 'name' => 'Step 1', 'order' => 1, 'type' => 'renewal',
        ]);

        $pending = Employee::factory()->create([
            'resolution_tab_id' => $this->tab->id, 'employer_id' => $this->employer->id,
            'employeeNameEn' => 'Pending No Steps', 'status' => 'renewal_pending',
        ]);
        $completed = Employee::factory()->create([
            'resolution_tab_id' => $this->tab->id, 'employer_id' => $this->employer->id,
            'employeeNameEn' => 'Completed No Steps', 'status' => 'renewal_completed',
        ]);

        $response = $this->actingAs($this->user)->get(route('production.renewal.operations'));
        $this->assertEquals(1, $response->viewData('notStartedCount'));

        // The employer-card index page only shows employer names; the
        // employee-level "not started" filter is checked via the drawer
        // AJAX endpoint (fetchEmployees()), same place the per-employer
        // badge (empNotStartedCount) and the card list itself agree on.
        $filtered = $this->actingAs($this->user)->get(route('production.renewal.employer.employees', [
            'employer' => $this->employer->id, 'filter' => 'not_started',
        ]));
        $filtered->assertSee('Pending No Steps')->assertDontSee('Completed No Steps');
    }
}
