<?php

namespace Tests\Feature;

use App\Console\Commands\AiHubWatch;
use App\Http\Controllers\AiHubController;
use App\Models\AiDocJob;
use App\Models\AiRequest;
use App\Models\PushToken;
use App\Models\User;
use App\Services\ExpoPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-10 — เครื่อง AI ในออฟฟิศไม่มารับงานที่รออยู่ → แจ้ง Super Admin ทางแอปมือถือ ครั้งเดียว แล้วแจ้งเมื่อกลับมา */
class AiHubWatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ai_hub.key' => str_repeat('k', 40)]);
        Role::findOrCreate('super-admin');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super-admin');
        PushToken::create(['user_id' => $this->admin->id, 'token' => 'ExponentPushToken[aaaaaaaaaaaaaaaaaaaaaa]', 'platform' => 'android']);
        Http::fake([ExpoPushService::URL => Http::response(['data' => [['status' => 'ok', 'id' => 'x']]])]);
        Cache::flush();
    }

    private function pushes(): int
    {
        return count(Http::recorded());
    }

    public function test_alerts_once_when_work_waits_and_again_when_the_computer_is_back(): void
    {
        $r = AiRequest::create(['user_id' => $this->admin->id, 'message' => 'สวัสดี', 'status' => 'queued']);
        $r->forceFill(['created_at' => now()->subMinutes(8)])->save();

        $this->artisan('app:ai-hub-watch')->assertSuccessful();
        $this->assertSame(1, $this->pushes(), 'first alert');
        $this->assertSame(['chat'], Cache::get(AiHubWatch::STATE_KEY)['parts']);

        $this->artisan('app:ai-hub-watch')->assertSuccessful();
        $this->assertSame(1, $this->pushes(), 'no repeat while still down');

        Cache::put(AiHubController::SEEN_CHAT_KEY, now()->timestamp, 120);   // ตัวตอบแชทกลับมารับงาน
        $r->update(['status' => 'done']);
        $this->artisan('app:ai-hub-watch')->assertSuccessful();
        $this->assertSame(2, $this->pushes(), 'back-online message');
        $this->assertNull(Cache::get(AiHubWatch::STATE_KEY));
    }

    public function test_quiet_when_nothing_waits_or_the_part_is_online_or_no_key(): void
    {
        $this->artisan('app:ai-hub-watch')->assertSuccessful();               // ไม่มีงานรอ (เช่น ปิดเครื่องตอนกลางคืน)
        $this->assertSame(0, $this->pushes());

        $job = AiDocJob::create(['user_id' => $this->admin->id, 'status' => 'queued', 'inputs' => []]);
        $job->forceFill(['created_at' => now()->subMinutes(2)])->save();
        $this->artisan('app:ai-hub-watch')->assertSuccessful();               // เพิ่งรอ 2 นาที
        $this->assertSame(0, $this->pushes());

        $job->forceFill(['created_at' => now()->subMinutes(9)])->save();
        Cache::put(AiHubController::SEEN_DOCS_KEY, now()->timestamp, 120);   // ตัวอ่านเอกสารยังรับงานอยู่ (แค่งานยาว)
        $this->artisan('app:ai-hub-watch')->assertSuccessful();
        $this->assertSame(0, $this->pushes());

        Cache::forget(AiHubController::SEEN_DOCS_KEY);
        config(['services.ai_hub.key' => null]);                              // ไม่ได้เปิดใช้เครื่อง AI
        $this->artisan('app:ai-hub-watch')->assertSuccessful();
        $this->assertSame(0, $this->pushes());
    }
}
