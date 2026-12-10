<?php

namespace App\Services\AiAssistant;

/**
 * ป้ายว่า "การบันทึกนี้มาจากงาน AI ที่คนอนุมัติ" — ประวัติ (LogActivity) จะติด via=ai
 * ให้ AiObserver แยกได้ว่าค่าไหน AI เป็นคนเติม และคนมาแก้ทีหลังหรือไม่
 */
class AiApply
{
    public static bool $active = false;

    /** ทำงานในโหมด AI แล้วคืนค่าเดิมเสมอ (แม้ error) */
    public static function run(callable $fn)
    {
        $before = self::$active;
        self::$active = true;
        try {
            return $fn();
        } finally {
            self::$active = $before;
        }
    }
}
