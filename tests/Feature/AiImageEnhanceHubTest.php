<?php

namespace Tests\Feature;

use App\Http\Controllers\AiHubImageController;
use App\Models\AiImageJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** 2026-12-10 — ปุ่ม AI Enhance รูปพนักงาน: ส่งให้การ์ดจอของเครื่อง AI ในออฟฟิศ · ไม่ออนไลน์ = ใช้วิธีเดิม */
class AiImageEnhanceHubTest extends TestCase
{
    use RefreshDatabase;

    private string $key = 'test-hub-key-0123456789abcdef0123456789';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.ai_hub.key' => $this->key]);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        Storage::fake('local');
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $this->user = $this->staff();
    }

    private function staff(): User
    {
        $u = User::factory()->create();
        $u->assignRole('staff');

        return $u;
    }

    private function photo(int $w = 1200, int $h = 900): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagejpeg($im);

        return UploadedFile::fake()->createWithContent('enhance.jpg', ob_get_clean());
    }

    private function jpeg(): string
    {
        $im = imagecreatetruecolor(80, 60);
        ob_start();
        imagejpeg($im);

        return ob_get_clean();
    }

    private function hub(string $method, string $uri)
    {
        return $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json($method, '/ai-hub'.$uri);
    }

    public function test_hub_offline_tells_page_to_use_old_method(): void
    {
        $this->actingAs($this->user)->post('/api/image-enhance/queue', ['image' => $this->photo()], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['queued' => false]);
        $this->assertSame(0, AiImageJob::count());
    }

    public function test_full_round_trip_through_hub(): void
    {
        Cache::put(AiHubImageController::SEEN_KEY, now()->timestamp, 120);
        $r = $this->actingAs($this->user)->post('/api/image-enhance/queue', ['image' => $this->photo()], ['Accept' => 'application/json'])
            ->assertOk()->assertJson(['queued' => true]);
        $job = AiImageJob::findOrFail($r->json('id'));
        $this->assertSame('queued', $job->status);
        [$w] = getimagesize(Storage::disk('local')->path($job->dir('in.jpg')));
        $this->assertSame(800, $w);                                   // ย่อเหลือ 800px ก่อนส่ง

        $this->actingAs($this->user)->getJson($r->json('status_url'))->assertJson(['status' => 'queued']);

        $this->hub('POST', '/image-jobs/claim')->assertJson(['job' => ['id' => $job->id, 'upscale' => 2]]);
        $this->hub('POST', '/image-jobs/claim')->assertJson(['job' => null]);
        $this->withHeaders(['X-AI-Hub-Key' => $this->key])->get("/ai-hub/image-jobs/{$job->id}/input")->assertOk();
        $this->actingAs($this->user)->getJson($r->json('status_url'))->assertJson(['status' => 'working']);

        $this->call('POST', "/ai-hub/image-jobs/{$job->id}/result?device=RTX", [], [], [],
            ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_X_AI_HUB_KEY' => $this->key, 'HTTP_ACCEPT' => 'application/json'], $this->jpeg())->assertOk();

        $done = $this->actingAs($this->user)->getJson($r->json('status_url'))->assertJson(['status' => 'done', 'device' => 'RTX']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $done->json('image'));
        $this->assertFalse(Storage::disk('local')->exists($job->dir()));   // ไม่เก็บรูปไว้บนเซิร์ฟเวอร์
        $this->assertSame('delivered', $job->fresh()->status);
    }

    public function test_other_user_cannot_read_job_and_hub_needs_key(): void
    {
        Cache::put(AiHubImageController::SEEN_KEY, now()->timestamp, 120);
        $r = $this->actingAs($this->user)->post('/api/image-enhance/queue', ['image' => $this->photo()], ['Accept' => 'application/json']);
        $this->actingAs($this->staff())->getJson($r->json('status_url'))->assertForbidden();
        $this->postJson('/ai-hub/image-jobs/claim')->assertStatus(404);
        $this->hub('GET', '/image-jobs/'.$r->json('id').'/input')->assertStatus(409);   // ยังไม่ได้รับงาน
    }

    public function test_cancel_and_queue_timeout(): void
    {
        Cache::put(AiHubImageController::SEEN_KEY, now()->timestamp, 120);
        $a = $this->actingAs($this->user)->post('/api/image-enhance/queue', ['image' => $this->photo(300, 300)], ['Accept' => 'application/json']);
        $this->actingAs($this->user)->deleteJson($a->json('status_url'))->assertOk();
        $this->hub('POST', '/image-jobs/claim')->assertJson(['job' => null]);

        $b = $this->actingAs($this->user)->post('/api/image-enhance/queue', ['image' => $this->photo(300, 300)], ['Accept' => 'application/json']);
        $this->travel(AiImageJob::QUEUE_WAIT_SECONDS + 5)->seconds();
        $this->actingAs($this->user)->getJson($b->json('status_url'))->assertJson(['status' => 'timeout']);
    }

    public function test_hub_failure_is_reported(): void
    {
        Cache::put(AiHubImageController::SEEN_KEY, now()->timestamp, 120);
        $r = $this->actingAs($this->user)->post('/api/image-enhance/queue', ['image' => $this->photo(300, 300)], ['Accept' => 'application/json']);
        $this->hub('POST', '/image-jobs/claim');
        $this->withHeaders(['X-AI-Hub-Key' => $this->key])->postJson('/ai-hub/image-jobs/'.$r->json('id').'/fail', ['error' => 'cuda oom'])->assertOk();
        $this->actingAs($this->user)->getJson($r->json('status_url'))->assertJson(['status' => 'failed', 'message' => 'cuda oom']);
    }

    /** 2026-12-16 — ตัดพื้นหลัง/จัดรูปติดบัตร: ส่ง task + ตัวเลือกที่กรองแล้ว · ผล PNG โปร่งใสกลับมาเป็น PNG */
    public function test_cutout_and_idphoto_tasks(): void
    {
        Cache::put(AiHubImageController::SEEN_KEY, now()->timestamp, 120);
        $r = $this->actingAs($this->user)->post('/api/image-enhance/queue', ['image' => $this->photo(2400, 1800), 'task' => 'idphoto',
            'options' => json_encode(['bg' => 'blue', 'ratio' => 0.8333, 'body' => 'fill', 'outfit' => 'suit', 'gender' => 'female', 'evil' => 'x'])], ['Accept' => 'application/json'])->assertOk();
        $job = AiImageJob::findOrFail($r->json('id'));
        $this->assertSame(['bg' => 'blue', 'body' => 'fill', 'outfit' => 'suit', 'gender' => 'female', 'ratio' => 0.8333], $job->options);
        [$w] = getimagesize(Storage::disk('local')->path($job->dir('in.jpg')));
        $this->assertSame(1600, $w);                                   // ตัด/จัดรูปใช้รูปใหญ่กว่าซ่อมหน้า
        $this->hub('POST', '/image-jobs/claim')->assertJson(['job' => ['id' => $job->id, 'task' => 'idphoto', 'options' => ['bg' => 'blue']]]);
        $this->call('POST', "/ai-hub/image-jobs/{$job->id}/result?".http_build_query(['device' => 'RTX', 'info' => json_encode(['missing_body' => false, 'ai_painted' => true, 'outfit' => 'suit', 'gender' => 'female', 'face_real' => true, 'secret' => 1])]), [], [], [],
            ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_X_AI_HUB_KEY' => $this->key, 'HTTP_ACCEPT' => 'application/json'], $this->jpeg())->assertOk();
        $this->actingAs($this->user)->getJson($r->json('status_url'))->assertJson(['status' => 'done', 'task' => 'idphoto', 'info' => ['ai_painted' => true, 'outfit' => 'suit', 'gender' => 'female', 'face_real' => true]])
            ->assertJsonMissingPath('info.secret');

        $c = $this->actingAs($this->user)->post('/api/image-enhance/queue', ['image' => $this->photo(300, 300), 'task' => 'cutout'], ['Accept' => 'application/json']);
        $this->hub('POST', '/image-jobs/claim')->assertJson(['job' => ['task' => 'cutout']]);
        $im = imagecreatetruecolor(40, 40);
        imagesavealpha($im, true);
        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        $this->call('POST', '/ai-hub/image-jobs/'.$c->json('id').'/result', [], [], [],
            ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_X_AI_HUB_KEY' => $this->key, 'HTTP_ACCEPT' => 'application/json'], $png)->assertOk();
        $this->assertStringStartsWith('data:image/png;base64,', $this->actingAs($this->user)->getJson($c->json('status_url'))->json('image'));

        $this->actingAs($this->user)->post('/api/image-enhance/queue', ['image' => $this->photo(300, 300), 'task' => 'paint'], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }
}
