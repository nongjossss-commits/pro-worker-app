<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FinancialTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'production_order_id',
        'production_financial_group_id',
        'type', // installment, down_payment, full_payment
        'amount',
        'discount_amount',
        'credit_amount',
        'discount_description',
        'due_date',
        'paid_at',
        'paid_amount',
        'slip_path',
        'status', // pending, partial, paid, overdue
        'notes',
        'line_items',
        'extra_charges', // [{id, description, amount}] — ค่าใช้จ่ายเพิ่มเติม, part of amount (2026-11-20)
        'bank_account_id',
        'withholding_tax_amount',
        'wht_document_path',
        'wht_status',
        'wht_received_at',
        'wht_no_cert_reason',
        'financial_profile_id',
        'payment_collection_mode', // 'lump_sum' (default) | 'per_employee'
        // tax of this installment (2026-11-30) — for its own documents; the tab's
        // settings are only the starting values (and the Document Center's)
        'tax_vat_enabled',
        'tax_vat_included',
        'tax_vat_rate',
        'tax_wht_enabled',
        'tax_wht_rate',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'line_items' => 'array',
        'extra_charges' => 'array',
        'discount_amount' => 'decimal:2',
        'credit_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'wht_received_at' => 'datetime',
        'fully_paid_at' => 'datetime',
        'tax_vat_enabled' => 'boolean',
        'tax_vat_included' => 'boolean',
        'tax_vat_rate' => 'decimal:2',
        'tax_wht_enabled' => 'boolean',
        'tax_wht_rate' => 'decimal:2',
    ];

    /**
     * fully_paid_at = when the status became 'paid' (every path that sets the
     * status saves the model). The Finance popup keeps a paid installment in
     * the main list for 24 hours, then shows it under the "Fully paid" tab.
     */
    protected static function booted(): void
    {
        // a new installment starts with its tab's tax settings, whatever made it (2026-11-30)
        static::creating(function (self $transaction) {
            if ($transaction->tax_vat_enabled === null) {
                foreach (self::taxColumnsFrom($transaction->tabFinancialData()) as $k => $v) {
                    if ($transaction->{$k} === null) {
                        $transaction->{$k} = $v;
                    }
                }
            }
        });

        static::saving(function (self $transaction) {
            if ($transaction->status !== 'paid') {
                $transaction->fully_paid_at = null;
            } elseif (! $transaction->fully_paid_at || $transaction->getOriginal('status') !== 'paid') {
                $transaction->fully_paid_at = now();
            }
        });
    }

    /**
     * VAT / WHT from a finance tab's settings, with the defaults the documents
     * have always applied (VAT on, 7 %, not included; WHT off, 3 %) — as this
     * installment's columns.
     */
    public static function taxColumnsFrom(?array $data): array
    {
        $data = $data ?? [];
        $rate = fn ($k, $default) => isset($data[$k]) && $data[$k] !== '' && $data[$k] !== null ? round((float) $data[$k], 2) : $default;

        return [
            'tax_vat_enabled' => (bool) ($data['vat_enabled'] ?? true),
            'tax_vat_included' => (bool) ($data['vat_included'] ?? false),
            'tax_vat_rate' => $rate('vat_rate', 7.0),
            'tax_wht_enabled' => (bool) ($data['wht_enabled'] ?? false),
            'tax_wht_rate' => $rate('wht_rate', 3.0),
        ];
    }

    /**
     * This installment's tax, as the keys documents read (vat_enabled, vat_included,
     * vat_rate, wht_enabled, wht_rate). Not set (shouldn't happen) → its tab's.
     */
    public function taxSettings(): array
    {
        $cols = $this->tax_vat_enabled === null
            ? self::taxColumnsFrom($this->tabFinancialData())
            : [
                'tax_vat_enabled' => (bool) $this->tax_vat_enabled,
                'tax_vat_included' => (bool) $this->tax_vat_included,
                'tax_vat_rate' => (float) ($this->tax_vat_rate ?? 7),
                'tax_wht_enabled' => (bool) $this->tax_wht_enabled,
                'tax_wht_rate' => (float) ($this->tax_wht_rate ?? 3),
            ];

        return [
            'vat_enabled' => $cols['tax_vat_enabled'],
            'vat_included' => $cols['tax_vat_included'],
            'vat_rate' => (float) $cols['tax_vat_rate'],
            'wht_enabled' => $cols['tax_wht_enabled'],
            'wht_rate' => (float) $cols['tax_wht_rate'],
        ];
    }

    /** The settings of this installment's finance tab (as its documents read them). */
    public function tabFinancialData(): array
    {
        $group = $this->production_financial_group_id ? ProductionFinancialGroup::find($this->production_financial_group_id) : null;
        if (! $group && $this->production_order_id) {
            $group = ProductionFinancialGroup::where('production_order_id', $this->production_order_id)->orderBy('id')->first();
        }
        if ($group) {
            return is_array($group->financial_data) ? $group->financial_data : [];
        }
        $order = $this->production_order_id ? ProductionOrder::find($this->production_order_id) : null;

        return is_array($order?->financial_data) ? $order->financial_data : [];
    }

    /** Total of this bill's "ค่าใช้จ่ายเพิ่มเติม" lines (already included in `amount`). */
    public function extraChargesTotal(): float
    {
        return round(collect($this->extra_charges ?? [])->sum(fn ($c) => (float) ($c['amount'] ?? 0)), 2);
    }

    public function productionOrder()
    {
        return $this->belongsTo(ProductionOrder::class);
    }

    public function financialGroup()
    {
        return $this->belongsTo(ProductionFinancialGroup::class, 'production_financial_group_id');
    }

    public function items()
    {
        // withTrashed: someone deleted (to the trash) after being billed stays on
        // the bill, shown as deleted — and saving the bill no longer drops them (2026-11-20).
        return $this->belongsToMany(ProductionItem::class, 'financial_transaction_items')->withPivot('unit_price', 'price_tier_id')->withTrashed();
    }

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function financialProfile()
    {
        return $this->belongsTo(FinancialProfile::class);
    }

    public function payments()
    {
        return $this->hasMany(FinancialPayment::class);
    }

    /**
     * Per-employee payment ledger (payment_collection_mode === 'per_employee'
     * only) — see FinancialTransactionItemPayment's docblock.
     */
    public function itemPayments()
    {
        return $this->hasMany(FinancialTransactionItemPayment::class);
    }

    public function creditNotes()
    {
        return $this->hasMany(CreditNote::class);
    }

    /**
     * Fully paid = nothing left to collect. Such a bill is a closed record:
     * it cannot be deleted (corrections go through a credit note).
     */
    public function isFullyPaid(): bool
    {
        if ($this->status === 'paid') {
            return true;
        }
        $effective = (float) $this->amount - (float) ($this->discount_amount ?? 0) - (float) ($this->credit_amount ?? 0);

        return (float) $this->paid_amount > 0 && (float) $this->paid_amount + 0.005 >= $effective;
    }

    /**
     * Price of one employee from a group's per-head tiers — explicit tier
     * membership only (same rule as getTierForItem() on the finance screen).
     * Tier ids may be the item id, or emp_{id} / {id} of the employee.
     */
    public static function tierPriceFor(array $tiers, $itemId, $employeeId = null): ?float
    {
        foreach ($tiers as $tier) {
            $ids = array_map('strval', $tier['item_ids'] ?? []);
            if (in_array((string) $itemId, $ids, true)
                || in_array('emp_' . $itemId, $ids, true)
                || ($employeeId && (in_array('emp_' . $employeeId, $ids, true) || in_array((string) $employeeId, $ids, true)))) {
                return (float) ($tier['price'] ?? 0);
            }
        }

        return null;
    }

    /**
     * Snapshot the per-head price of every employee on this bill that has
     * none yet. Employees already on the bill keep the price they were
     * billed at even when the tier is later edited or deleted; only taking
     * them off the bill (or deleting it) drops the snapshot.
     */
    public function snapshotItemPrices(): void
    {
        $group = $this->financialGroup()->first();
        $data = $group?->financial_data ?? [];
        if (($data['pricing_mode'] ?? 'per_head') !== 'per_head') {
            return;
        }
        // (2026-11-30) only someone still in a tier from before gets a price here —
        // everyone else gets theirs when a tier is picked for them on the bill
        $tiers = \App\Support\PerHeadPricing::tiers($data);

        foreach ($this->items()->wherePivotNull('unit_price')->wherePivotNull('price_tier_id')->get() as $item) {
            $tier = \App\Support\PerHeadPricing::legacyTier($tiers, $item->id, $item->employee_id);
            $price = $tier ? (float) ($tier['price'] ?? 0) : null;
            if ($price !== null && $price > 0) {
                $this->items()->updateExistingPivot($item->id, ['unit_price' => $price, 'price_tier_id' => (string) $tier['id']]);
            }
        }
    }
}
