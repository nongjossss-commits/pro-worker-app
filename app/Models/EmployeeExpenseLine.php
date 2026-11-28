<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a work expense: "ค่าเปลี่ยนนายจ้าง" 400.00 (2026-11-27). */
class EmployeeExpenseLine extends Model
{
    protected $fillable = ['employee_expense_id', 'description', 'amount', 'sort'];

    protected $casts = ['amount' => 'decimal:2'];

    public function expense()
    {
        return $this->belongsTo(EmployeeExpense::class, 'employee_expense_id');
    }
}
