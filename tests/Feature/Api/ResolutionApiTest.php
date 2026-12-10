<?php

namespace Tests\Feature\Api;

use App\Models\Employee;
use App\Models\EmployeeAppointment;
use App\Models\EmployeeRenewalLink;
use App\Models\Employer;
use App\Models\RegistrationStep;
use App\Models\ResolutionTab;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mobile app API — Registration / Renewal Resolution ("แถบมติ"):
 * tabs, counters, employer list, employee cards and step ticking.
 */
class ResolutionApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['manage-tickets', 'update-progress-steps', 'view-employees'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['super-admin', 'admin', 'staff', 'caretaker', 'employer', 'labor-team'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('staff', 'web')->givePermissionTo(['manage-tickets', 'update-progress-steps', 'view-employees']);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['password' => bcrypt('pw-123456'), 'status' => 'active']);
        $u->assignRole($role);

        return $u;
    }

    private function headers(User $u): array
    {
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'pw-123456', 'device_name' => 't'])->json('token');
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$token];
    }

    private function registration(): array
    {
        $tab = ResolutionTab::create(['name' => 'มติ ทดสอบ', 'type' => 'registration', 'slug' => 'reg-test', 'sort_order' => 1]);
        $other = ResolutionTab::create(['name' => 'มติ อื่น', 'type' => 'registration', 'slug' => 'reg-other', 'sort_order' => 2]);
        $s1 = RegistrationStep::create(['name' => 'ยื่นคำขอ', 'order' => 1, 'type' => 'registration', 'resolution_tab_id' => $tab->id, 'color' => '#0d6efd']);
        $s2 = RegistrationStep::create(['name' => 'สแกนนิ้ว', 'order' => 2, 'type' => 'registration', 'resolution_tab_id' => $tab->id, 'color' => '#198754']);
        $sOther = RegistrationStep::create(['name' => 'ขั้นอื่น', 'order' => 9, 'type' => 'registration', 'resolution_tab_id' => $other->id]);

        $employer = Employer::factory()->create(['employerNameTh' => 'บริษัท มติ จำกัด']);
        $a = Employee::factory()->create(['employer_id' => $employer->id, 'employeeNameTh' => 'นายเอ', 'resolution_tab_id' => $tab->id, 'status' => 'registration_pending']);
        $b = Employee::factory()->create(['employer_id' => $employer->id, 'employeeNameTh' => 'นายบี', 'resolution_tab_id' => $tab->id, 'status' => 'registration_pending']);
        $c = Employee::factory()->create(['employer_id' => $employer->id, 'employeeNameTh' => 'นายซี', 'resolution_tab_id' => $tab->id, 'status' => 'registration_cancelled']);
        $elsewhere = Employee::factory()->create(['employer_id' => $employer->id, 'resolution_tab_id' => $other->id, 'status' => 'registration_pending']);

        // A: step 2 in this tab + a higher-order step from ANOTHER tab (must be ignored).
        $a->registrationSteps()->attach([$s1->id => ['completed_at' => now()], $s2->id => ['completed_at' => now()], $sOther->id => ['completed_at' => now()]]);
        EmployeeAppointment::create(['employee_id' => $a->id, 'resolution_tab_id' => $tab->id, 'appointment_date' => now()->addDay(), 'appointment_location' => 'สำนักงานจัดหางาน']);

        return compact('tab', 'other', 's1', 's2', 'employer', 'a', 'b', 'c', 'elsewhere');
    }

    public function test_menus_show_resolution_for_staff_not_employer(): void
    {
        $names = collect($this->getJson('/api/v1/menus', $this->headers($this->user('staff')))->assertOk()->json('menus'))->pluck('name');
        $this->assertTrue($names->contains('registration') && $names->contains('renewal'));

        $employerNames = collect($this->getJson('/api/v1/menus', $this->headers($this->user('employer')))->json('menus'))->pluck('name');
        $this->assertFalse($employerNames->contains('registration'));
    }

    public function test_employer_role_is_blocked(): void
    {
        $this->registration();
        $this->getJson('/api/v1/resolutions/registration/tabs', $this->headers($this->user('employer')))->assertForbidden();
    }

    public function test_tab_overview_counts_like_the_website(): void
    {
        $d = $this->registration();
        $h = $this->headers($this->user('staff'));

        $tabs = $this->getJson('/api/v1/resolutions/registration/tabs', $h)->assertOk()->json('tabs');
        $names = array_column($tabs, 'name');
        $this->assertLessThan(array_search('มติ อื่น', $names), array_search('มติ ทดสอบ', $names)); // sort_order
        $this->assertSame(2, collect($tabs)->firstWhere('name', 'มติ ทดสอบ')['active']);

        $r = $this->getJson("/api/v1/resolutions/registration/tabs/{$d['tab']->id}", $h)->assertOk();
        $r->assertJsonPath('stats.active', 2)
            ->assertJsonPath('stats.cancelled', 1)
            ->assertJsonPath('stats.not_started', 1)          // B never ticked step 1
            ->assertJsonPath('stats.appointments_pending', 1)
            ->assertJsonPath('stats.not_scheduled', 1)
            ->assertJsonPath('steps.0.count', 0)
            ->assertJsonPath('steps.1.count', 1)              // A's highest step in THIS tab
            ->assertJsonPath('upcoming.0.name', 'นายเอ');

        // A renewal-type id is not a registration tab.
        $renewal = ResolutionTab::create(['name' => 'ต่ออายุ', 'type' => 'renewal', 'slug' => 'ren-x']);
        $this->getJson("/api/v1/resolutions/registration/tabs/{$renewal->id}", $h)->assertNotFound();
    }

    public function test_employer_list_and_employee_cards(): void
    {
        $d = $this->registration();
        $h = $this->headers($this->user('staff'));

        $list = $this->getJson("/api/v1/resolutions/registration/tabs/{$d['tab']->id}/employers", $h)->assertOk();
        $list->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.active', 2)->assertJsonPath('data.0.cancelled', 1);

        $this->getJson("/api/v1/resolutions/registration/tabs/{$d['tab']->id}/employers?search=".urlencode('นายบี'), $h)->assertJsonPath('meta.total', 1);
        $this->getJson("/api/v1/resolutions/registration/tabs/{$d['tab']->id}/employers?search=zzz-none", $h)->assertJsonPath('meta.total', 0);

        $card = $this->getJson("/api/v1/resolutions/registration/tabs/{$d['tab']->id}/employers/{$d['employer']->id}", $h)->assertOk();
        $card->assertJsonPath('can_tick', true)->assertJsonCount(2, 'employees');
        $a = collect($card->json('employees'))->firstWhere('id', $d['a']->id);
        $this->assertSame('สแกนนิ้ว', $a['current_step']['name']);
        $this->assertSame('สำนักงานจัดหางาน', $a['appointment']['location']);
        $this->assertNotContains($d['elsewhere']->id, collect($card->json('employees'))->pluck('id'));

        $this->getJson("/api/v1/resolutions/registration/tabs/{$d['tab']->id}/employers/{$d['employer']->id}?show_cancelled=1", $h)->assertJsonCount(3, 'employees');
    }

    public function test_tick_step_uses_website_logic(): void
    {
        $d = $this->registration();
        $h = $this->headers($this->user('staff'));

        $this->postJson("/api/v1/resolutions/registration/tabs/{$d['tab']->id}/progress/{$d['b']->id}", ['step_id' => $d['s1']->id, 'completed' => true], $h)
            ->assertOk()->assertJsonPath('success', true);
        $this->assertTrue($d['b']->fresh()->registrationSteps->contains('id', $d['s1']->id));

        $this->postJson("/api/v1/resolutions/registration/tabs/{$d['tab']->id}/progress/{$d['b']->id}", ['step_id' => $d['s1']->id, 'completed' => false], $h)->assertOk();
        $this->assertFalse($d['b']->fresh()->registrationSteps->contains('id', $d['s1']->id));

        // Without update-progress-steps → refused.
        $caretaker = $this->user('caretaker');
        $d['employer']->caretakers()->attach($caretaker->id);
        $this->postJson("/api/v1/resolutions/registration/tabs/{$d['tab']->id}/progress/{$d['b']->id}", ['step_id' => $d['s1']->id, 'completed' => true], $this->headers($caretaker))->assertForbidden();
    }

    public function test_renewal_includes_dual_listed_employees_with_link_status(): void
    {
        $reg = $this->registration();
        $tab = ResolutionTab::create(['name' => 'ต่ออายุ 2569', 'type' => 'renewal', 'slug' => 'ren-test']);
        RegistrationStep::create(['name' => 'ต่อวีซ่า', 'order' => 1, 'type' => 'renewal', 'resolution_tab_id' => $tab->id]);
        $own = Employee::factory()->create(['employer_id' => $reg['employer']->id, 'resolution_tab_id' => $tab->id, 'status' => 'renewal_completed']);
        EmployeeRenewalLink::create(['employee_id' => $reg['a']->id, 'resolution_tab_id' => $tab->id, 'status' => 'renewal_pending']);
        $h = $this->headers($this->user('staff'));

        $this->getJson("/api/v1/resolutions/renewal/tabs/{$tab->id}", $h)->assertOk()
            ->assertJsonPath('stats.active', 2)->assertJsonPath('stats.saved', 1);

        $emps = collect($this->getJson("/api/v1/resolutions/renewal/tabs/{$tab->id}/employers/{$reg['employer']->id}", $h)->assertOk()->json('employees'));
        $this->assertSame('pending', $emps->firstWhere('id', $reg['a']->id)['state']);
        $this->assertTrue($emps->firstWhere('id', $reg['a']->id)['dual_listed']);
        $this->assertSame('completed', $emps->firstWhere('id', $own->id)['state']);
    }
}
