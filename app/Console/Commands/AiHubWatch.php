<?php

namespace App\Console\Commands;

use App\Http\Controllers\AiHubController;
use App\Models\AiDocJob;
use App\Models\AiRequest;
use App\Models\User;
use App\Services\ExpoPushService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 2026-12-10 — เฝ้าเครื่อง AI ในออฟฟิศ: มีงานรอ (คำถามแชท / เอกสาร) เกิน 5 นาที แต่เครื่อง AI ไม่มารับงาน
 * → แจ้ง Super Admin ทางแอปมือถือ ครั้งเดียวต่อครั้งที่ดับ · กลับมาทำงานแล้ว → แจ้งอีกครั้ง
 * ไม่มีงานรอ = ไม่แจ้ง (ปิดเครื่องตอนกลางคืนได้ ไม่โดนปลุก)
 */
class AiHubWatch extends Command
{
    protected $signature = 'app:ai-hub-watch';

    protected $description = 'Alert super admins when the office AI computer stops taking queued work';

    public const STATE_KEY = 'ai_hub_watch_down';

    public const WAIT_MINUTES = 5;

    public function handle(ExpoPushService $push): int
    {
        if (! config('services.ai_hub.key')) {
            return self::SUCCESS;                                   // ไม่ได้เปิดใช้เครื่อง AI
        }
        $before = now()->subMinutes(self::WAIT_MINUTES);
        $parts = [
            'chat' => [! Cache::has(AiHubController::SEEN_CHAT_KEY), AiRequest::where('status', 'queued')->where('created_at', '<', $before)->count()],
            'docs' => [! Cache::has(AiHubController::SEEN_DOCS_KEY), AiDocJob::where('status', 'queued')->where('created_at', '<', $before)->count()],
        ];
        $down = collect($parts)->filter(fn ($p) => $p[0] && $p[1] > 0);
        $was = Cache::get(self::STATE_KEY);

        if ($down->isNotEmpty() && ! $was) {
            $waiting = $down->sum(fn ($p) => $p[1]);
            $what = $down->keys()->map(fn ($k) => $k === 'chat' ? __('chat questions') : __('documents to read'))->implode(', ');
            Cache::forever(self::STATE_KEY, ['since' => now()->toIso8601String(), 'parts' => $down->keys()->all()]);
            Log::warning('AI hub not taking work', ['parts' => $down->keys()->all(), 'waiting' => $waiting]);
            $this->notify($push, fn () => [
                'title' => __('The office AI computer is not answering'),
                'body' => __(':count items waiting (:what). Check that the AI computer is on and AI Team Hub is running.', ['count' => $waiting, 'what' => $what]),
                'data' => ['kind' => 'ai_hub_down'],
            ]);
            $this->warn("down: {$what} ({$waiting} waiting)");
        } elseif ($down->isEmpty() && $was) {
            $nowUp = collect($was['parts'] ?? [])->every(fn ($k) => Cache::has($k === 'chat' ? AiHubController::SEEN_CHAT_KEY : AiHubController::SEEN_DOCS_KEY));
            if ($nowUp) {
                Cache::forget(self::STATE_KEY);
                $this->notify($push, fn () => [
                    'title' => __('The office AI computer is working again'),
                    'body' => __('Waiting questions and documents are being handled now.'),
                    'data' => ['kind' => 'ai_hub_up'],
                ]);
                $this->info('up again');
            }
        }

        return self::SUCCESS;
    }

    private function notify(ExpoPushService $push, callable $build): void
    {
        if (! ExpoPushService::enabled()) {
            return;
        }
        $admins = User::role('super-admin')->get();
        rescue(fn () => $push->toUsers($admins, $build), null, true);
    }
}
