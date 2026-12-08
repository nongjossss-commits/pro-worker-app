<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\EmployeeRenewalLink;
use App\Models\Employer;
use App\Models\ResolutionTab;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-08 — employees cancelled in Registration Resolution are hidden from
 * the Employees menu. Some were never registered by the office (auto-pulled in
 * before 2026-08-04 after coming in another way), so staff cancelled them and
 * they vanished from the Employees menu. The review page lists them with their
 * origin and returns them to the Employees menu.
 */
class RegistrationCancelledReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['super-admin', 'admin', 'staff'] as $r) {
            Role::findOrCreate($r);
        }
        Permission::findOrCreate('manage-registration-cancelled');
        $this->super = User::factory()->create();
        $this->super->assignRole('super-admin');
        $this->actingAs($this->super);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
    }

    private function user(string $role, bool $granted = false): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);
        if ($granted) {
            $u->givePermissionTo('manage-registration-cancelled');
        }
        return $u;
    }

    /** [tab, employer, added-in-menu, came-from-elsewhere, unknown] — all cancelled in Registration */
    private function data(): array
    {
        $tab = ResolutionTab::create(['name' => 'มติทดสอบ', 'type' => 'registration', 'slug' => 'reg-' . uniqid()]);
        $er = Employer::factory()->create(['employerNameTh' => 'นายจ้างทดสอบ']);
        // created inside the Registration menu
        $mine = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'REGMADE', 'status' => 'registration_pending', 'resolution_tab_id' => $tab->id]);
        // created in the Employees menu, pulled into Registration later
        $moved = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'CAMEFROMELSEWHERE', 'status' => 'active']);
        $moved->update(['status' => 'registration_pending', 'resolution_tab_id' => $tab->id]);
        // older than the activity log
        $old = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'NOLOGPERSON', 'status' => 'registration_pending', 'resolution_tab_id' => $tab->id]);
        ActivityLog::where('subject_id', $old->id)->where('subject_type', (new Employee)->getMorphClass())->delete();

        foreach ([$mine, $moved, $old] as $e) {
            $this->post(route('production.registration.cancel', [$tab->id, $e->id]))->assertRedirect();
        }
        $this->assertSame(3, Employee::where('status', 'registration_cancelled')->count());

        return [$tab, $er, $mine, $moved, $old];
    }

    public function test_access_super_admin_and_ticked_admin_only(): void
    {
        $this->get(route('admin.registration-cancelled.index'))->assertOk();

        $this->actingAs($this->user('admin'))->get(route('admin.registration-cancelled.index'))->assertForbidden();
        $this->actingAs($this->user('staff'))->get(route('admin.registration-cancelled.index'))->assertForbidden();
        $this->actingAs($this->user('admin', true))->get(route('admin.registration-cancelled.index'))->assertOk();

        // the sidebar link follows the same rule
        $this->actingAs($this->user('admin'))->get(route('dashboard'))->assertDontSee(route('admin.registration-cancelled.index'), false);
        $this->actingAs($this->user('admin', true))->get(route('dashboard'))->assertSee(route('admin.registration-cancelled.index'), false);
    }

    public function test_lists_cancelled_employees_with_their_origin(): void
    {
        [, , $mine, $moved, $old] = $this->data();

        $res = $this->get(route('admin.registration-cancelled.index'))->assertOk();
        $res->assertSee('REGMADE')->assertSee('CAMEFROMELSEWHERE')->assertSee('NOLOGPERSON')->assertSee('นายจ้างทดสอบ');
        $this->assertSame(['elsewhere' => 1, 'registration' => 1, 'unknown' => 1], $res->viewData('originCounts'));
        // same tile cards (with photo) as the Employees menu; the page's own tick box joins the bulk form
        $res->assertSee('emp-tile-grid rc-grid', false)->assertSee('id="employee-card-rc-' . $moved->id . '"', false)
            ->assertSee('employee-photo-thumb', false)
            ->assertSee('form="rcBulkForm" name="employee_ids[]" value="' . $moved->id . '"', false);

        $only = $this->get(route('admin.registration-cancelled.index', ['origin' => 'elsewhere']))->assertOk();
        $only->assertSee('CAMEFROMELSEWHERE')->assertDontSee('REGMADE')->assertDontSee('NOLOGPERSON');

        $this->get(route('admin.registration-cancelled.index', ['q' => 'REGMADE']))->assertSee('REGMADE')->assertDontSee('CAMEFROMELSEWHERE');
    }

    public function test_return_to_employees_menu_keeps_renewal_listing_and_everything_else(): void
    {
        [$tab, $er, $mine, $moved] = $this->data();
        $renewalTab = ResolutionTab::create(['name' => 'มติต่ออายุ', 'type' => 'renewal', 'slug' => 'ren-' . uniqid()]);
        EmployeeRenewalLink::create(['employee_id' => $moved->id, 'resolution_tab_id' => $renewalTab->id, 'status' => 'renewal_pending']);
        $passport = $moved->fresh()->employeePassport;

        // hidden from the Employees menu while cancelled
        $this->get(route('employees.index', ['search' => $passport]))->assertDontSee('CAMEFROMELSEWHERE');
        // "locate" explains instead of showing what looks like an empty card
        $this->followingRedirects()->get(route('employees.locate', $moved->id))->assertSee('was cancelled in Registration Resolution', false);

        $this->post(route('admin.registration-cancelled.release'), ['employee_ids' => [$moved->id]])->assertRedirect();

        $moved->refresh();
        $this->assertSame('active', $moved->status);
        $this->assertSame($passport, $moved->employeePassport);
        $this->assertSame($er->id, $moved->employer_id);
        $this->assertSame('registration_cancelled', $mine->fresh()->status, 'only the ticked one');
        $this->assertTrue(EmployeeRenewalLink::where('employee_id', $moved->id)->where('resolution_tab_id', $renewalTab->id)->exists());
        $this->get(route('employees.index', ['search' => $passport]))->assertSee('CAMEFROMELSEWHERE');
        $this->assertTrue(ActivityLog::where('subject_id', $moved->id)->where('description', 'like', '%คืนลูกจ้าง%')->exists());

        // not cancelled any more → no longer listed, and a second release changes nothing
        $this->get(route('admin.registration-cancelled.index'))->assertDontSee('CAMEFROMELSEWHERE');
        $moved->update(['status' => 'registration_pending']);
        $this->post(route('admin.registration-cancelled.release'), ['employee_ids' => [$moved->id]])->assertRedirect();
        $this->assertSame('registration_pending', $moved->fresh()->status, 'only cancelled employees are ever changed');
    }

    public function test_release_needs_the_permission(): void
    {
        [, , $mine] = $this->data();
        $this->actingAs($this->user('admin'))->post(route('admin.registration-cancelled.release'), ['employee_ids' => [$mine->id]])->assertForbidden();
        $this->assertSame('registration_cancelled', $mine->fresh()->status);
    }

    public function test_registration_auto_settings_say_they_never_pull_employees_in(): void
    {
        $tab = ResolutionTab::create(['name' => 'มติทดสอบ', 'type' => 'registration', 'slug' => 'reg-' . uniqid()]);
        $this->get(route('production.registration.operations', $tab->id))->assertOk()
            ->assertSee('It does NOT pull employees into Registration Resolution', false);
    }
}
