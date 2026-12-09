<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeAppointment;
use App\Models\EmployeeRenewalLink;
use App\Models\Employer;
use App\Models\ResolutionTab;
use App\Models\SystemConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-09 (owner): no more "dual-listing" of Registration employees into
 * Renewal tabs (EmployeeRenewalLink). Finished in Registration → moves into
 * Renewal like anyone else; still in progress / cancelled there → stays out.
 * Existing links are moved over by the same rule (migration
 * 2026_12_09_120000_end_dual_listed_renewal_links).
 */
class EndDualListedRenewalTest extends TestCase
{
    use RefreshDatabase;

    private ResolutionTab $regTab;
    private ResolutionTab $renTab;
    private Employer $er;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $this->actingAs($admin);

        $this->regTab = ResolutionTab::create(['name' => 'มติลงทะเบียนทดสอบ', 'type' => 'registration', 'slug' => 'reg-' . uniqid()]);
        $this->renTab = ResolutionTab::create(['name' => 'มติต่ออายุทดสอบ', 'type' => 'renewal', 'slug' => 'ren-' . uniqid()]);
        $this->er = Employer::factory()->create();
    }

    private function emp(string $name, string $status, array $extra = []): Employee
    {
        return Employee::factory()->create($extra + ['employer_id' => $this->er->id, 'employeeNameEn' => $name,
            'status' => $status, 'resolution_tab_id' => $this->regTab->id]);
    }

    public function test_configure_expiry_moves_finished_registration_and_leaves_the_rest(): void
    {
        $date = '2027-03-15';
        $done = $this->emp('DONE', 'registration_completed', ['workPermitExpiryDate' => $date]);
        $doing = $this->emp('DOING', 'registration_pending', ['workPermitExpiryDate' => $date]);
        $cancelled = $this->emp('CANCELLED', 'registration_cancelled', ['workPermitExpiryDate' => $date]);

        $this->post(route('production.renewal.configure_expiry', $this->renTab->id), ['target_expiry_date' => $date])->assertRedirect();

        $this->assertSame(['renewal_pending', $this->renTab->id], [$done->fresh()->status, $done->fresh()->resolution_tab_id]);
        $this->assertSame(['registration_pending', $this->regTab->id], [$doing->fresh()->status, $doing->fresh()->resolution_tab_id]);
        $this->assertSame('registration_cancelled', $cancelled->fresh()->status);
        $this->assertSame(0, EmployeeRenewalLink::count());
    }

    public function test_add_existing_skips_registration_in_progress(): void
    {
        $done = $this->emp('DONE', 'registration_completed');
        $doing = $this->emp('DOING', 'registration_pending');

        $res = $this->postJson(route('production.renewal.add_existing', $this->renTab->id), [
            'employer_id' => $this->er->id, 'employee_ids' => [$done->id, $doing->id],
        ])->assertOk();

        $this->assertSame(1, $res->json('attached'));
        $this->assertSame(1, $res->json('skipped'));
        $this->assertSame('renewal_pending', $done->fresh()->status);
        $this->assertSame('registration_pending', $doing->fresh()->status);
        $this->assertSame(0, EmployeeRenewalLink::count());
    }

    public function test_date_edit_no_longer_dual_lists(): void
    {
        $date = '2027-04-20';
        SystemConfig::updateOrCreate(['key' => 'renewal_target_expiry_date_' . $this->renTab->id], ['value' => $date]);
        $doing = $this->emp('DOING', 'registration_pending');
        $done = $this->emp('DONE', 'registration_completed');

        $doing->update(['workPermitExpiryDate' => $date]);
        $done->update(['workPermitExpiryDate' => $date]);

        $this->assertSame(0, EmployeeRenewalLink::count());
        $this->assertSame('registration_pending', $doing->fresh()->status);
        $this->assertSame(['renewal_pending', $this->renTab->id], [$done->fresh()->status, $done->fresh()->resolution_tab_id]);
    }

    public function test_migration_moves_existing_links_by_the_same_rule(): void
    {
        Storage::fake('local');
        $renTab2 = ResolutionTab::create(['name' => 'มติต่ออายุ 2', 'type' => 'renewal', 'slug' => 'ren2-' . uniqid()]);
        $done = $this->emp('DONE', 'registration_completed');
        $doneFinished = $this->emp('DONEFIN', 'registration_completed');
        $doneCancelledThere = $this->emp('DONECX', 'registration_completed');
        $doing = $this->emp('DOING', 'registration_pending');
        $twoLinks = $this->emp('TWO', 'registration_completed');

        $finishedAt = now()->subDays(3)->startOfSecond();
        EmployeeRenewalLink::create(['employee_id' => $done->id, 'resolution_tab_id' => $this->renTab->id, 'status' => 'renewal_pending']);
        EmployeeRenewalLink::create(['employee_id' => $doneFinished->id, 'resolution_tab_id' => $this->renTab->id, 'status' => 'renewal_completed',
            'resolution_completed_at' => $finishedAt, 'resolution_settings_applied' => true]);
        EmployeeRenewalLink::create(['employee_id' => $doneCancelledThere->id, 'resolution_tab_id' => $this->renTab->id, 'status' => 'renewal_cancelled']);
        EmployeeRenewalLink::create(['employee_id' => $doing->id, 'resolution_tab_id' => $this->renTab->id, 'status' => 'renewal_pending']);
        EmployeeRenewalLink::create(['employee_id' => $twoLinks->id, 'resolution_tab_id' => $this->renTab->id, 'status' => 'renewal_completed']);
        EmployeeRenewalLink::create(['employee_id' => $twoLinks->id, 'resolution_tab_id' => $renTab2->id, 'status' => 'renewal_pending']);
        $appt = EmployeeAppointment::create(['employee_id' => $done->id, 'resolution_tab_id' => $this->renTab->id, 'appointment_date' => now()->addDay()]);

        (require database_path('migrations/2026_12_09_120000_end_dual_listed_renewal_links.php'))->up();

        $this->assertSame(0, EmployeeRenewalLink::count());
        $this->assertCount(1, Storage::disk('local')->files('backups'));

        $this->assertSame(['renewal_pending', $this->renTab->id], [$done->fresh()->status, $done->fresh()->resolution_tab_id]);
        $f = $doneFinished->fresh();
        $this->assertSame(['renewal_completed', $this->renTab->id, true], [$f->status, $f->resolution_tab_id, (bool) $f->resolution_settings_applied]);
        $this->assertTrue($f->resolution_completed_at->equalTo($finishedAt));
        $this->assertSame('registration_completed', $doneCancelledThere->fresh()->status);
        $this->assertSame(['registration_pending', $this->regTab->id], [$doing->fresh()->status, $doing->fresh()->resolution_tab_id]);
        $this->assertSame(['renewal_pending', $renTab2->id], [$twoLinks->fresh()->status, $twoLinks->fresh()->resolution_tab_id]);

        // The moved employee's Renewal appointment is theirs as a normal member now.
        $this->assertNotNull($appt->fresh());
        $this->assertTrue(Employee::find($done->id)->active_workflows->contains('is_renewal', true));
        $this->assertFalse(Employee::find($done->id)->active_workflows->contains('is_registration', true));
    }

    public function test_combined_calendar_skips_appointments_of_people_no_longer_in_the_tab(): void
    {
        $date = now()->addDays(5)->startOfDay();
        $in = $this->emp('INREN', 'renewal_pending', ['resolution_tab_id' => $this->renTab->id]);
        $left = $this->emp('LEFTREN', 'registration_pending');   // has a leftover Renewal-tab appointment
        $reg = $this->emp('INREG', 'registration_pending');
        foreach ([[$in, $this->renTab], [$left, $this->renTab], [$reg, $this->regTab]] as [$e, $t]) {
            EmployeeAppointment::create(['employee_id' => $e->id, 'resolution_tab_id' => $t->id, 'appointment_date' => $date]);
        }

        $counts = $this->getJson(route('appointments.calendar') . '?month=' . $date->month . '&year=' . $date->year)->assertOk()->json();
        $this->assertSame(2, (int) ($counts[$date->format('Y-m-d')] ?? 0));

        $body = json_encode($this->getJson(route('appointments.by-date') . '?date=' . $date->format('Y-m-d'))->assertOk()->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('INREN', $body);
        $this->assertStringContainsString('INREG', $body);
        $this->assertStringNotContainsString('LEFTREN', $body);
    }
}
