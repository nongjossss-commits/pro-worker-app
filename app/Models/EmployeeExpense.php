<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A work expense recorded on an employee's job card (2026-11-27) — lines
 * (what + how much), proof-of-work files, the payment channel. Belongs to
 * the card it was made on (context_type + context_id: a production item for
 * Pre-Production / Workflow, the resolution tab for Registration / Renewal).
 * Open until accounting puts it on an expense claim; then locked.
 */
class EmployeeExpense extends Model
{
    use SoftDeletes;

    public const MENUS = ['pre_production', 'workflow', 'registration', 'renewal'];

    protected $fillable = [
        'employee_id', 'employer_id', 'menu', 'context_type', 'context_id', 'context_label',
        'payment_channel_id', 'in_group', 'expense_claim_id', 'total', 'note', 'created_by', 'updated_by',
        'review_status', 'review_note', 'reviewed_by', 'reviewed_at',   // ตรวจรายคน ผ่าน/ไม่ผ่าน (2026-12-23)
    ];

    // in_group: made / edited by a group popup (one per member of that shared channel) (2026-11-28)
    protected $casts = ['total' => 'decimal:2', 'in_group' => 'boolean', 'reviewed_at' => 'datetime'];

    public const REVIEW_LABELS = ['passed' => 'Passed', 'failed' => 'Returned for fixing', 'fixed' => 'Fixed — check again'];

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function employer()
    {
        return $this->belongsTo(Employer::class)->withTrashed();
    }

    public function lines()
    {
        return $this->hasMany(EmployeeExpenseLine::class)->orderBy('sort')->orderBy('id');
    }

    public function files()
    {
        return $this->hasMany(EmployeeExpenseFile::class)->orderBy('id');
    }

    public function paymentChannel()
    {
        return $this->belongsTo(PaymentChannel::class)->withTrashed();
    }

    public function claim()
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Can't be changed any more: on a claim that is no longer waiting for approval.
     * 2026-12-23 (owner): while the claim waits for approval its people can still be
     * fixed — lines, QR, proof (the claim total follows) — see isOnClaim() for delete.
     */
    public function isLocked(): bool
    {
        return $this->expense_claim_id !== null && $this->claim?->status !== 'pending';
    }

    /** On a claim at all → can't be deleted (take it off the claim instead). */
    public function isOnClaim(): bool
    {
        return $this->expense_claim_id !== null;
    }

    public function scopeOpen($q)
    {
        return $q->whereNull('expense_claim_id');
    }

    /**
     * Where the money of this expense is (2026-11-28) — one clear status per
     * expense, so a card with one paid and one unpaid expense shows both:
     * 'open' (recorded, not on a claim) · 'pending' (on a claim awaiting
     * approval) · 'approved' (approved, awaiting payment) · 'paid'.
     * (A cancelled claim frees its expenses, so they are 'open' again.)
     */
    public function stage(): string
    {
        if (! $this->expense_claim_id || ! $this->claim || $this->claim->status === 'cancelled') {
            return 'open';
        }

        return in_array($this->claim->status, ['pending', 'approved', 'paid'], true) ? $this->claim->status : 'open';
    }

    public const STAGE_COLORS = ['open' => 'warning', 'pending' => 'secondary', 'approved' => 'info', 'paid' => 'success'];

    public static function stageLabel(string $stage): string
    {
        return [
            'open' => __('Not claimed yet'),
            'pending' => __('On a claim — awaiting approval'),
            'approved' => __('Approved — awaiting payment'),
            'paid' => __('Paid'),
        ][$stage] ?? $stage;
    }

    public function menuLabel(): string
    {
        return [
            'pre_production' => 'Pre-Production',
            'workflow' => 'Workflow',
            'registration' => __('Registration Resolution'),
            'renewal' => __('Renewal Resolution'),
        ][$this->menu] ?? $this->menu;
    }

    /** The job card this expense was recorded on (Workflow / Pre-Production / Registration / Renewal) — 2026-12-04. */
    public function cardUrl(): ?string
    {
        return \App\Services\Expenses\ExpenseCardContext::cardUrl((string) $this->context_type, (int) $this->context_id, (int) $this->employee_id, $this->employer_id ? (int) $this->employer_id : null);
    }

    /** total = sum of the lines (never typed). */
    public function recalcTotal(): void
    {
        $this->total = round((float) $this->lines()->sum('amount'), 2);
        $this->save();
    }
}
