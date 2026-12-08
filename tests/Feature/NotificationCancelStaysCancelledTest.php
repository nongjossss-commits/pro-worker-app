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
 * 2026-12-08 — Notifications: a cancelled item came back as "unread" every time
 * app:check-expiries ran (daily, after saving notification settings, after
 * editing the employee) and was counted again. Now it stays cancelled while its
 * document date is the same; it is only replaced when the document changes.
 * Also: cancel several at once from the tick boxes.
 */
class NotificationCancelStaysCancelledTest extends TestCase
{
    use RefreshDatabase;

    private const NO_DATES = [
        'passportExpiryDate' => null, 'workPermitExpiryDate' => null, 'visaExpiryDate' => null, 'ninetyDayReportDate' => null,
        'insurance_expiry_date' => null, 'insurance_expiry_date_hospital' => null, 'insurance_expiry_date_private' => null, 'sso_expiry_date' => null,
        'passportType' => null,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $this->actingAs($u);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        NotificationSetting::query()->update(['is_enabled' => false]); // only the types used here
        foreach (['passport_expiry' => 90, 'visa_expiry' => 30, 'ninety_day_report' => 30] as $type => $days) {
            NotificationSetting::updateOrCreate(['notification_type' => $type], ['days_before_expiry' => $days, 'is_enabled' => true]);
        }
    }

    private function employee(array $attrs = []): Employee
    {
        $er = Employer::factory()->create();

        return Employee::factory()->create(array_merge(self::NO_DATES, ['employer_id' => $er->id], $attrs));
    }

    private function alert(Employee $e, string $type): ?Notification
    {
        return Notification::where('employee_id', $e->id)->where('type', $type)->first();
    }

    public function test_cancelled_alert_stays_cancelled_after_checks_settings_and_edits(): void
    {
        $date = now()->addDays(20)->toDateString();
        $e = $this->employee(['passportExpiryDate' => $date]);
        Artisan::call('app:check-expiries');
        $n = $this->alert($e, 'passport_expiry');
        $this->assertSame('unread', $n->status);
        $this->assertSame(1, NotificationHelper::getTotalNotificationCount());

        $this->post(route('notifications.cancel', $n))->assertRedirect();
        $this->assertSame('cancelled', $n->fresh()->status);
        $this->assertNotNull($n->fresh()->cancelled_at);

        // daily run
        Artisan::call('app:check-expiries');
        $this->assertSame('cancelled', $this->alert($e, 'passport_expiry')->status);

        // settings: window narrowed (item outside it) then widened again — as saving the settings does
        NotificationSetting::where('notification_type', 'passport_expiry')->update(['days_before_expiry' => 10]);
        Artisan::call('app:check-expiries');
        NotificationSetting::where('notification_type', 'passport_expiry')->update(['days_before_expiry' => 90]);
        Artisan::call('app:check-expiries');
        // settings: type switched off and on again
        NotificationSetting::where('notification_type', 'passport_expiry')->update(['is_enabled' => false]);
        Artisan::call('app:check-expiries');
        NotificationSetting::where('notification_type', 'passport_expiry')->update(['is_enabled' => true]);
        Artisan::call('app:check-expiries');
        $this->assertSame('cancelled', $this->alert($e, 'passport_expiry')->status);

        // editing another monitored date runs the per-employee check (EmployeeObserver)
        $e->update(['visaExpiryDate' => now()->addDays(5)->toDateString()]);
        $this->assertSame('cancelled', $this->alert($e, 'passport_expiry')->status);
        $this->assertSame('unread', $this->alert($e, 'visa_expiry')->status);

        $this->assertSame(1, Notification::where('employee_id', $e->id)->where('type', 'passport_expiry')->count());
        // the menu badge counts the visa alert only
        $this->assertSame(1, NotificationHelper::getTotalNotificationCount());
    }

    public function test_a_changed_document_date_is_a_new_alert_and_an_outdated_cancel_is_removed(): void
    {
        $e = $this->employee(['passportExpiryDate' => now()->addDays(20)->toDateString()]);
        Artisan::call('app:check-expiries');
        $this->alert($e, 'passport_expiry')->update(['status' => 'cancelled']);

        // passport renewed with a new date still inside the window → a new alert
        $e->update(['passportExpiryDate' => now()->addDays(40)->toDateString()]);
        $n = $this->alert($e, 'passport_expiry');
        $this->assertSame('unread', $n->status);
        $this->assertSame(now()->addDays(40)->toDateString(), $n->due_date->toDateString());

        // cancelled again, then the date moves far away → the stale cancelled item is removed
        $n->update(['status' => 'cancelled']);
        $e->update(['passportExpiryDate' => now()->addYears(5)->toDateString()]);
        Artisan::call('app:check-expiries');
        $this->assertNull($this->alert($e, 'passport_expiry'));
    }

    public function test_bulk_cancel_touches_only_the_open_tab_and_skips_others(): void
    {
        $soon = now()->addDays(10)->toDateString();
        $a = $this->employee(['visaExpiryDate' => $soon, 'passportExpiryDate' => $soon]);
        $b = $this->employee(['visaExpiryDate' => $soon]);
        $c = $this->employee(['ninetyDayReportDate' => $soon]); // no visa alert
        Artisan::call('app:check-expiries');

        $this->postJson(route('notifications.bulk-cancel'), ['type' => 'visa_expiry', 'employee_ids' => [$a->id, $b->id, $c->id]])
            ->assertOk()->assertJson(['success' => true, 'count' => 2]);

        $this->assertSame('cancelled', $this->alert($a, 'visa_expiry')->status);
        $this->assertNotNull($this->alert($a, 'visa_expiry')->cancelled_at);
        $this->assertSame('cancelled', $this->alert($b, 'visa_expiry')->status);
        $this->assertSame('unread', $this->alert($a, 'passport_expiry')->status);
        $this->assertSame('unread', $this->alert($c, 'ninety_day_report')->status);
        $this->assertSame(2, NotificationHelper::getTotalNotificationCount());

        // and they stay cancelled on the next check
        Artisan::call('app:check-expiries');
        $this->assertSame(2, Notification::where('status', 'cancelled')->count());

        $this->postJson(route('notifications.bulk-cancel'), ['type' => 'cancelled', 'employee_ids' => [$a->id]])->assertStatus(422);

        $html = $this->get(route('notifications.index', ['active_tab' => 'visa_expiry']))->assertOk()->getContent();
        $this->assertStringContainsString('id="notification-bulk-cancel-btn"', $html);
        // cancelled items are listed in the Cancelled Items tab only
        $this->assertMatchesRegularExpression('/id="cancelled-tab"[^>]*>\s*[^<]*<span class="badge[^"]*">2<\/span>/u', $html);
    }
}
