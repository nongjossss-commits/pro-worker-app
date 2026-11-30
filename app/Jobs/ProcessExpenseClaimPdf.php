<?php

namespace App\Jobs;

use App\Models\DownloadTask;
use App\Models\ExpenseClaim;
use App\Services\Expenses\ExpenseClaimPdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Expense claim PDF / ZIP made in the background (2026-11-28) — the same way
 * as the employee downloads (ProcessDownload): it runs after the response,
 * shows its progress in the Download Center and starts the download when it
 * is ready. A claim with many slips / photos no longer has to finish inside
 * the browser's request; memory running short splits the PDF into parts
 * (ExpenseClaimPdfService::toFile) instead of failing, and a hard stop is
 * reported as "failed" instead of "processing" forever.
 */
class ProcessExpenseClaimPdf implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** @param  array|null  $parts  what to put in besides the summary (null = everything) — ExpenseClaimPdfService::PARTS */
    public function __construct(public int $taskId, public int $claimId, public string $mode, public ?array $parts = null)
    {
    }

    public function handle(): void
    {
        $this->raiseMemoryLimit('1024M');
        @set_time_limit(1800);
        @ignore_user_abort(true);

        $task = DownloadTask::find($this->taskId);
        if (! $task) {
            return;
        }
        $task->update(['status' => 'processing']);

        register_shutdown_function(function () use ($task) {
            $err = error_get_last();
            if ($err && in_array($err['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true)
                && DownloadTask::whereKey($task->id)->where('status', 'processing')->exists()) {
                DownloadTask::whereKey($task->id)->update([
                    'status' => 'failed',
                    'error_message' => 'ระบบหยุดทำงานระหว่างสร้างเอกสารใบเบิก (หน่วยความจำหรือเวลาไม่พอ) — ลองแบบ "ZIP — แยก PDF รายคน": ' . $err['message'],
                ]);
            }
        });

        $disk = Storage::disk('local'); // storage/app/private — where the Download Center serves from
        $work = $disk->path('downloads/tmp_claim_' . $task->id);
        try {
            $claim = ExpenseClaim::with(['proofs', 'creator', 'approver', 'payer', 'paidBankAccount'])->findOrFail($this->claimId);
            $expenses = ExpenseClaimPdfService::claimExpenses($claim);
            $service = app(ExpenseClaimPdfService::class);
            [$path, $ext] = $service->toFile($claim, $expenses, ExpenseClaimPdfService::groupByChannel($expenses), $this->mode, $work,
                fn ($done, $total) => Cache::put('download_progress:' . $task->id, ['done' => $done, 'total' => $total], now()->addHours(2)), $this->parts);

            $name = $claim->claim_no . ($this->mode === 'per_person' ? ' (per person)' : '') . '.' . $ext;
            $relative = 'downloads/' . $task->id . '__' . $name;
            File::ensureDirectoryExists($disk->path('downloads'));
            rename($path, $disk->path($relative));

            $task->update([
                'status' => 'completed',
                'file_path' => $relative,
                'error_message' => $service->notes ? implode(' || ', array_unique($service->notes)) : null,
            ]);
        } catch (Throwable $e) {
            Log::error('ProcessExpenseClaimPdf failed: ' . $e->getMessage(), ['task' => $task->id, 'claim' => $this->claimId]);
            $task->update(['status' => 'failed', 'error_message' => 'สร้างเอกสารใบเบิกไม่สำเร็จ: ' . $e->getMessage()]);
        } finally {
            File::deleteDirectory($work);
            Cache::forget('download_progress:' . $task->id);
        }
    }

    /** Raise (never lower) PHP's memory limit. */
    protected function raiseMemoryLimit(string $limit): void
    {
        $toBytes = function ($v) {
            $v = trim((string) $v);
            if ($v === '-1') {
                return PHP_INT_MAX;
            }
            $n = (int) $v;

            return match (strtolower(substr($v, -1))) {
                'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n,
            };
        };
        if ($toBytes(ini_get('memory_limit')) < $toBytes($limit)) {
            @ini_set('memory_limit', $limit);
        }
    }
}
