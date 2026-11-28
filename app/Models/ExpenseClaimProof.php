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

    protected $fillable = ['expense_claim_id', 'payment_channel_id', 'kind', 'path', 'original_name', 'mime', 'size', 'created_by'];

    public function claim()
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
