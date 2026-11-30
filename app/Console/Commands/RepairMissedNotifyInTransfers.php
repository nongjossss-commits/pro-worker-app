<?php

namespace App\Console\Commands;

use App\Http\Controllers\WorkflowController;
use App\Models\Employee;
use App\Models\ProductionItem;
use App\Models\WorkType;
use Illuminate\Console\Command;

/**
 * Catch-up for employees left on the Employment History list (notified out) at
 * their OLD employer although they are on a "แจ้งเข้า / เปลี่ยนนายจ้าง" card of a
 * new employer — the rule is that they belong to the new employer as soon as
 * they are on that card.
 *
 * First written 2026-11-19 as a one-off; since 2026-11-30 it uses the same check
 * as the Workflow (WorkflowController::pendingChangeEmployerMove()) and runs every
 * day (routes/console.php), so a case that slips through is put right by itself.
 * The old check compared the typed-in notify-out date with the day the job was
 * finished — a back-dated notify-out made it skip real cases; now "has the
 * employer changed since they were put on that card?" (Activity Log) decides,
 * so nobody who has since moved on is sent back.
 *
 * Shows the list only; nothing changes unless run with --apply.
 */
class RepairMissedNotifyInTransfers extends Command
{
    protected $signature = 'app:repair-missed-notify-in-transfers {--apply : Actually move the employees (otherwise only lists them)}';

    protected $description = 'List (or with --apply, fix) notified-out employees on a change-employer card of another employer who were never moved there';

    public function handle(): int
    {
        $notifyIn = WorkType::where('slug', 'notify_in')->first();
        if (! $notifyIn) {
            $this->error('Work type notify_in not found.');
            return self::FAILURE;
        }

        // everyone notified out who is on any change-employer card (narrowed by the check below)
        $employeeIds = ProductionItem::query()
            ->where('status', '!=', 'cancelled')
            ->whereHas('order', fn ($o) => $o->withoutGlobalScope('employerTenancy')->where('work_type_id', $notifyIn->id)->where('status', '!=', 'cancelled'))
            ->whereHas('employee', fn ($e) => $e->withoutGlobalScope('employerTenancy')->whereNotNull('terminated_at'))
            ->distinct()
            ->pluck('employee_id');

        $cases = collect();
        foreach (Employee::withoutGlobalScope('employerTenancy')->with('employer')->whereIn('id', $employeeIds)->get() as $emp) {
            $item = WorkflowController::pendingChangeEmployerMove($emp);
            if ($item) {
                $cases->push(compact('emp', 'item'));
            }
        }

        if ($cases->isEmpty()) {
            $this->info('Nothing to repair.');
            return self::SUCCESS;
        }

        $this->table(['Employee', 'Now at (notified out)', 'Should be at', 'Change-employer job'], $cases->map(fn ($c) => [
            $c['emp']->id . ' ' . ($c['emp']->getRawOriginal('employeeNameEn') ?: $c['emp']->getRawOriginal('employeeNameTh')),
            (optional($c['emp']->employer)->getRawOriginal('employerNameTh') ?? '-') . ' (' . $c['emp']->terminated_at->format('d/m/Y') . ')',
            optional($c['item']->order->employer)->getRawOriginal('employerNameTh') ?? '-',
            $c['item']->status === 'completed' ? 'finished ' . optional($c['item']->completed_at)->format('d/m/Y') : 'in progress',
        ])->all());

        if (! $this->option('apply')) {
            $this->warn($cases->count() . ' employee(s) listed. Nothing changed — run again with --apply to move them.');
            return self::SUCCESS;
        }

        $moved = 0;
        foreach ($cases as $c) {
            if (WorkflowController::catchUpChangeEmployerMove($c['emp'], 'ตรวจย้อนอัตโนมัติ: อยู่ในงานแจ้งเข้า/เปลี่ยนนายจ้างแต่ยังค้างที่นายจ้างเดิม')) {
                $moved++;
            }
        }
        $this->info("Moved {$moved} employee(s).");

        return self::SUCCESS;
    }
}
