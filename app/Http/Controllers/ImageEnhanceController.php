<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageEnhanceController extends Controller
{
    public function enhance(Request $request)
    {
        $request->validate([
            'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:10240',
            'mode' => 'nullable|in:auto,face,general',
            'upscale' => 'nullable|in:2,4',
        ]);

        $mode = $request->input('mode', 'auto');
        $upscale = $request->input('upscale', 2);

        // Save uploaded file temporarily
        $file = $request->file('image');
        $inputName = 'enhance_input_' . Str::random(10) . '.' . $file->getClientOriginalExtension();
        $inputPath = $file->storeAs('temp', $inputName, 'public');
        $inputFull = Storage::disk('public')->path($inputPath);

        // Output path
        $outputName = 'enhance_output_' . Str::random(10) . '.jpg';
        $outputPath = 'temp/' . $outputName;
        $outputFull = Storage::disk('public')->path($outputPath);

        // Allow long execution for AI processing (CPU can take 2-5 minutes)
        set_time_limit(600);
        ini_set('max_execution_time', '600');

        // Resize input if too large (max 800px on longest side for CPU speed)
        $this->resizeIfNeeded($inputFull, 800);

        // Find Python executable
        $python = $this->findPython();
        if (!$python) {
            Storage::disk('public')->delete($inputPath);
            return response()->json([
                'success' => false,
                'message' => 'Python not found. Please install Python 3.8+.'
            ], 500);
        }

        // Run enhancement script
        $scriptPath = base_path('scripts/enhance_image.py');
        $command = sprintf(
            '%s %s %s %s --mode %s --upscale %d 2>&1',
            escapeshellarg($python),
            escapeshellarg($scriptPath),
            escapeshellarg($inputFull),
            escapeshellarg($outputFull),
            escapeshellarg($mode),
            (int) $upscale
        );

        $startTime = microtime(true);
        exec($command, $output, $returnCode);
        $elapsed = round(microtime(true) - $startTime, 1);

        // Clean up input
        Storage::disk('public')->delete($inputPath);

        if ($returnCode !== 0 || !file_exists($outputFull)) {
            // Clean up output if exists
            if (file_exists($outputFull)) unlink($outputFull);

            $errorMsg = implode("\n", $output);
            // The full Python traceback (server paths etc.) goes to the log,
            // not to the user's screen.
            \Illuminate\Support\Facades\Log::error('Image enhance failed: ' . $errorMsg);

            if (preg_match("/No module named '?([\\w.]+)/", $errorMsg, $m)) {
                return response()->json([
                    'success' => false,
                    'message' => __('The AI sharpening component is not installed on this server yet (missing Python library: :module). Please ask the system administrator to install it — see SETUP_PYTHON.md.', ['module' => $m[1]]),
                ], 500);
            }

            $lines = array_values(array_filter(array_map('trim', $output)));

            return response()->json([
                'success' => false,
                'message' => __('Enhancement failed.'),
                'details' => $lines ? end($lines) : '',
            ], 500);
        }

        // Read result and return as base64
        $resultData = file_get_contents($outputFull);
        $base64 = 'data:image/jpeg;base64,' . base64_encode($resultData);

        // Clean up output
        Storage::disk('public')->delete($outputPath);

        return response()->json([
            'success' => true,
            'image' => $base64,
            'time' => $elapsed . 's',
            'log' => implode("\n", $output),
        ]);
    }

    /**
     * ส่งรูปให้การ์ดจอของเครื่อง AI ในออฟฟิศ (AI Team Hub) ทำ — 2026-12-10
     * เครื่อง AI ไม่ออนไลน์ → ตอบ queued=false ให้หน้าเว็บกลับไปใช้วิธีเดิม (enhance)
     */
    public function queue(Request $request)
    {
        $request->validate([
            'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:10240',
            'upscale' => 'nullable|in:2,4',
            'task' => 'nullable|in:'.implode(',', \App\Models\AiImageJob::TASKS),
            'options' => 'nullable|json|max:500',
        ]);
        if (! self::hubReady()) {
            return response()->json(['success' => true, 'queued' => false]);
        }
        $job = \App\Models\AiImageJob::create([
            'user_id' => $request->user()?->id,
            'status' => 'uploading',
            'task' => $request->input('task', 'enhance'),
            'upscale' => (int) $request->input('upscale', 2),
            'options' => self::cleanOptions(json_decode((string) $request->input('options', '{}'), true)),
        ]);
        $disk = Storage::disk(\App\Models\AiImageJob::DISK);
        $disk->put($job->dir('in.jpg'), file_get_contents($request->file('image')->getRealPath()));
        $full = $disk->path($job->dir('in.jpg'));
        $this->resizeIfNeeded($full, $job->maxSide(), true);
        $job->update(['status' => 'queued']);

        return response()->json(['success' => true, 'queued' => true, 'id' => $job->id,
            'status_url' => route('api.image-enhance.status', $job), 'wait' => \App\Models\AiImageJob::QUEUE_WAIT_SECONDS]);
    }

    /** หน้าเว็บถามผลทุก 1-2 วินาที · เสร็จ = ส่งรูปกลับ (base64) แล้วลบไฟล์ทิ้ง */
    public function status(Request $request, \App\Models\AiImageJob $job)
    {
        abort_unless((int) $job->user_id === (int) $request->user()->id, 403);
        if ($job->status === 'done') {
            $disk = Storage::disk(\App\Models\AiImageJob::DISK);
            if (! $disk->exists($job->dir('out.jpg'))) {
                return response()->json(['status' => 'failed', 'message' => __('Enhancement failed.')]);
            }
            $bytes = $disk->get($job->dir('out.jpg'));
            $image = 'data:'.(\App\Models\AiImageJob::mimeOf($bytes) ?? 'image/jpeg').';base64,'.base64_encode($bytes);
            $job->removeFiles();
            $job->update(['status' => 'delivered']);

            return response()->json(['status' => 'done', 'image' => $image, 'device' => $job->device, 'task' => $job->task, 'info' => $job->info,
                'time' => $job->claimed_at && $job->finished_at ? $job->claimed_at->diffInSeconds($job->finished_at).'s' : null]);
        }
        if ($job->status === 'queued' && $job->created_at->lt(now()->subSeconds(\App\Models\AiImageJob::QUEUE_WAIT_SECONDS))) {
            $job->update(['status' => 'cancelled', 'error' => 'no hub']);
            $job->removeFiles();

            return response()->json(['status' => 'timeout']);
        }
        if (in_array($job->status, ['failed', 'cancelled', 'delivered'], true)) {
            $job->removeFiles();

            return response()->json(['status' => $job->status, 'message' => $job->error ?: __('Enhancement failed.')]);
        }
        $ahead = $job->status === 'queued' ? \App\Models\AiImageJob::where('status', 'queued')->where('id', '<', $job->id)->count() : 0;

        return response()->json(['status' => $job->status, 'ahead' => $ahead, 'busy_docs' => self::docsBusy()]);
    }

    /** ผู้ใช้กดยกเลิก → เอาออกจากคิว (ถ้าเครื่องรับไปแล้ว ผลที่ได้จะไม่ถูกใช้) */
    public function cancel(Request $request, \App\Models\AiImageJob $job)
    {
        abort_unless((int) $job->user_id === (int) $request->user()->id, 403);
        if (in_array($job->status, ['queued', 'uploading', 'working', 'done'], true)) {
            $job->update(['status' => 'cancelled', 'error' => 'cancelled by user']);
        }
        $job->removeFiles();

        return response()->json(['ok' => true]);
    }

    /** ตัวเลือกที่เครื่อง AI รับได้ (กันค่าแปลกๆ ไปถึงเครื่อง): สีพื้นหลัง · สัดส่วนรูป (กว้าง/สูง) */
    private static function cleanOptions($o): array
    {
        $o = is_array($o) ? $o : [];
        $out = [];
        if (in_array($o['bg'] ?? null, ['white', 'blue'], true)) {
            $out['bg'] = $o['bg'];
        }
        if (in_array($o['body'] ?? null, ['fill', 'none'], true)) {
            $out['body'] = $o['body'];                       // fill = ตัวขาด → AI วาดช่วงตัวต่อ (2026-12-16)
        }
        if (in_array($o['outfit'] ?? null, ['keep', 'shirt', 'suit'], true)) {
            $out['outfit'] = $o['outfit'];                   // shirt/suit = AI วาดชุดใหม่ใต้คอ
        }
        if (in_array($o['gender'] ?? null, ['male', 'female'], true)) {
            $out['gender'] = $o['gender'];                   // บอก AI ว่าเป็นผู้หญิง/ผู้ชาย ไม่ต้องเดา (เช่น ผู้หญิงรวบผม) 2026-12-16
        }
        if (is_numeric($o['ratio'] ?? null) && $o['ratio'] >= 0.5 && $o['ratio'] <= 1.5) {
            $out['ratio'] = round((float) $o['ratio'], 4);
        }

        return $out;
    }

    /** เครื่อง AI ในออฟฟิศพร้อมรับงานรูปไหม: เพิ่งมารับงานรูป หรือกำลังอ่านเอกสารชุดอื่นอยู่ (ว่างแล้วจะมารับต่อ) */
    public static function hubReady(): bool
    {
        if (! config('services.ai_hub.key')) {
            return false;
        }

        return \Illuminate\Support\Facades\Cache::has(AiHubImageController::SEEN_KEY) || self::docsBusy();
    }

    private static function docsBusy(): bool
    {
        return \App\Models\AiDocJob::where('status', 'working')->where('claimed_at', '>', now()->subMinutes(10))->exists();
    }

    private function findPython(): ?string
    {
        // Try common Python paths
        $candidates = ['python', 'python3', 'py'];

        // Windows-specific paths
        if (PHP_OS_FAMILY === 'Windows') {
            $candidates = array_merge($candidates, [
                getenv('LOCALAPPDATA') . '\\Programs\\Python\\Python310\\python.exe',
                getenv('LOCALAPPDATA') . '\\Programs\\Python\\Python311\\python.exe',
                getenv('LOCALAPPDATA') . '\\Programs\\Python\\Python312\\python.exe',
                'C:\\Python310\\python.exe',
                'C:\\Python311\\python.exe',
            ]);
        }

        foreach ($candidates as $cmd) {
            $check = PHP_OS_FAMILY === 'Windows'
                ? "where " . escapeshellarg($cmd) . " 2>NUL"
                : "which " . escapeshellarg($cmd) . " 2>/dev/null";

            exec($check, $out, $code);

            if ($code === 0) {
                // Verify it's Python 3
                exec(escapeshellarg($cmd) . " --version 2>&1", $verOut, $verCode);
                if ($verCode === 0 && isset($verOut[0]) && str_contains($verOut[0], 'Python 3')) {
                    return $cmd;
                }
            }
            $out = [];
        }

        return null;
    }

    private function resizeIfNeeded(string $filePath, int $maxSide, bool $alwaysJpeg = false): void
    {
        $info = getimagesize($filePath);
        if (!$info) return;

        [$w, $h] = $info;
        if ($w <= $maxSide && $h <= $maxSide && (! $alwaysJpeg || $info[2] === IMAGETYPE_JPEG)) return;

        $scale = min(1, $maxSide / max($w, $h));
        $newW = (int) round($w * $scale);
        $newH = (int) round($h * $scale);

        $src = match ($info[2]) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($filePath),
            IMAGETYPE_PNG => imagecreatefrompng($filePath),
            IMAGETYPE_WEBP => imagecreatefromwebp($filePath),
            default => null,
        };

        if (!$src) return;

        $dst = imagecreatetruecolor($newW, $newH);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
        imagejpeg($dst, $filePath, 95);
        imagedestroy($src);
        imagedestroy($dst);
    }
}
