<?php

namespace App\Http\Controllers;

use App\Models\AiImageJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ปุ่ม AI Enhance รูปพนักงาน (2026-12-10): ประตูของเครื่อง AI ในออฟฟิศ (routes/ai-hub.php, middleware ai.hub)
 * เครื่อง AI รับงาน → ดาวน์โหลดรูป → ทำให้ชัดด้วยการ์ดจอ → ส่งรูปกลับ · ประตูนี้แตะได้แค่ไฟล์รูปของงานที่กำลังทำ
 */
class AiHubImageController extends Controller
{
    public function claim(): JsonResponse
    {
        Cache::put(AiHubController::ONLINE_CACHE_KEY, now()->timestamp, 120);
        Cache::put(self::SEEN_KEY, now()->timestamp, 120);

        AiImageJob::where('status', 'working')
            ->where('claimed_at', '<', now()->subMinutes(AiImageJob::WORK_TIMEOUT_MINUTES))
            ->update(['status' => 'failed', 'error' => 'เครื่อง AI ทำรูปไม่ทันเวลา', 'finished_at' => now()]);
        if (random_int(1, 50) === 1) {
            AiImageJob::prune();
        }

        for ($try = 0; $try < 3; $try++) {
            $next = AiImageJob::where('status', 'queued')->orderBy('id')->first();
            if (! $next) {
                return response()->json(['job' => null]);
            }
            if (AiImageJob::where('id', $next->id)->where('status', 'queued')->update(['status' => 'working', 'claimed_at' => now()])) {
                return response()->json(['job' => ['id' => $next->id, 'task' => $next->task ?: 'enhance', 'upscale' => $next->upscale, 'options' => $next->options ?: (object) []]]);
            }
        }

        return response()->json(['job' => null]);
    }

    /** เครื่อง AI ที่รับงานรูปเห็นล่าสุดเมื่อไร (ใช้ตัดสินว่าจะส่งงานให้หรือใช้วิธีเดิม) */
    public const SEEN_KEY = 'ai_hub_seen_images';

    public function input(AiImageJob $job)
    {
        $this->mustBeWorking($job);
        abort_unless(Storage::disk(AiImageJob::DISK)->exists($job->dir('in.jpg')), 404);

        return Storage::disk(AiImageJob::DISK)->download($job->dir('in.jpg'), 'in.jpg');
    }

    /** body = ไฟล์ JPEG/PNG ดิบ · ?device=ชื่อการ์ดจอ · ?info=JSON สั้นๆ (เช่น รูปมีแต่หัว) */
    public function result(Request $request, AiImageJob $job): JsonResponse
    {
        $this->mustBeWorking($job);
        $body = $request->getContent();
        abort_if(strlen($body) < 100 || strlen($body) > 20 * 1024 * 1024 || ! AiImageJob::mimeOf($body), 422);
        Storage::disk(AiImageJob::DISK)->put($job->dir('out.jpg'), $body);
        $info = json_decode(mb_substr((string) $request->query('info', ''), 0, 1000), true);
        $job->update(['status' => 'done', 'device' => Str::limit((string) $request->query('device'), 110), 'finished_at' => now(),
            'info' => is_array($info) ? array_intersect_key($info, array_flip(['faces', 'missing_body', 'tilt', 'size', 'ai_painted', 'outfit', 'engine', 'gender', 'face_real'])) : null]);

        return response()->json(['ok' => true]);
    }

    public function fail(Request $request, AiImageJob $job): JsonResponse
    {
        $this->mustBeWorking($job);
        $job->update(['status' => 'failed', 'error' => Str::limit((string) $request->input('error', 'ทำรูปไม่สำเร็จ'), 480), 'finished_at' => now()]);

        return response()->json(['ok' => true]);
    }

    private function mustBeWorking(AiImageJob $job): void
    {
        abort_unless($job->status === 'working' && $job->claimed_at && $job->claimed_at->gt(now()->subMinutes(AiImageJob::WORK_TIMEOUT_MINUTES)), 409, 'งานนี้ไม่ได้อยู่ระหว่างทำ');
    }
}
