<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-11-27 — Notifications: Cancel no longer reloads the page. Asked as JSON,
 * the server cancels and sends the item back rendered as cancelled (card or
 * table row) for the page to move into "Cancelled Items"; a plain form post
 * still redirects as before.
 */
class NotificationCancelInPlaceTest extends TestCase
{
    use RefreshDatabase;

    private function notice(string $title = 'นาย'): Notification
    {
        Role::findOrCreate('super-admin');
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $this->actingAs($u);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);

        return Notification::create([
            'employee_id' => Employee::factory()->create(['employeeTitleTh' => $title])->id,
            'type' => 'visa_expiry', 'message' => 'Visa expiring', 'status' => 'pending',
            'due_date' => now()->addDays(20)->toDateString(), 'days_remaining' => 20,
        ]);
    }

    public function test_cancel_as_json_returns_the_cancelled_card(): void
    {
        $n = $this->notice();
        $res = $this->postJson(route('notifications.cancel', $n))->assertOk()->assertJson(['success' => true, 'gender' => 'male']);
        $this->assertSame('cancelled', $n->fresh()->status);
        $html = $res->json('html');
        $this->assertStringContainsString('id="notification-item-' . $n->id . '"', $html);
        $this->assertStringContainsString(route('notifications.restore', $n->id), $html, 'shown with the Restore button of the Cancelled tab');
        $this->assertStringNotContainsString('cancelNotificationModal', $html);

        $row = $this->postJson(route('notifications.cancel', $n) . '?view=table')->json('html');
        $this->assertStringStartsWith('<tr id="notification-row-' . $n->id . '"', trim(preg_replace('/^\s*(<!--.*?-->|{{--.*?--}})\s*/s', '', $row)));
    }

    public function test_plain_post_still_redirects_and_page_has_the_in_place_script(): void
    {
        $n = $this->notice('นางสาว');
        $this->post(route('notifications.cancel', $n))->assertRedirect();
        $this->assertSame('cancelled', $n->fresh()->status);

        $html = $this->get(route('notifications.index'))->assertOk()->getContent();
        $this->assertStringContainsString("modalEl.addEventListener('show.bs.modal'", $html);
        $this->assertStringContainsString('class="notif-count-total"', $html);
    }
}
