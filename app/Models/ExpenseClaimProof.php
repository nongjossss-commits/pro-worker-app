<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Proof of payment of an expense claim, per payment channel (2026-11-28):
 * 'slip' (transfer slip) or 'receipt' (receipt from the payee's system).
 * Private disk; served by ExpenseClaimController::proofFile().
 */
class ExpenseClaimProof extends Model
{
    public const KINDS = ['slip', 'receipt'];

    /** combined: proof of the whole claim, attached in one place (2026-12-23) */
    protected $casts = ['combined' => 'boolean'];

    protected $fillable = ['expense_claim_id', 'payment_channel_id', 'combined', 'employee_id', 'source_field', 'kind', 'path', 'original_name', 'mime', 'size', 'created_by'];   // employee_id + source_field: copied from an employee's attachment on the claim page (2026-12-23)

    public function claim()
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
