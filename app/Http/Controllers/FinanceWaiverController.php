<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\EmployeeExpense;
use App\Models\FinanceWaiver;
use App\Models\FinanceWaiverItem;
use App\Models\FinancialTransaction;
use App\Models\ProductionFinancialGroup;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * "ไม่คิดค่าใช้จ่าย" (2026-11-30) — close the billing of some employees of a job in
 * one finance tab without a bill: the company bears it (a fix / damage), or it is
 * charged on another bill somewhere else. Guarded against misuse:
 *  - only Super Admin and users given "waive-charges" can make / approve / cancel one;
 *  - a reason is required (and files / the other bill's number can be attached);
 *  - it takes effect only when ANOTHER person approves it — never the one who made it;
 *  - the employees are held meanwhile (they can't go on a bill), and checked again
 *    at approval;
 *  - an approved one can be cancelled (with a reason) — the employees go back to
 *    "not billed"; nothing is ever deleted;
 *  - every step keeps who / when, and goes to the Activity Log; all of them are
 *    listed in Finance → No-charge list, with the work expenses already paid out
 *    for those employees.
 */
class FinanceWaiverController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(auth()->user()?->can('view-finance'), 403);
        $status = in_array($request->input('status'), ['pending', 'approved', 'rejected', 'cancelled', 'all'], true) ? $request->input('status') : 'pending';
        $q = FinanceWaiver::with(['order.employer', 'order.workType', 'group', 'waiverItems.employee', 'requester:id,name', 'decider:id,name', 'canceller:id,name'])
            ->when($status !== 'all', fn ($w) => $w->where('status', $status))
            ->latest('id');
        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $q->where(function ($w) use ($s) {
                $w->where('reason', 'like', "%{$s}%")->orWhere('reference', 'like', "%{$s}%")
                  ->orWhereHas('order', fn ($o) => $o->where('project_name', 'like', "%{$s}%")
                      ->orWhereHas('employer', fn ($e) => $e->where('employerNameTh', 'like', "%{$s}%")->orWhere('employerNameEn', 'like', "%{$s}%")))
                  ->orWhereHas('waiverItems.employee', fn ($e) => $e->where('employeeNameEn', 'like', "%{$s}%")->orWhere('employeeNameTh', 'like', "%{$s}%")->orWhere('employeePassport', 'like', "%{$s}%"));
                if (ctype_digit($s)) {
                    $w->orWhere('id', (int) $s)->orWhere('production_order_id', (int) $s);
                }
            });
        }
        $waivers = $q->paginate(20)->withQueryString();
        $spent = $this->expensesFor($waivers->getCollection());
        $counts = FinanceWaiver::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('financial.waivers.index', compact('waivers', 'status', 'spent', 'counts'));
    }

    public function store(Request $request, $orderId)
    {
        abort_unless(auth()->user()?->can('waive-charges'), 403);
        $order = ProductionOrder::withoutGlobalScope('employerTenancy')->findOrFail($orderId);
        $data = $request->validate([
            'financial_group_id' => 'required|integer',
            'item_ids' => 'nullable|array',
            'item_ids.*' => 'integer',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'integer|exists:employees,id',
            'kind' => 'required|in:' . implode(',', FinanceWaiver::KINDS),
            'reason' => 'required|string|min:5|max:2000',
            'reference' => 'nullable|string|max:255',
            'files' => 'nullable|array',
            'files.*' => 'file|mimes:jpg,jpeg,png,gif,webp,bmp,pdf',
        ]);
        $group = ProductionFinancialGroup::where('production_order_id', $order->id)->find($data['financial_group_id']);
        if (! $group) {
            return response()->json(['success' => false, 'message' => __('This finance tab is not part of this job.')], 422);
        }

        $items = ProductionItem::where('production_order_id', $order->id)->whereIn('id', $data['item_ids'] ?? [])->get();
        $candidateIds = collect($data['employee_ids'] ?? [])->map(fn ($v) => (int) $v)
            ->reject(fn ($id) => $items->contains('employee_id', $id))->unique()->values();
        if ($items->isEmpty() && $candidateIds->isEmpty()) {
            return response()->json(['success' => false, 'message' => __('Pick at least one employee.')], 422);
        }
        $employeeIds = $items->pluck('employee_id')->filter()->merge($candidateIds)->unique()->values();
        if ($why = $this->unavailable($order, $group->id, $items->pluck('id'), $employeeIds)) {
            return response()->json(['success' => false, 'message' => $why], 422);
        }

        $waiver = DB::transaction(function () use ($order, $group, $items, $candidateIds, $data) {
            $waiver = FinanceWaiver::create([
                'production_order_id' => $order->id,
                'production_financial_group_id' => $group->id,
                'kind' => $data['kind'],
                'reason' => trim($data['reason']),
                'reference' => isset($data['reference']) ? trim($data['reference']) : null,
                'status' => 'pending',
                'requested_by' => auth()->id(),
            ]);
            // employees picked from the menu's list who have no job item here yet — made the
            // same way as when they are put on an installment (FinancialController::storeTransaction)
            foreach ($candidateIds as $empId) {
                $items->push(ProductionItem::firstOrCreate(
                    ['production_order_id' => $order->id, 'employee_id' => $empId],
                    ['status' => 'pending', 'group_name' => null]
                ));
            }
            foreach ($items->unique('id') as $item) {
                FinanceWaiverItem::create(['finance_waiver_id' => $waiver->id, 'production_item_id' => $item->id, 'employee_id' => $item->employee_id]);
            }

            return $waiver;
        });

        $files = [];
        foreach ($request->file('files', []) as $f) {
            $files[] = [
                'path' => $f->store('finance_waivers/' . $waiver->id, 'local'),
                'name' => $f->getClientOriginalName(),
                'size' => $f->getSize(),
            ];
        }
        if ($files) {
            $waiver->update(['files' => $files]);
        }

        $this->log($waiver, 'create', 'ขอไม่คิดค่าใช้จ่าย (รออนุมัติ)');

        return response()->json([
            'success' => true,
            'message' => __('Sent for approval — another person with the right must approve it before it takes effect.'),
            'waivers' => FinanceWaiver::forPanel($order),
        ]);
    }

    public function approve(Request $request, FinanceWaiver $waiver)
    {
        $this->mayDecide($waiver);
        $request->validate(['note' => 'nullable|string|max:2000']);
        // still nobody on a bill in the meantime (another tab / another screen)?
        $itemIds = $waiver->waiverItems()->pluck('production_item_id');
        $employeeIds = $waiver->waiverItems()->pluck('employee_id')->filter();
        if ($why = $this->unavailable($waiver->order, $waiver->production_financial_group_id, $itemIds, $employeeIds, $waiver->id)) {
            return $this->answer($request, $waiver, false, $why);
        }
        $waiver->update(['status' => 'approved', 'decided_by' => auth()->id(), 'decided_at' => now(), 'decision_note' => $request->input('note')]);
        $this->log($waiver, 'approve', 'อนุมัติไม่คิดค่าใช้จ่าย');

        return $this->answer($request, $waiver, true, __('Approved — these employees are closed with no charge.'));
    }

    public function reject(Request $request, FinanceWaiver $waiver)
    {
        $this->mayDecide($waiver);
        $request->validate(['note' => 'required|string|min:3|max:2000']);
        $waiver->update(['status' => 'rejected', 'decided_by' => auth()->id(), 'decided_at' => now(), 'decision_note' => $request->input('note')]);
        $this->log($waiver, 'reject', 'ไม่อนุมัติการไม่คิดค่าใช้จ่าย');

        return $this->answer($request, $waiver, true, __('Rejected — the employees are back to "not billed".'));
    }

    /** the maker takes back their own request before anyone decided */
    public function withdraw(Request $request, FinanceWaiver $waiver)
    {
        abort_unless($waiver->status === 'pending' && (int) $waiver->requested_by === (int) auth()->id(), 403);
        $waiver->update(['status' => 'cancelled', 'cancelled_by' => auth()->id(), 'cancelled_at' => now(), 'cancel_reason' => __('Withdrawn by the requester')]);
        $this->log($waiver, 'withdraw', 'ถอนคำขอไม่คิดค่าใช้จ่าย');

        return $this->answer($request, $waiver, true, __('Request withdrawn.'));
    }

    /** an approved one turned out wrong — the employees go back to "not billed" */
    public function cancel(Request $request, FinanceWaiver $waiver)
    {
        abort_unless(auth()->user()?->can('waive-charges') && $waiver->status === 'approved', 403);
        $request->validate(['reason' => 'required|string|min:3|max:2000']);
        $waiver->update(['status' => 'cancelled', 'cancelled_by' => auth()->id(), 'cancelled_at' => now(), 'cancel_reason' => $request->input('reason')]);
        $this->log($waiver, 'cancel', 'ยกเลิกการไม่คิดค่าใช้จ่าย');

        return $this->answer($request, $waiver, true, __('Cancelled — the employees are back to "not billed".'));
    }

    public function file(FinanceWaiver $waiver, int $index)
    {
        abort_unless(auth()->user()?->can('view-finance'), 403);
        $f = ($waiver->files ?? [])[$index] ?? null;
        abort_unless($f && Storage::disk('local')->exists($f['path']), 404);

        return response()->file(Storage::disk('local')->path($f['path']), [
            'Content-Disposition' => 'inline; filename="' . addslashes($f['name'] ?? basename($f['path'])) . '"',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────

    private function mayDecide(FinanceWaiver $waiver): void
    {
        abort_unless(auth()->user()?->can('waive-charges'), 403);
        abort_unless($waiver->status === 'pending', 422, __('This request has already been decided.'));
        // never the person who asked for it
        abort_if((int) $waiver->requested_by === (int) auth()->id(), 403, __('Another person must approve this — not the one who asked for it.'));
    }

    /**
     * Why these employees can't be waived in this finance tab — on a bill there
     * (not cancelled), or on another waiver that is waiting / approved. null = fine.
     */
    private function unavailable(ProductionOrder $order, ?int $groupId, Collection $itemIds, Collection $employeeIds, ?int $exceptWaiver = null): ?string
    {
        $match = function ($q) use ($itemIds, $employeeIds) {
            $q->whereIn('production_items.id', $itemIds->all());
            if ($employeeIds->isNotEmpty()) {
                $q->orWhereIn('production_items.employee_id', $employeeIds->all());
            }
        };
        $billed = FinancialTransaction::where('production_order_id', $order->id)
            ->when($groupId, fn ($q) => $q->where('production_financial_group_id', $groupId))
            ->where('status', '!=', 'cancelled')
            ->whereHas('items', $match)
            ->with('items.employee')
            ->get();
        if ($billed->isNotEmpty()) {
            $names = $billed->flatMap->items
                ->filter(fn ($i) => $itemIds->contains($i->id) || ($i->employee_id && $employeeIds->contains($i->employee_id)))
                ->map(fn ($i) => optional($i->employee)->employeeNameEn ?: optional($i->employee)->employeeNameTh ?: ('#' . $i->id))
                ->unique()->implode(', ');

            return __('Already on a bill in this finance tab: :names — a no-charge request is only for employees not billed.', ['names' => $names]);
        }
        $held = FinanceWaiverItem::whereHas('waiver', fn ($w) => $w->active()->where('production_order_id', $order->id)
                ->when($groupId, fn ($q) => $q->where('production_financial_group_id', $groupId))
                ->when($exceptWaiver, fn ($q) => $q->where('id', '!=', $exceptWaiver)))
            ->where(function ($q) use ($itemIds, $employeeIds) {
                $q->whereIn('production_item_id', $itemIds->all());
                if ($employeeIds->isNotEmpty()) {
                    $q->orWhereIn('employee_id', $employeeIds->all());
                }
            })->with('employee')->get();
        if ($held->isNotEmpty()) {
            return __('Already on another no-charge request: :names', ['names' => $held->map(fn ($h) => optional($h->employee)->employeeNameEn ?: ('#' . $h->production_item_id))->unique()->implode(', ')]);
        }

        return null;
    }

    /** Work expenses recorded for the waived employees on these jobs: [waiver id => total] */
    private function expensesFor(Collection $waivers): array
    {
        $out = [];
        if (! \Illuminate\Support\Facades\Schema::hasTable('employee_expenses')) {
            return $out;
        }
        foreach ($waivers as $w) {
            $itemIds = $w->waiverItems->pluck('production_item_id');
            $empIds = $w->waiverItems->pluck('employee_id')->filter();
            $tab = optional($w->order)->resolution_tab_id;
            $out[$w->id] = (float) EmployeeExpense::where(function ($q) use ($itemIds, $empIds, $tab) {
                $q->where(fn ($q) => $q->where('context_type', 'production_item')->whereIn('context_id', $itemIds));
                if ($tab && $empIds->isNotEmpty()) {
                    $q->orWhere(fn ($q) => $q->whereIn('context_type', ['registration', 'renewal'])->where('context_id', $tab)->whereIn('employee_id', $empIds));
                }
            })->sum('total');
        }

        return $out;
    }

    private function answer(Request $request, FinanceWaiver $waiver, bool $ok, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => $ok, 'message' => $message, 'waivers' => FinanceWaiver::forPanel($waiver->order)], $ok ? 200 : 422);
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }

    private function log(FinanceWaiver $waiver, string $action, string $what): void
    {
        $waiver->loadMissing(['order.employer', 'waiverItems.employee']);
        $names = $waiver->waiverItems->map(fn ($i) => optional($i->employee)->getRawOriginal('employeeNameEn') ?: ('#' . $i->production_item_id))->implode(', ');
        ActivityLogHelper::logAction('finance_waiver_' . $action, $what . ' #' . $waiver->id . ' — งาน #' . $waiver->production_order_id
            . ' ' . (optional(optional($waiver->order)->employer)->getRawOriginal('employerNameTh') ?? '') . ' — ' . $names, FinanceWaiver::class, $waiver->id, [
                'order_id' => $waiver->production_order_id,
                'group_id' => $waiver->production_financial_group_id,
                'kind' => $waiver->kind,
                'reason' => $waiver->reason,
                'reference' => $waiver->reference,
                'status' => $waiver->status,
                'employee_ids' => $waiver->waiverItems->pluck('employee_id')->all(),
                'note' => $waiver->decision_note ?? $waiver->cancel_reason,
            ]);
    }
}
