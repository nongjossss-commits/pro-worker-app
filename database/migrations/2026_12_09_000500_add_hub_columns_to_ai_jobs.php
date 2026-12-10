<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ฮับเอกสาร AI (2026-12-09): ทีมช่วยกันตรวจ/อนุมัติ · แยก "รออนุมัติ" กับ "อนุมัติแล้ว"
     * · บันทึกว่าใครอนุมัติลูกจ้างแต่ละคน และใครปิดชุด / ใครบันทึกงานอัปเดต
     */
    public function up(): void
    {
        Schema::table('ai_doc_jobs', function (Blueprint $table) {
            $table->json('approvals')->nullable()->after('created_employees');   // {ไฟล์: {by, name, at}}
            $table->timestamp('closed_at')->nullable()->after('finished_at');
            $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
        });
        Schema::table('ai_update_jobs', function (Blueprint $table) {
            $table->foreignId('applied_by')->nullable()->after('applied_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_update_jobs', fn (Blueprint $table) => $table->dropConstrainedForeignId('applied_by'));
        Schema::table('ai_doc_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn(['approvals', 'closed_at']);
        });
    }
};
