<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Notification extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'employee_id',
        'employer_id',
        'type',
        'message',
        'due_date',
        'status',
        'days_remaining',
        'cancellation_reason',
        'cancelled_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'due_date' => 'date',
        'cancelled_at' => 'datetime',
    ];

    /**
     * ลูกจ้างที่ถูกแจ้งออก (terminated_at มีค่า — อยู่ในเมนู "ลูกจ้างที่ถูกแจ้งออก") ยังไม่ได้แจ้งเข้านายจ้างใหม่
     * → ไม่แสดงการแจ้งเตือนของคนนั้นเลย (90 วัน พาสปอร์ต วีซ่า ใบอนุญาตทำงาน ประกัน ฯลฯ) (2026-12-21 เจ้าของ)
     * แจ้งเข้านายจ้างใหม่ / กู้คืน / ย้ายนายจ้าง (terminated_at กลับเป็นว่าง) → การแจ้งเตือนกลับมาทันที
     * ซ่อนตอนอ่านเท่านั้น แถวยังอยู่ (สถานะ "ยกเลิก" ที่ผู้ใช้กดไว้ก็ยังอยู่)
     * app:check-expiries ปิดกฎนี้ระหว่างทำงาน (ต้องเห็นทุกแถว ไม่งั้นสร้างซ้ำ) — ดู withNotifiedOut()
     */
    public static bool $includeNotifiedOut = false;

    protected static function booted(): void
    {
        static::addGlobalScope('hide_notified_out', function ($q) {
            if (static::$includeNotifiedOut) {
                return;
            }
            $t = $q->getModel()->getTable();
            $q->where(fn ($w) => $w->whereNull($t.'.employee_id')->orWhereNotExists(fn ($e) => $e->selectRaw('1')->from('employees')
                ->whereColumn('employees.id', $t.'.employee_id')->whereNotNull('employees.terminated_at')));
        });
    }

    /** ทำงานโดยเห็นแถวของลูกจ้างที่ถูกแจ้งออกด้วย (ใช้ใน app:check-expiries) */
    public static function withNotifiedOut(callable $fn)
    {
        $before = static::$includeNotifiedOut;
        static::$includeNotifiedOut = true;
        try {
            return $fn();
        } finally {
            static::$includeNotifiedOut = $before;
        }
    }

    /**
     * Get the days remaining dynamically.
     * Overrides the database column value.
     *
     * @param mixed $value
     * @return int
     */
    public function getDaysRemainingAttribute($value)
    {
        if ($this->due_date) {
            return (int) Carbon::now()->startOfDay()->diffInDays($this->due_date, false);
        }
        return $value;
    }

    /**
     * Get the employee that the notification belongs to.
     */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Get the employer that the notification belongs to.
     */
    public function employer()
    {
        return $this->belongsTo(Employer::class);
    }
}
