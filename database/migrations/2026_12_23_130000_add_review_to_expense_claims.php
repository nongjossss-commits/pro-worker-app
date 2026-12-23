<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-23 (เจ้าของ): ผู้มีอำนาจตรวจใบเบิกออนไลน์ทีละลูกจ้าง — ผ่าน / ไม่ผ่าน (ตีกลับให้แก้)
 * employee_expenses.review_status: null = ยังไม่ตรวจ · passed · failed (ตีกลับ) · fixed (แก้แล้ว ส่งตรวจซ้ำ)
 * expense_claims.review_returned_at/by: ใบเบิกถูกตีกลับ รอแก้ไข (ยังเป็น "รออนุมัติ")
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_expenses', function (Blueprint $t) {
            $t->string('review_status', 10)->nullable()->after('expense_claim_id');
            $t->string('review_note', 1000)->nullable()->after('review_status');
            $t->foreignId('reviewed_by')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });
        Schema::table('expense_claims', function (Blueprint $t) {
            $t->timestamp('review_returned_at')->nullable()->after('finance_done_by');
            $t->foreignId('review_returned_by')->nullable()->after('review_returned_at')->constrained('users')->nullOnDelete();
            $t->timestamp('resubmitted_at')->nullable()->after('review_returned_by');
            $t->foreignId('resubmitted_by')->nullable()->after('resubmitted_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employee_expenses', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reviewed_by');
            $t->dropColumn(['review_status', 'review_note', 'reviewed_at']);
        });
        Schema::table('expense_claims', function (Blueprint $t) {
            $t->dropConstrainedForeignId('review_returned_by');
            $t->dropConstrainedForeignId('resubmitted_by');
            $t->dropColumn(['review_returned_at', 'resubmitted_at']);
        });
    }
};
