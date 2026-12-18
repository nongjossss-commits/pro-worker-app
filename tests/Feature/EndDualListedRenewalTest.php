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
 * 2026-12-18 (owner): Registration and Renewal Resolution are separate jobs —
 * the same employee can be in both at once ("dual-listed" via
 * EmployeeRenewalLink). The 2026-12-09 change that ended dual-listing took
 * people out of Renewal mid-work on production; it is undone and
 * renewal:restore-dual-links puts them back from the migration's backup.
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

    public function test_configure_expiry_dual_lists_registration_people_and_never_moves_them(): void
    {
        $date = '2027-03-15';
        $done = $this->emp('DONE', 'registration_completed', ['workPermitExpiryDate' => $date]);
        $doing = $this->emp('DOING', 'registration_pending', ['workPermitExpiryDate' => $date]);
        $cancelled = $this->emp('CANCELLED', 'registration_cancelled', ['workPermitExpiryDate' => $date]);

        $this->post(route('production.renewal.configure_expiry', $this->renTab->id), ['target_expiry_date' => $date])->assertRedirect();

        foreach ([[$done, 'registration_completed'], [$doing, 'registration_pending'], [$cancelled, 'registration_cancelled']] as [$e, $st]) {
            $this->assertSame([$st, $this->regTab->id], [$e->fresh()->status, $e->fresh()->resolution_tab_id], 'stays in Registration');
            $this->assertTrue(EmployeeRenewalLink::where('employee_id', $e->id)->where('resolution_tab_id', $this->renTab->id)->exists(), 'and is in Renewal too');
        }
    }

    public function test_add_existing_dual_lists_registration_in_progress(): void
    {
        $done = $this->emp('DONE', 'registration_completed');
        $doing = $this->emp('DOING', 'registration_pending');

        $res = $this->postJson(route('production.renewal.add_existing', $this->renTab->id), [
            'employer_id' => $this->er->id, 'employee_ids' => [$done->id, $doing->id],
        ])->assertOk();

        $this->assertSame(2, $res->json('attached'));
        $this->assertSame('registration_completed', $done->fresh()->status);
        $this->assertSame('registration_pending', $doing->fresh()->status);
        $this->assertSame(2, EmployeeRenewalLink::where('resolution_tab_id', $this->renTab->id)->count());
    }

    public function test_date_edit_dual_lists_again(): void
    {
        $date = '2027-04-20';
        SystemConfig::updateOrCreate(['key' => 'renewal_target_expiry_date_' . $this->renTab->id], ['value' => $date]);
        $doing = $this->emp('DOING', 'registration_pending');
        $doing->update(['workPermitExpiryDate' => $date]);

        $this->assertSame('registration_pending', $doing->fresh()->status);
        $this->assertTrue(EmployeeRenewalLink::where('employee_id', $doing->id)->where('resolution_tab_id', $this->renTab->id)->exists());
    }

    public function test_the_2026_12_09_migration_no_longer_takes_anyone_out(): void
    {
        $doing = $this->emp('DOING', 'registration_pending');
        EmployeeRenewalLink::create(['employee_id' => $doing->id, 'resolution_tab_id' => $this->renTab->id, 'status' => 'renewal_pending']);

        (require database_path('migrations/2026_12_09_120000_end_dual_listed_renewal_links.php'))->up();

        $this->assertSame(1, EmployeeRenewalLink::count());
    }

    /** 2026-12-18 — คืนคนที่ถูกเอาออก/ถูกย้าย ตอน migration 9 ธ.ค. รันบนเว็บจริง */
    public function test_restore_command_puts_everyone_back_in_both_menus(): void
    {
        Storage::fake('local');
        $renTab2 = ResolutionTab::create(['name' => 'มติต่ออายุ 2', 'type' => 'renewal', 'slug' => 'ren2-' . uniqid()]);
        $regStep = \App\Models\RegistrationStep::create(['name' => 'ยื่นแล้ว', 'order' => 1, 'resolution_tab_id' => $this->regTab->id]);
        $tick = fn ($e) => \Illuminate\Support\Facades\DB::table('employee_registration_status')->insert(['employee_id' => $e->id, 'registration_step_id' => $regStep->id, 'completed_at' => now()->subDays(20), 'created_at' => now(), 'updated_at' => now()]);

        $doing = $this->emp('DOING', 'registration_pending');                    // A: ถูกเอาออกจากต่ออายุ
        $done = $this->emp('DONE', 'registration_completed');                    // B: ถูกย้ายออกจากลงทะเบียน แล้วทำต่ออายุต่อจนเสร็จ
        $tick($done);
        $two = $this->emp('TWO', 'registration_completed');                      // B: 2 แถบต่ออายุ
        $tick($two);
        $lost = $this->emp('LOST', 'registration_completed');                    // ย้ายไปแล้ว แต่ไม่มีข้อมูลแถบลงทะเบียน → ไม่แตะ
        $regAt = now()->subDays(30)->startOfSecond();
        $done->update(['resolution_completed_at' => $regAt, 'resolution_settings_applied' => true]);
        foreach ([[$doing, $this->renTab, 'renewal_pending'], [$done, $this->renTab, 'renewal_pending'], [$two, $this->renTab, 'renewal_completed'],
            [$two, $renTab2, 'renewal_pending'], [$lost, $this->renTab, 'renewal_pending']] as [$e, $t, $st]) {
            EmployeeRenewalLink::create(['employee_id' => $e->id, 'resolution_tab_id' => $t->id, 'status' => $st]);
        }
        $appt = EmployeeAppointment::create(['employee_id' => $doing->id, 'resolution_tab_id' => $this->renTab->id, 'appointment_date' => now()->addDay()]);

        // สิ่งที่เกิดบนเว็บจริง: migration เดิมรัน
        config(['app.run_end_dual_listing' => true]);
        (require database_path('migrations/2026_12_09_120000_end_dual_listed_renewal_links.php'))->up();
        $this->assertSame(0, EmployeeRenewalLink::count());
        $this->assertSame('renewal_pending', $done->fresh()->status);
        // หลังย้าย ทีมทำต่ออายุของ DONE จนเสร็จ
        $finished = now()->subDay()->startOfSecond();
        Employee::whereKey($done->id)->update(['status' => 'renewal_completed', 'resolution_completed_at' => $finished]);
        // C: ย้ายทีหลังด้วยกติกาใหม่ (ไม่อยู่ในไฟล์สำรอง)
        $later = $this->emp('LATER', 'renewal_pending', ['resolution_tab_id' => $this->renTab->id]);
        $tick($later);

        // ดูอย่างเดียว: ไม่แก้อะไร
        // สรุปสั้นขึ้นก่อน (หน้าต่าง Plesk ตัดข้อความยาว) · รายชื่อเต็มอยู่ในไฟล์
        $this->artisan('renewal:restore-dual-links')->expectsOutputToContain('สรุป: A=1 B=2 C=1 ไม่แตะ=1')->assertSuccessful();
        $this->assertSame(0, EmployeeRenewalLink::count());
        $this->assertStringContainsString('LOST', file_get_contents(storage_path('logs/restore-dual-links-report.txt')));

        $this->artisan('renewal:restore-dual-links', ['--apply' => true])->assertSuccessful();

        // A
        $this->assertSame(['registration_pending', $this->regTab->id], [$doing->fresh()->status, $doing->fresh()->resolution_tab_id]);
        $this->assertSame('renewal_pending', EmployeeRenewalLink::where('employee_id', $doing->id)->value('status'));
        $this->assertNotNull($appt->fresh(), 'renewal appointment is still there');
        // B: กลับเป็นลงทะเบียนเสร็จ (วันเสร็จเดิมหายไปตอนต่ออายุเสร็จ → ใช้วันติ๊กขั้นของแถบลงทะเบียน) + ต่ออายุ "เสร็จแล้ว" ตามงานจริงหลังย้าย
        $d = $done->fresh();
        $this->assertSame(['registration_completed', $this->regTab->id], [$d->status, $d->resolution_tab_id]);
        $link = EmployeeRenewalLink::where('employee_id', $done->id)->first();
        $this->assertSame('renewal_completed', $link->status);
        $this->assertTrue($link->resolution_completed_at->equalTo($finished));
        $this->assertSame(['registration_completed', 2], [$two->fresh()->status, EmployeeRenewalLink::where('employee_id', $two->id)->count()]);
        $this->assertSame('renewal_pending', EmployeeRenewalLink::where('employee_id', $two->id)->where('resolution_tab_id', $renTab2->id)->value('status'));
        // ไม่มีข้อมูลแถบลงทะเบียน → ไม่แตะ
        $this->assertSame('renewal_pending', $lost->fresh()->status);
        // C
        $this->assertSame(['registration_completed', $this->regTab->id], [$later->fresh()->status, $later->fresh()->resolution_tab_id]);
        $this->assertSame('renewal_pending', EmployeeRenewalLink::where('employee_id', $later->id)->value('status'));
        // สำรองสภาพก่อนแก้
        $this->assertCount(1, collect(Storage::disk('local')->files('backups'))->filter(fn ($f) => str_contains($f, 'restore_dual_links_')));

        // รันซ้ำ = ไม่มีอะไรเปลี่ยน
        $this->artisan('renewal:restore-dual-links', ['--apply' => true])->assertSuccessful();
        $this->assertSame(5, EmployeeRenewalLink::count());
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
