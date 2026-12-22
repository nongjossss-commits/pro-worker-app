<?php

namespace App\Services;

use App\Exceptions\DuplicateEmployeeException;
use App\Models\Employee;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * กันสร้างลูกจ้างซ้ำ (2026-12-22 เจ้าของ: ลูกจ้างคนเดียวกันถูกสร้าง 2–3 รายการ)
 *
 * สาเหตุที่พบ: บันทึกแล้วหน้าจอขึ้น error / เน็ตช้า / กดซ้ำ → กดบันทึกใหม่ → ได้อีกรายการ
 * กฎ (ทำงานใน Employee::creating → ทุกเมนู: ข้อมูลลูกจ้าง, Workflow, มติลงทะเบียน/ต่ออายุ, Import Excel, AI, Sales Lead):
 *  1) ล็อกเฉพาะ "ลูกจ้างคนนั้น" (ตามเลขพาสปอร์ต/เลขบัตร/ชื่อ+นายจ้าง) ระหว่างบันทึก — คำขอที่ 2 ของคนเดียวกันที่มาพร้อมกันถูกปฏิเสธ
 *     ลูกจ้างคนอื่น ไม่ต้องรอใคร: พนักงาน 5 คนบันทึกคนละรายพร้อมกันได้ทันที (ไม่มีหน่วงเวลาทั้งระบบ)
 *  2) คนเดียวกันเพิ่งถูกสร้างไม่เกิน 10 นาที (เลขเอกสารตรงกัน) หรือไม่เกิน 2 นาที (ไม่มีเลขเอกสาร: ชื่อ+นายจ้าง+วันเกิด)
 *     → ไม่สร้างใหม่ บอกว่าบันทึกไปแล้ว พร้อมลิงก์ไปคนเดิม
 * ซ้ำกับคนที่สร้างนานแล้ว: ใช้คำเตือน "พบข้อมูลซ้ำ" เดิมของแต่ละหน้า (ผู้ใช้เลือกได้) — ไม่เปลี่ยน
 */
class EmployeeCreateGuard
{
    public const ID_WINDOW_MINUTES = 10;

    public const NAME_WINDOW_SECONDS = 120;

    private const ID_FIELDS = ['employeePassport' => 'เลขพาสปอร์ต', 'employee_id_number' => 'เลขประจำตัว', 'pinkCardNo' => 'เลขบัตรชมพู', 'employeeWorkPermit' => 'เลขใบอนุญาตทำงาน'];

    /** ล็อกที่ถือไว้ระหว่างบันทึก (ปล่อยใน created) — key = spl_object_id ของ model */
    private static array $locks = [];

    public static function normalize(?string $v): string
    {
        $v = strtoupper((string) preg_replace('/[^0-9A-Za-zก-๙]/u', '', (string) $v));

        return in_array($v, ['', 'NA', 'NONE', 'NULL', 'ไม่มี'], true) || mb_strlen($v) < 5 ? '' : $v;
    }

    private static function nameKey(Employee $e): ?string
    {
        $name = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) ($e->employeeNameEn ?: $e->employeeNameTh))));
        if ($name === '') {
            return null;
        }

        return 'n:'.$name.'|'.(int) $e->employer_id.'|'.($e->employeeDob ? substr((string) $e->employeeDob, 0, 10) : '');
    }

    /** เรียกจาก Employee::creating */
    public static function check(Employee $e): void
    {
        $ids = [];
        foreach (self::ID_FIELDS as $f => $label) {
            $n = self::normalize($e->{$f} ?? null);
            if ($n !== '') {
                $ids[$f] = $n;
            }
        }
        $key = $ids ? 'i:'.reset($ids) : self::nameKey($e);
        if (! $key) {
            return;
        }

        // 1) ล็อกเฉพาะคนนี้ 15 วินาที (ปล่อยทันทีเมื่อบันทึกเสร็จ) — คำขอซ้ำที่มาพร้อมกันไม่ได้ล็อก = ปฏิเสธ
        $lock = null;
        try {
            // 60 วินาทีพอสำหรับบันทึกพร้อมไฟล์แนบ · ปกติปล่อยทันทีที่บันทึกเสร็จ (release)
            $lock = Cache::lock('employee-create:'.md5($key), 60);
            if (! $lock->get()) {
                throw new DuplicateEmployeeException(null, 'in_progress',
                    __('This employee is being saved right now (another click or another staff member). Please wait a moment and check the list before saving again.'));
            }
        } catch (DuplicateEmployeeException $x) {
            throw $x;
        } catch (\Throwable) {
            $lock = null;   // ที่เก็บแคชไม่รองรับล็อก → ใช้ข้อ 2 อย่างเดียว
        }

        try {
            $dupe = self::recent($e, $ids);
        } catch (\Throwable) {
            $dupe = null;
        }
        if ($dupe) {
            $lock?->release();
            $who = optional(\App\Models\ActivityLog::where('subject_type', Employee::class)->where('subject_id', $dupe->id)->where('action', 'create')->latest('id')->first())->user?->name;
            throw new DuplicateEmployeeException($dupe->id, 'recent', __(':name was already saved :ago:by — not saved again. Open the existing record instead of saving a second copy.', [
                'name' => $dupe->employeeNameEn ?: $dupe->employeeNameTh,
                'ago' => $dupe->created_at?->diffForHumans() ?? '',
                'by' => $who ? ' '.__('by :user', ['user' => $who]) : '',
            ]));
        }
        if ($lock) {
            self::$locks[spl_object_id($e)] = $lock;
            // บันทึกเป็นชุด (transaction) แล้วล้มกลางทาง → ไม่มีอะไรถูกบันทึก → ปล่อยล็อกทันที ให้กดบันทึกใหม่ได้เลย
            if (\Illuminate\Support\Facades\DB::transactionLevel() > 0 && method_exists(\Illuminate\Support\Facades\DB::connection(), 'afterRollBack')) {
                $oid = spl_object_id($e);
                \Illuminate\Support\Facades\DB::afterRollBack(function () use ($lock, $oid) {
                    unset(self::$locks[$oid]);
                    try {
                        $lock->release();
                    } catch (\Throwable) {
                    }
                });
            }
        }
    }

    /** เรียกจาก Employee::created — ปล่อยล็อกให้บันทึกคนถัดไปได้ทันที */
    public static function release(Employee $e): void
    {
        $id = spl_object_id($e);
        // อยู่ในชุดบันทึกเดียวกัน (transaction) → คนอื่นยังมองไม่เห็นแถวนี้จนกว่าจะ commit → ปล่อยหลัง commit
        if (isset(self::$locks[$id]) && \Illuminate\Support\Facades\DB::transactionLevel() > 0) {
            $lock = self::$locks[$id];
            unset(self::$locks[$id]);
            \Illuminate\Support\Facades\DB::afterCommit(function () use ($lock) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                }
            });

            return;
        }
        if (isset(self::$locks[$id])) {
            try {
                self::$locks[$id]->release();
            } catch (\Throwable) {
            }
            unset(self::$locks[$id]);
        }
    }

    private static function recent(Employee $e, array $ids): ?Employee
    {
        $q = Employee::withoutGlobalScopes()->whereNull('deleted_at');
        if ($ids) {
            $since = now()->subMinutes(self::ID_WINDOW_MINUTES);
            $q->where('created_at', '>=', $since)->where(function ($w) use ($ids) {
                foreach ($ids as $f => $n) {
                    // เทียบแบบตัดช่องว่าง/ขีด (REPLACE ใช้ได้ทั้ง SQLite และ MySQL)
                    $w->orWhereRaw("UPPER(REPLACE(REPLACE(REPLACE({$f}, ' ', ''), '-', ''), '.', '')) = ?", [$n]);
                }
            });
        } else {
            $name = $e->employeeNameEn ?: $e->employeeNameTh;
            $col = $e->employeeNameEn ? 'employeeNameEn' : 'employeeNameTh';
            $q->where('created_at', '>=', now()->subSeconds(self::NAME_WINDOW_SECONDS))
                ->where('employer_id', $e->employer_id)
                ->whereRaw("UPPER(TRIM({$col})) = ?", [mb_strtoupper(trim((string) $name))]);
            if ($e->employeeDob) {
                $q->whereDate('employeeDob', substr((string) $e->employeeDob, 0, 10));
            }
        }

        return $q->latest('id')->first();
    }
}
