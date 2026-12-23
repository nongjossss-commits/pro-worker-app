<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An expense claim (ใบเบิก) made by accounting from employees' open work
 * expenses (2026-11-27): pending → approved → paid, or cancelled while unpaid
 * (its expenses become open again). Paying posts one expense entry to the
 * books (LedgerEntry, source = this claim).
 */
class ExpenseClaim extends Model
{
    public const STATUSES = ['pending', 'approved', 'paid', 'cancelled'];

    protected $fillable = [
        'claim_no', 'title', 'status', 'total', 'note', 'snapshot', 'created_by',
        'approved_by', 'approved_at', 'approval_method', 'approval_signer_name', 'approval_signed_at', 'approval_doc_path', 'approval_recorded_by', 'paid_at', 'paid_bank_account_id', 'paid_slip_path', 'paid_note', 'paid_by',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
        'finance_notice_at', 'finance_notice_reason', 'finance_done_at', 'finance_done_by',   // กล่องฝ่ายบัญชี (2026-12-23)
        'review_returned_at', 'review_returned_by', 'resubmitted_at', 'resubmitted_by',     // ตีกลับให้แก้ (2026-12-23)
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'snapshot' => 'array',
        'approved_at' => 'datetime',
        'approval_signed_at' => 'date',
        'paid_at' => 'date',
        'cancelled_at' => 'datetime',
        'finance_notice_at' => 'datetime',
        'finance_done_at' => 'datetime',
        'review_returned_at' => 'datetime',
        'resubmitted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // the approval inbox badge counts pending claims — refresh it when one is made / changes state (2026-12-21)
        static::saved(function (ExpenseClaim $c) {
            if ($c->wasRecentlyCreated || $c->wasChanged('status')) {
                \App\Services\Approvals\ApprovalInbox::forget();
                if ($c->finance_notice_at) {
                    \App\Services\Approvals\FinanceFollowUp::forget();   // ยกเลิก/ถอยสถานะ → ตัวเลขกล่องบัญชีเปลี่ยน
                }
            }
        });
    }

    public function expenses()
    {
        return $this->hasMany(EmployeeExpense::class);
    }

    /** Slips / receipts of the payment, per payment channel (2026-11-28). */
    /** Proofs of one payment channel (null = "not specified yet"), not the combined ones (2026-12-23). */
    public function channelProofs(?int $channelId): \Illuminate\Support\Collection
    {
        return $this->proofs->where('payment_channel_id', $channelId)->where('combined', false)->values();
    }

    /** Slips / receipts of the whole claim, attached in one place (2026-12-23). */
    public function combinedProofs(): \Illuminate\Support\Collection
    {
        return $this->proofs->where('combined', true)->values();
    }

    public function proofs()
    {
        return $this->hasMany(ExpenseClaimProof::class)->orderBy('id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function approvalRecorder()
    {
        return $this->belongsTo(User::class, 'approval_recorded_by');
    }

    /** ฝ่ายบัญชีที่กดเสร็จสิ้น (กล่องฝ่ายบัญชี 2026-12-23) */
    public function returnedBy()
    {
        return $this->belongsTo(User::class, 'review_returned_by');
    }

    public function resubmittedBy()
    {
        return $this->belongsTo(User::class, 'resubmitted_by');
    }

    /** Sent back by the reviewer: some people must be fixed first (2026-12-23). */
    public function isReturned(): bool
    {
        return $this->status === 'pending' && $this->review_returned_at !== null;
    }

    public function financeDoneBy()
    {
        return $this->belongsTo(User::class, 'finance_done_by');
    }

    public function payer()
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function paidBankAccount()
    {
        return $this->belongsTo(BankAccount::class, 'paid_bank_account_id');
    }

    public function ledgerEntry()
    {
        return $this->morphOne(LedgerEntry::class, 'source');
    }

    public function statusLabel(): string
    {
        return [
            'pending' => __('Awaiting approval'),
            'approved' => __('Approved — awaiting payment'),
            'paid' => __('Paid'),
            'cancelled' => __('Cancelled'),
        ][$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return ['pending' => 'warning', 'approved' => 'info', 'paid' => 'success', 'cancelled' => 'secondary'][$this->status] ?? 'secondary';
    }

    /** EC-2026-0001 — running number per year. Call inside a DB transaction. */
    public static function nextNumber(): string
    {
        $prefix = 'EC-' . now()->format('Y') . '-';
        $last = static::where('claim_no', 'like', $prefix . '%')->lockForUpdate()->orderByDesc('id')->value('claim_no');
        $seq = $last && preg_match('/(\d+)$/', $last, $m) ? (int) $m[1] + 1 : 1;

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
