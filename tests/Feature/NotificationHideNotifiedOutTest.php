<?php

namespace Tests\Feature;

use App\Helpers\NotificationHelper;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\Notification;
use App\Models\NotificationSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-21 (เจ้าของ): ลูกจ้างที่ถูกแจ้งออกแล้วยังไม่ได้แจ้งเข้านายจ้างใหม่ — ไม่ขึ้นการแจ้งเตือนใด ๆ
 * จนกว่าจะออกจากสถานะแจ้งออก (แจ้งเข้า / กู้คืน / ย้ายนายจ้าง) แล้วการแจ้งเตือนกลับมาเอง
 */
class NotificationHideNotifiedOutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $this->actingAs(User::factory()->create()->assignRole('super-admin'));
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        NotificationSetting::query()->update(['is_enabled' => false]);
        foreach (['passport_expiry' => 90, 'ninety_day_report' => 30] as $type => $days) {
            NotificationSetting::updateOrCreate(['notification_type' => $type], ['days_before_expiry' => $days, 'is_enabled' => true]);
        }
    }

    private function employee(array $a = []): Employee
    {
        return Employee::factory()->create(array_merge([
            'employer_id' => Employer::factory()->create()->id,
            'passportExpiryDate' => now()->addDays(20)->toDateString(), 'ninetyDayReportDate' => now()->addDays(5)->toDateString(),
            'workPermitExpiryDate' => null, 'visaExpiryDate' => null, 'passportType' => null,
            'insurance_expiry_date' => null, 'insurance_expiry_date_hospital' => null, 'insurance_expiry_date_private' => null, 'sso_expiry_date' => null,
        ], $a));
    }

    public function test_notified_out_employee_has_no_alerts_until_they_come_back(): void
    {
        $out = $this->employee(['employeeNameEn' => 'OUT PERSON']);
        $stay = $this->employee(['employeeNameEn' => 'STAY PERSON']);
        Artisan::call('app:check-expiries');
        $this->assertSame(4, Notification::count());

        $out->forceFill(['terminated_at' => now()])->saveQuietly();      // ถูกแจ้งออก
        $this->assertSame(2, Notification::count());
        $this->assertSame(0, Notification::where('employee_id', $out->id)->count());
        $this->assertSame(2, NotificationHelper::getTotalNotificationCount());
        $popup = NotificationHelper::getPopupSummary();
        $this->assertSame(2, $popup['total']);
        $this->get(route('notifications.index', ['type' => 'passport_expiry']))->assertOk()
            ->assertSee('STAY PERSON')->assertDontSee('OUT PERSON');

        // the daily check still runs: no duplicates made for the hidden person, nothing lost
        Artisan::call('app:check-expiries');
        Artisan::call('app:check-expiries', ['employee_id' => $out->id]);
        $this->assertSame(4, Notification::withNotifiedOut(fn () => Notification::count()));
        $this->assertSame(2, Notification::count());

        // แจ้งเข้านายจ้างใหม่ / กู้คืน → กลับมาทันที
        $out->forceFill(['terminated_at' => null])->saveQuietly();
        $this->assertSame(4, Notification::count());
        $this->assertSame(4, NotificationHelper::getTotalNotificationCount());
    }
}
