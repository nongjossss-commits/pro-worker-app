<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeAppointment;
use App\Models\EmployeeRenewalLink;
use App\Models\Employer;
use App\Models\ResolutionTab;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-09: an employee in Registration Resolution who is also listed in a
 * Renewal tab (EmployeeRenewalLink, "dual-listed") —
 *  • had no pink Renewal badge on their card in the Employees menu, and
 *  • an appointment saved on their card in that Renewal tab never showed on
 *    the tab's own calendar (day counts, day list, appointment search).
 */
class DualListedRenewalBadgeCalendarTest extends TestCase
{
    use RefreshDatabase;

    private ResolutionTab $regTab;
    private ResolutionTab $renTab;
    private Employee $dual;
    private Employee $primary;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $this->actingAs($admin);

        $this->regTab = ResolutionTab::create(['name' => 'มติลงทะเบียนทดสอบ', 'type' => 'registration', 'slug' => 'reg-' . uniqid()]);
        $this->renTab = ResolutionTab::create(['name' => 'มติต่ออายุทดสอบ', 'type' => 'renewal', 'slug' => 'ren-' . uniqid()]);
        $er = Employer::factory()->create();

        $this->dual = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'DUALPERSON',
            'status' => 'registration_pending', 'resolution_tab_id' => $this->regTab->id]);
        EmployeeRenewalLink::firstOrCreate(
            ['employee_id' => $this->dual->id, 'resolution_tab_id' => $this->renTab->id],
            ['status' => 'renewal_pending']
        );
        $this->primary = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'HOMEPERSON',
            'status' => 'renewal_pending', 'resolution_tab_id' => $this->renTab->id]);
    }

    public function test_dual_listed_employee_card_has_the_pink_renewal_badge(): void
    {
        $wf = Employee::find($this->dual->id)->active_workflows;

        $this->assertTrue($wf->contains('is_registration', true));
        $renewal = $wf->firstWhere('is_renewal', true);
        $this->assertNotNull($renewal, 'pink badge missing');
        $this->assertSame('มติต่ออายุทดสอบ', $renewal->name);
        $this->assertStringContainsString('/' . $this->renTab->id, $renewal->url);

        // Own Renewal tab: still exactly one pink badge.
        $this->assertSame(1, Employee::find($this->primary->id)->active_workflows->where('is_renewal', true)->count());

        // Finished in the Renewal tab more than 24h ago → job history, no badge.
        EmployeeRenewalLink::where('employee_id', $this->dual->id)->update(['status' => 'renewal_completed', 'resolution_completed_at' => now()->subDays(2)]);
        $this->assertFalse(Employee::find($this->dual->id)->active_workflows->contains('is_renewal', true));

        // Cancelled in the Renewal tab → no badge.
        EmployeeRenewalLink::where('employee_id', $this->dual->id)->update(['status' => 'renewal_cancelled']);
        $this->assertFalse(Employee::find($this->dual->id)->active_workflows->contains('is_renewal', true));
    }

    public function test_appointment_saved_on_dual_listed_card_shows_on_the_renewal_calendar(): void
    {
        $date = now()->addDays(3)->startOfDay();
        $this->postJson(route('production.renewal.appointment', [$this->renTab->id, $this->dual->id]), [
            'appointment_date' => $date->format('Y-m-d H:i:s'),
            'appointment_location' => 'สำนักงานทดสอบ',
        ])->assertOk();
        EmployeeAppointment::create(['employee_id' => $this->primary->id, 'resolution_tab_id' => $this->renTab->id, 'appointment_date' => $date]);

        $counts = $this->getJson(route('production.renewal.api.calendar', $this->renTab->id) . '?month=' . $date->month . '&year=' . $date->year)
            ->assertOk()->json();
        $this->assertSame(2, (int) ($counts[$date->format('Y-m-d')] ?? 0));

        $html = $this->getJson(route('production.renewal.api.appointments_by_date', $this->renTab->id) . '?date=' . $date->format('Y-m-d'))
            ->assertOk()->json('html');
        $this->assertStringContainsString('DUALPERSON', $html);
        $this->assertStringContainsString('HOMEPERSON', $html);

        $search = $this->getJson(route('production.renewal.api.appointments_search', $this->renTab->id) . '?q=DUALPERSON')->assertOk()->json();
        $this->assertSame(1, (int) $search['count']);

        // Cancelled in this Renewal tab → off its calendar again.
        EmployeeRenewalLink::where('employee_id', $this->dual->id)->update(['status' => 'renewal_cancelled']);
        $counts = $this->getJson(route('production.renewal.api.calendar', $this->renTab->id) . '?month=' . $date->month . '&year=' . $date->year)->json();
        $this->assertSame(1, (int) ($counts[$date->format('Y-m-d')] ?? 0));
    }
}
