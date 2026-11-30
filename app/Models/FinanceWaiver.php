<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * "ไม่คิดค่าใช้จ่าย" (2026-11-30) — see the migration. pending = waiting for another
 * person's approval (the employees are held: they can't go on a bill meanwhile, but
 * still count as not billed) · approved = their billing in that finance tab is
 * closed · rejected / cancelled = as if it never was.
 */
class FinanceWaiver extends Model
{
    public const KINDS = ['company', 'elsewhere'];

    protected $fillable = [
        'production_order_id', 'production_financial_group_id', 'kind', 'reason', 'reference', 'files',
        'status', 'requested_by', 'decided_by', 'decided_at', 'decision_note',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected $casts = [
        'files' => 'array',
        'decided_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id')->withoutGlobalScope('employerTenancy');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ProductionFinancialGroup::class, 'production_financial_group_id');
    }

    public function waiverItems(): HasMany
    {
        return $this->hasMany(FinanceWaiverItem::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** pending (held) or approved (closed) — the ones that count */
    public function scopeActive($q)
    {
        return $q->whereIn('status', ['pending', 'approved']);
    }

    public function kindLabel(): string
    {
        return $this->kind === 'elsewhere' ? __('Charged on another bill') : __('Company bears it (fix / damage)');
    }

    public function statusLabel(): string
    {
        return [
            'pending' => __('Waiting for approval'),
            'approved' => __('Approved — no charge'),
            'rejected' => __('Rejected'),
            'cancelled' => __('Cancelled'),
        ][$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'secondary'][$this->status] ?? 'secondary';
    }

    /**
     * Employees with an active waiver on these orders: [order id => [employee id => 'pending'|'approved']]
     * ('approved' wins when there are both). Optionally only one finance tab.
     */
    public static function employeeStates(array $orderIds, ?int $groupId = null): array
    {
        if (! $orderIds) {
            return [];
        }
        $rows = FinanceWaiverItem::query()
            ->join('finance_waivers', 'finance_waivers.id', '=', 'finance_waiver_items.finance_waiver_id')
            ->whereIn('finance_waivers.production_order_id', $orderIds)
            ->whereIn('finance_waivers.status', ['pending', 'approved'])
            ->when($groupId, fn ($q) => $q->where('finance_waivers.production_financial_group_id', $groupId))
            ->get(['finance_waivers.production_order_id', 'finance_waiver_items.employee_id', 'finance_waiver_items.production_item_id', 'finance_waivers.status']);
        $out = [];
        foreach ($rows as $r) {
            $key = $r->employee_id ?: ('item_' . $r->production_item_id);
            $prev = $out[$r->production_order_id][$key] ?? null;
            $out[$r->production_order_id][$key] = $prev === 'approved' ? 'approved' : $r->status;
        }

        return $out;
    }

    /** Production item ids held / closed by active waivers in one finance tab (or the whole order). */
    public static function activeItemIds(int $orderId, ?int $groupId = null): Collection
    {
        return FinanceWaiverItem::whereHas('waiver', fn ($w) => $w->active()->where('production_order_id', $orderId)
            ->when($groupId, fn ($q) => $q->where('production_financial_group_id', $groupId)))
            ->pluck('production_item_id');
    }

    /** The waivers of an order as the finance tab shows them. */
    public static function forPanel(ProductionOrder $order): array
    {
        $user = auth()->user();

        return static::with(['waiverItems', 'requester:id,name', 'decider:id,name', 'canceller:id,name'])
            ->where('production_order_id', $order->id)
            ->latest('id')
            ->get()
            ->map(fn (self $w) => [
                'id' => $w->id,
                'group_id' => $w->production_financial_group_id,
                'kind' => $w->kind,
                'kind_label' => $w->kindLabel(),
                'reason' => $w->reason,
                'reference' => $w->reference,
                'files' => collect($w->files ?? [])->values()->map(fn ($f, $i) => [
                    'name' => $f['name'] ?? basename($f['path'] ?? ''),
                    'url' => route('finance.waivers.file', [$w, $i]),
                    'image' => (bool) preg_match('/\.(jpe?g|png|gif|webp|bmp)$/i', $f['path'] ?? ''),
                ])->all(),
                'status' => $w->status,
                'status_label' => $w->statusLabel(),
                'status_color' => $w->statusColor(),
                'item_ids' => $w->waiverItems->pluck('production_item_id')->map(fn ($v) => (int) $v)->all(),
                'employee_ids' => $w->waiverItems->pluck('employee_id')->filter()->map(fn ($v) => (int) $v)->values()->all(),
                'requested_by' => optional($w->requester)->name,
                'requested_at' => optional($w->created_at)->format('d/m/Y H:i'),
                'decided_by' => optional($w->decider)->name,
                'decided_at' => optional($w->decided_at)->format('d/m/Y H:i'),
                'decision_note' => $w->decision_note,
                'cancelled_by' => optional($w->canceller)->name,
                'cancelled_at' => optional($w->cancelled_at)->format('d/m/Y H:i'),
                'cancel_reason' => $w->cancel_reason,
                'can_decide' => $w->status === 'pending' && $user && $user->can('waive-charges') && (int) $w->requested_by !== (int) $user->id,
                'can_withdraw' => $w->status === 'pending' && $user && (int) $w->requested_by === (int) $user->id,
                'can_cancel' => $w->status === 'approved' && $user && $user->can('waive-charges'),
            ])->all();
    }
}
