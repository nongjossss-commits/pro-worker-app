<?php

namespace App\Observers;

use App\Models\Employee;
use App\Models\SystemConfig;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EmployeeObserver
{
    /**
     * Statuses that mean "employee already has a real renewal-tab record" —
     * the Observer never touches resolution_tab_id/status for these, same
     * add-only rule as before.
     */
    protected const RENEWAL_STATUSES = ['renewal_pending', 'renewal_completed', 'renewal_cancelled'];

    /**
     * Statuses that mean "employee is a real registration-tab record" — this
     * side is never mutated by the Observer either; at most it gains a
     * separate EmployeeRenewalLink row (see syncRenewalStatus()).
     */
    protected const REGISTRATION_STATUSES = ['registration_pending', 'registration_completed', 'registration_cancelled'];

    /**
     * Handle the Employee "created" event.
     */
    public function created(Employee $employee)
    {
        // Registration Resolution is manual-add only (via the menu's "เพิ่มลูกจ้าง" form) —
        // new employees must never be auto-pulled in just because their expiry dates
        // happen to match the Auto Setting. Renewal keeps its existing auto-pull behavior.
        $this->syncRenewalStatus($employee);
    }

    /**
     * Handle the Employee "updated" event.
     *
     * @param  \App\Models\Employee  $employee
     * @return void
     */
    public function updated(Employee $employee)
    {
        // 1. Existing Expiry Check Logic
        $fieldsToMonitor = [
            'passportExpiryDate',
            'workPermitExpiryDate',
            'visaExpiryDate',
            'ninetyDayReportDate',
            'insurance_expiry_date',
            'insurance_expiry_date_hospital',
            'insurance_expiry_date_private',
            'pinkCardNo',
            'employee_doc_7', // Residence Permit
            'workPermitMOUGroup',
            'passportType',
        ];

        if ($employee->isDirty($fieldsToMonitor)) {
            try {
                Artisan::queue('app:check-expiries', ['employee_id' => $employee->id]);
            } catch (\Throwable $e) {
                Log::error("Failed to queue check-expiries for employee {$employee->id}: " . $e->getMessage());
            }
        }

        // 2. Auto-pull into renewal menu when expiry dates change.
        // RULE: add-only — never auto-eject, never auto-move between tabs.
        // Once an employee is in a resolution menu, only manual completion/cancellation removes them.
        // Progress within the menu is tracked by getRenewalProgressAttribute (color coding).
        // Registration Resolution is intentionally excluded — it is manual-add only.
        if ($employee->isDirty(['workPermitExpiryDate', 'visaExpiryDate', 'workPermitMOUGroup'])) {
            $this->syncRenewalStatus($employee);
        }

        // 2.5 Notified out (by hand, by finishing a "แจ้งออก" job, import, …) while
        // the employee already sits on an open "แจ้งเข้า / เปลี่ยนนายจ้าง" card of
        // ANOTHER employer → they are changing employer, not leaving: move them to
        // that employer now, so the Employees menu finds them there. Same move as
        // being added to that card after the notify-out (2026-11-19). The old
        // employer's "แจ้งออก" job, if any, stays on its card until finished.
        if ($employee->wasChanged('terminated_at') && $employee->terminated_at && ! $employee->getOriginal('terminated_at')) {
            try {
                $changeJob = \App\Http\Controllers\WorkflowController::openChangeEmployerJob($employee->id, 'notify_in', $employee->employer_id);
                if ($changeJob && $changeJob->order) {
                    \App\Http\Controllers\WorkflowController::rejoinNotifiedOutEmployee($employee->id, $changeJob->order);
                } else {
                    // the change-employer job at the new employer is already FINISHED
                    // (put on it while still working here, notified out afterwards) —
                    // it belongs there too (2026-11-30)
                    \App\Http\Controllers\WorkflowController::catchUpChangeEmployerMove($employee->fresh(), 'แจ้งออกหลังงานแจ้งเข้า/เปลี่ยนนายจ้างเสร็จแล้ว');
                }
            } catch (\Throwable $e) {
                Log::error("Change-employer move after notify-out failed for employee {$employee->id}: " . $e->getMessage());
            }
        }

        // 3. (Removed 2026-11-15) Pending notify_out jobs are NO LONGER auto-cancelled
        // when the employee moves to another employer. Notifying out can take days:
        // staff press "Terminate" straight away so the employee can be added to
        // "แจ้งเข้า / เปลี่ยนนายจ้าง" under the new employer, while the old employer's
        // notify_out job (and every other Workflow job in progress) stays on its card
        // until someone finishes or cancels it by hand. Finishing it after the move
        // does not mark the employee resigned again — see
        // WorkflowController::finalizeOneItem(). Registration / Renewal Resolution
        // cards still follow the employee to the new employer (unchanged).

        // 4. Bump activity timestamp on all non-finalized production_items for this employee.
        // ProductionItem::$touches = ['order'] cascades to bump the parent order's updated_at,
        // which surfaces the employer card to the top of Pre-Prod / Workflow / Registration /
        // Renewal menus on the next page load (no realtime push — purely on next refresh).
        // NOTE: in the `updated` event, isDirty() returns false because attributes are already
        // synced. We use getChanges() (the post-save diff) and skip pure-timestamp changes to
        // avoid self-feedback loops.
        $changedKeys = array_keys($employee->getChanges());
        $meaningfulChanges = array_diff($changedKeys, ['updated_at', 'created_at']);
        if (!empty($meaningfulChanges)) {
            $this->bumpRelatedProductionItems($employee);
        }
    }

    /**
     * Touch (update updated_at on) every non-finalized ProductionItem belonging to this employee,
     * plus their parent ProductionOrder. Mass updates bypass $touches, so we update both tables
     * explicitly in one shot — fast even when an employee belongs to many orders.
     */
    protected function bumpRelatedProductionItems(Employee $employee): void
    {
        try {
            $now = now();
            $orderIds = \App\Models\ProductionItem::where('employee_id', $employee->id)
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->pluck('production_order_id')
                ->unique()
                ->values();

            if ($orderIds->isEmpty()) return;

            \App\Models\ProductionItem::where('employee_id', $employee->id)
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->update(['updated_at' => $now]);

            \App\Models\ProductionOrder::whereIn('id', $orderIds)
                ->update(['updated_at' => $now]);
        } catch (\Throwable $e) {
            Log::warning("bumpRelatedProductionItems failed for employee {$employee->id}: " . $e->getMessage());
        }
    }

    /**
     * Find the renewal tab matching this employee.
     *
     * Single source of truth for INBOUND auto-pull: per-tab SystemConfig
     * `renewal_target_expiry_date_{tabId}`, written by the "Configuration /
     * Import by Expiry" button (RenewalController::configureExpiry()).
     * That button both (a) immediately pulls in every currently-matching
     * employee, and (b) leaves this value in place so any employee whose
     * dates later change to match gets pulled in automatically too.
     *
     * IMPORTANT — this is deliberately NOT the same setting as "Auto
     * Setting" (SystemSetting `renewal_auto_visa_expiry__tab_{id}` /
     * `renewal_auto_work_permit_expiry__tab_{id}`). That one is OUTBOUND
     * only: `App\Console\Commands\UpdateResolutionData` reads it to push a
     * target date onto an employee 24h after they're marked finished in
     * this tab. It must never drive inbound matching — confirmed with the
     * user 2026-08-11 after finding the code had conflated the two (a
     * previous fix mistakenly made Auto Setting the inbound source, since
     * its own code comment called it "the new source of truth" — it never
     * was; the two settings serve opposite directions and must stay separate).
     *
     * Tab-existence check (below) prevents the original bug from recurring:
     * a `renewal_target_expiry_date_{tabId}` row surviving after its tab is
     * deleted must never match anyone. On top of that, tab deletion now
     * also deletes this row directly (see ResolutionTabController::forceDelete()
     * and PurgeDeletedResolutionTabs) so it doesn't linger as orphaned data
     * at all once the 7-day cooldown passes.
     */
    protected function findMatchingRenewalTab(Employee $employee): ?int
    {
        // Skip MOU types — they don't qualify for renewal
        if ($employee->workPermitMOUGroup && stripos($employee->workPermitMOUGroup, 'MOU') !== false) {
            return null;
        }

        $tabConfigs = SystemConfig::where('key', 'like', 'renewal_target_expiry_date_%')->get();

        foreach ($tabConfigs as $config) {
            $tabId = (int) str_replace('renewal_target_expiry_date_', '', $config->key);
            $targetDate = $config->value;
            if (!$tabId || !$targetDate) continue;

            $tabExists = \App\Models\ResolutionTab::where('id', $tabId)->where('type', 'renewal')->exists();
            if (!$tabExists) continue;

            $wpMatch = $employee->workPermitExpiryDate && $employee->workPermitExpiryDate->format('Y-m-d') === $targetDate;
            $visaMatch = $employee->visaExpiryDate && $employee->visaExpiryDate->format('Y-m-d') === $targetDate;
            if ($wpMatch || $visaMatch) {
                return $tabId;
            }
        }

        return null;
    }

    /**
     * Sync employee into the renewal menu when their dates newly match a renewal target.
     *
     * RULE (add-only):
     *  - If the employee is already a real renewal_* employee → do nothing,
     *    they're already there (progress/color handled by getRenewalProgressAttribute).
     *  - If the employee is a registration_* employee, they must stay
     *    registration_* (Registration Resolution is untouched by this
     *    method) — they ALSO become usable inside the matching renewal tab
     *    via a separate EmployeeRenewalLink row ("dual-listed"). The two
     *    menus are separate jobs: the same employee can be in both at once
     *    (owner, 2026-12-18 — the 2026-12-09 "no more dual-listing" change
     *    was undone because it took people out of Renewal mid-work).
     *    Never removed here even if dates later drift away.
     *  - Otherwise (no resolution status at all yet) → pull directly into
     *    the renewal tab, same as before.
     *
     * Never auto-eject, never auto-move between tabs.
     */
    protected function syncRenewalStatus(Employee $employee)
    {
        try {
            if (in_array($employee->status, self::RENEWAL_STATUSES, true)) {
                return; // already a real renewal-tab employee — leave alone
            }

            $matchedTabId = $this->findMatchingRenewalTab($employee);
            if (!$matchedTabId) {
                return;
            }

            if (in_array($employee->status, self::REGISTRATION_STATUSES, true)) {
                // Dual-list only — never touch the employee's real status/resolution_tab_id.
                \App\Models\EmployeeRenewalLink::firstOrCreate(
                    ['employee_id' => $employee->id, 'resolution_tab_id' => $matchedTabId],
                    ['status' => 'renewal_pending']
                );
                return;
            }

            $employee->updateQuietly([
                'status' => 'renewal_pending',
                'resolution_tab_id' => $matchedTabId,
            ]);
        } catch (\Throwable $e) {
            Log::error("Failed renewal sync for employee {$employee->id}: " . $e->getMessage());
        }
    }
}
