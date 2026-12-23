<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * 2026-12-23 (เจ้าของ): ผู้มีอำนาจอนุมัติ/จ่ายใบเบิกเองทางออนไลน์ → แจ้งฝ่ายบัญชีที่ได้รับมอบหมาย (ทุกคนเห็นเหมือนกัน)
 * คนใดคนหนึ่งตรวจแล้วกด "เสร็จสิ้น" → ปิดงาน และบันทึกว่าใครกด
 * - finance_notice_at / finance_notice_reason: เข้ากล่องบัญชีเมื่อไร เพราะอะไร (approved | paid)
 * - finance_done_at / finance_done_by: บัญชีกดเสร็จสิ้น
 * ใบเบิกเดิมทั้งหมดไม่เข้ากล่อง (ไม่มี finance_notice_at) — เริ่มนับจากนี้
 * สิทธิ์ใหม่ receive-expense-claim-updates — Super Admin ติ๊กให้รายคน (Admin ไม่ได้อัตโนมัติ)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_claims', function (Blueprint $t) {
            $t->timestamp('finance_notice_at')->nullable()->after('paid_by');
            $t->string('finance_notice_reason', 20)->nullable()->after('finance_notice_at');
            $t->timestamp('finance_done_at')->nullable()->after('finance_notice_reason');
            $t->foreignId('finance_done_by')->nullable()->after('finance_done_at')->constrained('users')->nullOnDelete();
            $t->index(['finance_notice_at', 'finance_done_at']);
        });

        $perm = Permission::firstOrCreate(['name' => 'receive-expense-claim-updates', 'guard_name' => 'web']);
        if ($admin = Role::where('name', 'admin')->where('guard_name', 'web')->first()) {
            if ($admin->hasPermissionTo($perm)) {
                $admin->revokePermissionTo($perm);
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('expense_claims', function (Blueprint $t) {
            $t->dropIndex(['finance_notice_at', 'finance_done_at']);
            $t->dropConstrainedForeignId('finance_done_by');
            $t->dropColumn(['finance_notice_at', 'finance_notice_reason', 'finance_done_at']);
        });
        Permission::where('name', 'receive-expense-claim-updates')->delete();
    }
};
