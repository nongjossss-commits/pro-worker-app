<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One employee (job item) on a "ไม่คิดค่าใช้จ่าย" waiver (2026-11-30). */
class FinanceWaiverItem extends Model
{
    protected $fillable = ['finance_waiver_id', 'production_item_id', 'employee_id'];

    public function waiver(): BelongsTo
    {
        return $this->belongsTo(FinanceWaiver::class, 'finance_waiver_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ProductionItem::class, 'production_item_id')->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id')->withoutGlobalScope('employerTenancy')->withTrashed();
    }
}
