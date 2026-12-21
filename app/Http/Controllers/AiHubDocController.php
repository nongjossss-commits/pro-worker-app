<?php

namespace App\Http\Controllers;

use App\Models\AiDocJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ผู้ช่วย AI — สร้างลูกจ้างจากเอกสาร: ประตูของเครื่อง AI ในออฟฟิศ (routes/ai-hub.php, middleware ai.hub)
 * เครื่อง AI มารับงาน → ดาวน์โหลดไฟล์ที่พนักงานอัปโหลด → อ่านในเครื่อง → ส่งภาพครอป/หน้าเอกสารและผลกลับ
 * ทำได้เฉพาะงานที่กำลังทำอยู่ (status working) · ไม่มีการสร้าง/แก้ลูกจ้างจากประตูนี้
 */
class AiHubDocController extends Controller
{
    public function claim(): JsonResponse
    {
        Cache::put(AiHubController::ONLINE_CACHE_KEY, now()->timestamp, 120);
        Cache::put(AiHubController::SEEN_DOCS_KEY, now()->timestamp, 120);

        AiDocJob::where('status', 'working')
            ->where('claimed_at', '<', now()->subMinutes(AiDocJob::WORK_TIMEOUT_MINUTES))
            ->update(['status' => 'failed', 'error' => 'เครื่อง AI อ่านเอกสารไม่ทันเวลา ลองส่งใหม่อีกครั้ง', 'finished_at' => now()]);

        for ($try = 0; $try < 3; $try++) {
            $next = AiDocJob::where('status', 'queued')->orderBy('id')->first();
            if (! $next) {
                return response()->json(['job' => null]);
            }
            if (AiDocJob::where('id', $next->id)->where('status', 'queued')->update(['status' => 'working', 'claimed_at' => now()])) {
                $next->refresh();

                return response()->json(['job' => [
                    'id' => $next->id,
                    'files' => collect($next->inputs ?? [])->values()->map(fn ($f, $i) => ['n' => $i, 'name' => $f['name'], 'size' => $f['size'] ?? null])->all(),
                    // บทเรียนจากคน (ล่าสุดก่อน — ถ้าลายนิ้วมือซ้ำ ใช้ของใหม่สุด)
                    'lessons' => \App\Models\AiDocLesson::latest('id')->limit(\App\Models\AiDocLesson::SEND_LIMIT)->get(['sig', 'slot', 'ai_type', 'words'])->toArray(),   // + ai_type, words (2026-12-21)
                    // บทเรียนช่องข้อมูลจากคน (2026-12-10): ช่องไหนอยู่หลังคำไหนในเอกสารแบบไหน (ไม่มีค่าจริงของลูกจ้าง)
                    'field_lessons' => \App\Models\AiFieldLesson::latest('id')->limit(\App\Models\AiFieldLesson::SEND_LIMIT)->get(['field', 'doc_type', 'before', 'shape'])->toArray(),
                ]]);
            }
        }

        return response()->json(['job' => null]);
    }

    public function input(AiDocJob $job, int $n)
    {
        $this->mustBeWorking($job);
        $f = ($job->inputs ?? [])[$n] ?? null;
        abort_unless($f && Storage::disk(AiDocJob::DISK)->exists($f['path']), 404);

        return Storage::disk(AiDocJob::DISK)->download($f['path'], $f['name']);
    }

    /** ภาพผลลัพธ์ทีละไฟล์ (body = ไฟล์ดิบ, ?path=pages/x.jpg หรือ crops/x.png) */
    public function output(Request $request, AiDocJob $job): JsonResponse
    {
        $this->mustBeWorking($job);
        $path = (string) $request->query('path');
        abort_unless(preg_match('#^(pages|crops)/[A-Za-z0-9_.\-]{1,150}\.(jpg|jpeg|png)$#', $path) && ! str_contains($path, '..'), 422);
        $body = $request->getContent();
        abort_if(strlen($body) === 0 || strlen($body) > 20 * 1024 * 1024, 422);
        abort_unless(in_array(substr($body, 0, 4), ["\xFF\xD8\xFF\xE0", "\xFF\xD8\xFF\xE1", "\xFF\xD8\xFF\xDB", "\x89PNG"], true) || str_starts_with($body, "\xFF\xD8"), 422);
        Storage::disk(AiDocJob::DISK)->put($job->dir('out/'.$path), $body);

        return response()->json(['ok' => true]);
    }

    public function result(Request $request, AiDocJob $job): JsonResponse
    {
        $this->mustBeWorking($job);
        $data = $request->validate(['result' => 'required|array', 'result.files' => 'required|array']);
        $job->update(['status' => 'done', 'result' => $data['result'], 'finished_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function fail(Request $request, AiDocJob $job): JsonResponse
    {
        $this->mustBeWorking($job);
        $job->update([
            'status' => 'failed',
            'error' => Str::limit((string) $request->input('error', 'เครื่อง AI อ่านเอกสารไม่สำเร็จ'), 480),
            'finished_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    private function mustBeWorking(AiDocJob $job): void
    {
        abort_unless($job->status === 'working' && $job->claimed_at && $job->claimed_at->gt(now()->subMinutes(AiDocJob::WORK_TIMEOUT_MINUTES)), 409, 'งานนี้ไม่ได้อยู่ระหว่างทำ');
    }
}
