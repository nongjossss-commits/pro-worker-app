<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ลูกจ้างคนเดียวกันถูกส่งมาบันทึกซ้ำ (กดซ้ำ / เน็ตช้าแล้วกดใหม่ / หน้าจอขึ้น error แต่จริงๆ บันทึกไปแล้ว)
 * โยนจาก App\Services\EmployeeCreateGuard (Employee::creating) — ทุกเมนูที่สร้างลูกจ้างได้รับกฎเดียวกัน (2026-12-22)
 * render(): AJAX → JSON 409 พร้อมลิงก์คนที่บันทึกไปแล้ว · ฟอร์มปกติ → กลับหน้าเดิมพร้อมข้อความ
 */
class DuplicateEmployeeException extends Exception
{
    public function __construct(
        public readonly ?int $existingId,
        public readonly string $reason,          // 'recent' | 'in_progress'
        string $message,
    ) {
        parent::__construct($message);
    }

    public function render(Request $request)
    {
        $url = $this->existingId ? route('employees.show', $this->existingId) : null;
        $payload = [
            'success' => false, 'ok' => false,
            'error' => $this->getMessage(), 'message' => $this->getMessage(),
            'error_code' => 'employee_duplicate_'.$this->reason,
            'duplicate' => true, 'employee_id' => $this->existingId, 'employee_url' => $url,
        ];
        if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
            return response()->json($payload, Response::HTTP_CONFLICT);
        }

        return back()->withInput()->with('error', $this->getMessage())->withErrors(['duplicate' => $this->getMessage()]);
    }
}
