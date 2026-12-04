<?php

namespace Tests\Feature\Production;

use App\Models\User;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\RegistrationStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RegistrationNotStartedFilterTest extends TestCase
{
    protected $tab;
    use RefreshDatabase;

    protected $adminUser;
    protected $steps;

    protected function setUp(): void
    {
        parent::setUp();

        // Registration / Renewal became multi-tab menus (one ResolutionTab per
        // resolution) - every route now carries {resolutionTab}. One tab here,
        // set as the default route parameter, so route(...) keeps working.
        $this->tab = \App\Models\ResolutionTab::create(['name' => 'Test registration', 'type' => 'registration', 'slug' => 'test-registration', 'sort_order' => 1, 'is_default' => true]);
        \Illuminate\Support\Facades\URL::defaults(['resolutionTab' => $this->tab->id]);

        // Setup User & Permissions
        $role = Role::firstOrCreate(['name' => 'admin']);
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'view-finance']));
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'edit-employees']));
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-tickets']));

        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole($role);

        // Setup Steps
        $this->steps = collect([
            RegistrationStep::create(['resolution_tab_id' => $this->tab->id, 'name' => 'Step 1', 'order' => 1]),
            RegistrationStep::create(['resolution_tab_id' => $this->tab->id, 'name' => 'Step 2', 'order' => 2]),
        ]);
    }

    public function test_not_started_filter_excludes_completed_employees()
    {
        // 2026-12-04: a completed employee is done in every step — never
        // "not started", even without step 1 ticked (owner-confirmed rule,
        // matching WorkflowController's "not started never counts finished
        // employees"). Employer 2 below used to leak into this filter; now
        // it must not.

        // Employer 1: Has PENDING employee with NO steps (Should be shown)
        $employer1 = Employer::factory()->create(['employerNameTh' => 'Pending Employer']);
        $emp1 = Employee::factory()->create(['resolution_tab_id' => $this->tab->id,
            'employer_id' => $employer1->id,
            'status' => 'registration_pending'
        ]);
        // No steps attached

        // Employer 2: Has COMPLETED employee with NO steps (must NOT be shown — completed is never "not started")
        $employer2 = Employer::factory()->create(['employerNameTh' => 'Completed Employer']);
        $emp2 = Employee::factory()->create(['resolution_tab_id' => $this->tab->id,
            'employer_id' => $employer2->id,
            'status' => 'registration_completed'
        ]);
        // No steps attached

        // Employer 3: Has PENDING employee WITH steps (Should be HIDDEN)
        $employer3 = Employer::factory()->create(['employerNameTh' => 'Started Employer']);
        $emp3 = Employee::factory()->create(['resolution_tab_id' => $this->tab->id,
            'employer_id' => $employer3->id,
            'status' => 'registration_pending'
        ]);
        $emp3->registrationSteps()->attach($this->steps[0]->id, ['completed_at' => now()]);

        // Act: Filter by 'not_started'
        $response = $this->actingAs($this->adminUser)
                         ->get(route('production.registration.operations', ['filter' => 'not_started']));

        $response->assertStatus(200);

        // Assert:
        // Employer 1 should be present
        $response->assertSee('Pending Employer');

        // Employer 2 must NOT be present — completed is never "not started"
        $response->assertDontSee('Completed Employer');

        // Employer 3 should NOT be present
        $response->assertDontSee('Started Employer');
    }

    public function test_not_started_count_is_correct()
    {
        // 1. Pending, No Steps (Counted)
        $emp1 = Employee::factory()->create(['resolution_tab_id' => $this->tab->id, 'status' => 'registration_pending']);

        // 2. Completed, No Steps (NOT Counted — completed is never "not started", 2026-12-04)
        $emp2 = Employee::factory()->create(['resolution_tab_id' => $this->tab->id, 'status' => 'registration_completed']);

        // 3. Pending, Has Steps (Not Counted)
        $started = Employee::factory()->create(['resolution_tab_id' => $this->tab->id, 'status' => 'registration_pending']);
        $started->registrationSteps()->attach($this->steps[0]->id, ['completed_at' => now()]);

        // Act
        $response = $this->actingAs($this->adminUser)
                         ->get(route('production.registration.operations'));

        // Assert
        // We need to inspect the view data variable $notStartedCount
        $notStartedCount = $response->viewData('notStartedCount');

        $this->assertEquals(1, $notStartedCount);
    }

    public function test_biometrics_collected_badge_excludes_cancelled_employees_like_the_filter_does()
    {
        // 2026-12-04: the badge counted a cancelled employee with
        // biometrics_collected_at set, but clicking it (biometrics_collected
        // filter, in both applyFilterToEmployerQuery() and fetchEmployees())
        // already excluded registration_cancelled — so the badge said one
        // number and the filtered list showed a smaller one.
        $pendingEmployer = Employer::factory()->create(['employerNameTh' => 'Biometrics Pending Employer']);
        Employee::factory()->create([
            'resolution_tab_id' => $this->tab->id,
            'employer_id' => $pendingEmployer->id,
            'status' => 'registration_pending',
            'biometrics_collected_at' => now(),
        ]);
        $cancelledEmployer = Employer::factory()->create(['employerNameTh' => 'Biometrics Cancelled Employer']);
        Employee::factory()->create([
            'resolution_tab_id' => $this->tab->id,
            'employer_id' => $cancelledEmployer->id,
            'status' => 'registration_cancelled',
            'biometrics_collected_at' => now(),
        ]);

        $response = $this->actingAs($this->adminUser)
                         ->get(route('production.registration.operations'));

        $this->assertEquals(1, $response->viewData('totalBiometricsCollected'));

        $response = $this->actingAs($this->adminUser)
                         ->get(route('production.registration.operations', ['filter' => 'biometrics_collected']));
        $response->assertSee('Biometrics Pending Employer')
                  ->assertDontSee('Biometrics Cancelled Employer');
    }
}
