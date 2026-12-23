<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Where the money for work expenses is paid: a QR code (image files) and/or a
 * bank account of the payee. Own channel = one employee's expense; shared
 * (is_shared) = one QR / account for several employees' expenses, made from
 * the selection bar (2026-11-27).
 */
class PaymentChannel extends Model
{
    use SoftDeletes;

    protected $fillable = ['kind', 'payee_name', 'bank_name', 'account_number', 'note', 'files', 'is_shared', 'created_by'];

    protected $casts = ['files' => 'array', 'is_shared' => 'boolean'];

    public function expenses()
    {
        return $this->hasMany(EmployeeExpense::class);
    }

    /** "QR — นาย ก / กสิกร 123-4-56789-0" */
    public function summary(): string
    {
        $parts = array_filter([
            $this->payee_name,
            trim(($this->bank_name ?? '') . ' ' . ($this->account_number ?? '')),
        ]);
        if (! $this->isSpecified()) {
            return __('Payment channel not specified yet');
        }
        $kind = ['qr' => 'QR', 'bank' => __('Bank account'), 'other' => __('Other')][$this->kind] ?? $this->kind;

        return $kind . ($parts ? ' — ' . implode(' / ', $parts) : '');
    }

    /** kind 'none' = a group whose QR / account is filled in later (2026-11-28). */
    public function isSpecified(): bool
    {
        return $this->kind !== 'none';
    }

    /** Some expense using it is on a claim past "waiting for approval" → the channel can't change any more (2026-12-23). */
    public function isLocked(): bool
    {
        return $this->expenses()->whereHas('claim', fn ($c) => $c->where('status', '!=', 'pending'))->exists();
    }
}
