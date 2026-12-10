<?php

namespace Tests\Feature\Api;

use App\Models\ChatGroup;
use App\Models\ChatMessage;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\Notification;
use App\Models\PushToken;
use App\Models\User;
use App\Services\ContractStatusService;
use App\Services\ExpoPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Mobile app push notifications (Expo push service is faked — nothing leaves the test). */
class PushNotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private const T1 = 'ExponentPushToken[aaaaaaaaaaaaaaaaaaaaaa]';
    private const T2 = 'ExponentPushToken[bbbbbbbbbbbbbbbbbbbbbb]';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();   // run the "after the response" push right away
        foreach (['view-notifications', 'use-chat'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['super-admin', 'admin', 'staff', 'caretaker', 'employer', 'labor-team'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('staff', 'web')->givePermissionTo(['view-notifications', 'use-chat']);
        $this->fakeExpo(['status' => 'ok', 'id' => 'x']);
    }

    /** Fresh fake each time (Laravel keeps the first fake that matches a URL). */
    private function fakeExpo(array|\Closure $ticket): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake($ticket instanceof \Closure ? $ticket : [ExpoPushService::URL => Http::response(['data' => [$ticket]])]);
    }

    private function user(string $role = 'staff', array $attrs = []): User
    {
        $u = User::factory()->create(array_merge(['password' => bcrypt('pw-123456'), 'status' => 'active'], $attrs));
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

    public function test_register_moves_token_to_latest_user_and_can_be_removed(): void
    {
        $a = $this->user();
        $b = $this->user();

        $this->postJson('/api/v1/push-tokens', ['token' => self::T1, 'platform' => 'android'], $this->headers($a))->assertOk();
        $this->assertSame($a->id, PushToken::where('token', self::T1)->value('user_id'));

        // Same phone, someone else signs in → the phone now belongs to them only.
        $hb = $this->headers($b);
        $this->postJson('/api/v1/push-tokens', ['token' => self::T1, 'platform' => 'android'], $hb)->assertOk();
        $this->assertSame(1, PushToken::count());
        $this->assertSame($b->id, PushToken::where('token', self::T1)->value('user_id'));

        $this->postJson('/api/v1/push-tokens', ['token' => 'not-a-token'], $hb)->assertStatus(422);

        // Allowed in read-only mode too (not business data).
        Cache::put(ContractStatusService::CACHE_KEY, ['mode' => ContractStatusService::MODE_READ_ONLY, 'effective_end' => '2026-01-01'], 600);
        $this->deleteJson('/api/v1/push-tokens', ['token' => self::T1], $hb)->assertOk();
        $this->assertSame(0, PushToken::count());
    }

    public function test_direct_chat_message_pushes_to_receiver_only(): void
    {
        $sender = $this->user('staff', ['name' => 'วิภา']);
        $receiver = $this->user('staff', ['locale' => 'th']);
        PushToken::create(['user_id' => $receiver->id, 'token' => self::T1]);
        PushToken::create(['user_id' => $sender->id, 'token' => self::T2]);

        ChatMessage::create(['sender_id' => $sender->id, 'receiver_id' => $receiver->id, 'message' => 'พรุ่งนี้ส่งเอกสารนะ']);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $r) use ($sender) {
            $m = $r->data()[0];

            return count($r->data()) === 1 && $m['to'] === self::T1
                && $m['title'] === 'ข้อความใหม่จาก วิภา' && $m['body'] === 'พรุ่งนี้ส่งเอกสารนะ'
                && $m['data']['kind'] === 'chat' && $m['data']['chat_id'] === $sender->id && $m['data']['chat_type'] === 'user';
        });
        $this->assertNotNull(PushToken::where('token', self::T1)->value('last_sent_at'));
    }

    public function test_group_pushes_members_and_community_only_mentions(): void
    {
        $sender = $this->user();
        $member = $this->user();
        $outsider = $this->user();
        foreach ([[$member, self::T1], [$outsider, self::T2]] as [$u, $t]) {
            PushToken::create(['user_id' => $u->id, 'token' => $t]);
        }
        $group = ChatGroup::create(['name' => 'ทีมเอกสาร', 'type' => 'private_group', 'created_by' => $sender->id]);
        $group->members()->attach([$sender->id, $member->id]);

        ChatMessage::create(['sender_id' => $sender->id, 'chat_group_id' => $group->id, 'message' => '']);
        Http::assertSent(fn (HttpRequest $r) => count($r->data()) === 1 && $r->data()[0]['to'] === self::T1
            && $r->data()[0]['body'] === 'Sent a file' && $r->data()[0]['data']['chat_type'] === 'group');

        // Community chat (also where the daily report is posted): no push unless @mentioned.
        $community = ChatGroup::create(['name' => 'Community', 'type' => 'community', 'created_by' => $sender->id]);
        ChatMessage::create(['sender_id' => $sender->id, 'chat_group_id' => $community->id, 'message' => 'รายงานประจำวัน']);
        Http::assertSentCount(1);
        ChatMessage::create(['sender_id' => $sender->id, 'chat_group_id' => $community->id, 'message' => '@คุณ ดูหน่อย', 'mentions' => [$outsider->id]]);
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $r) => $r->data()[0]['to'] === self::T2);
    }

    public function test_uninstalled_phone_is_forgotten_and_a_failed_push_never_breaks_saving(): void
    {
        $sender = $this->user();
        $receiver = $this->user();
        PushToken::create(['user_id' => $receiver->id, 'token' => self::T1]);

        $this->fakeExpo(['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]);
        ChatMessage::create(['sender_id' => $sender->id, 'receiver_id' => $receiver->id, 'message' => 'hi']);
        $this->assertSame(0, PushToken::count());

        PushToken::create(['user_id' => $receiver->id, 'token' => self::T2]);
        $this->fakeExpo(fn () => throw new \RuntimeException('network down'));
        $msg = ChatMessage::create(['sender_id' => $sender->id, 'receiver_id' => $receiver->id, 'message' => 'still saved']);
        $this->assertDatabaseHas('chat_messages', ['id' => $msg->id]);
        $this->assertSame(1, PushToken::count());   // a network error does not forget the phone

        // Kill switch.
        config(['services.expo_push.enabled' => false]);
        $this->fakeExpo(['status' => 'ok']);
        ChatMessage::create(['sender_id' => $sender->id, 'receiver_id' => $receiver->id, 'message' => 'off']);
        Http::assertNothingSent();
    }

    public function test_morning_digest_counts_like_the_users_notifications_screen(): void
    {
        $er = Employer::factory()->create();
        $emp = Employee::factory()->create(['employer_id' => $er->id]);
        Notification::create(['type' => 'passport_expiry', 'employee_id' => $emp->id, 'message' => 'x', 'due_date' => now()->addDays(10)]);
        Notification::create(['type' => 'passport_expiry', 'employee_id' => $emp->id, 'message' => 'y', 'due_date' => now()->addDays(20)]);

        $staff = $this->user('staff', ['locale' => 'en']);
        $noRight = $this->user('caretaker');           // no view-notifications
        $labor = $this->user('labor-team');            // Labor-only account
        PushToken::create(['user_id' => $staff->id, 'token' => self::T1]);
        PushToken::create(['user_id' => $noRight->id, 'token' => self::T2]);
        PushToken::create(['user_id' => $labor->id, 'token' => 'ExponentPushToken[cccccccccccccccccccccc]']);

        $this->artisan('app:push-expiry-digest')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => count($r->data()) === 1 && $r->data()[0]['to'] === self::T1
            && $r->data()[0]['title'] === 'Expiring documents' && str_starts_with($r->data()[0]['body'], '2 items to check')
            && $r->data()[0]['data']['kind'] === 'notifications');
    }
}
