<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Proof of the work behind an expense — e.g. a cropped screenshot showing the
 * employee's change-of-employer filing (2026-11-27). Stored on the private
 * disk; served through EmployeeExpenseController::file().
 */
class EmployeeExpenseFile extends Model
{
    protected $fillable = ['employee_expense_id', 'path', 'original_name', 'mime', 'size', 'created_by'];

    public function expense()
    {
        return $this->belongsTo(EmployeeExpense::class, 'employee_expense_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
