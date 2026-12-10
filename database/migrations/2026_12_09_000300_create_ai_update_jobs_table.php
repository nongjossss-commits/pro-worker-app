<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ผู้ช่วย AI — "อัปเดตลูกจ้างที่มีอยู่แล้ว" จาก Excel ของลูกค้า หรือจากใบเสร็จ/ใบรับคำขอ (แนบเข้าการ์ดงาน)
     * เก็บแผน (ยังไม่บันทึก) → คนเลือก/ยืนยัน → บันทึก พร้อมผลลัพธ์ไว้ย้อนดู
     */
    public function up(): void
    {
        Schema::create('ai_update_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16);                 // excel | docs
            $table->string('status', 16)->index();      // mapping | queued | planned | done | failed
            $table->string('file_name')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('ai_doc_job_id')->nullable()->index();
            $table->json('options')->nullable();        // เมนู / ประเภทงาน / แท็บมติ / แผ่นงาน
            $table->json('mapping')->nullable();        // คอลัมน์ Excel → ช่องข้อมูล
            $table->json('plan')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });

        // แบบไฟล์ Excel ของแต่ละนายจ้าง (จำการจับคู่คอลัมน์ไว้ใช้ครั้งหน้า)
        Schema::create('ai_sheet_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('signature', 64)->index();
            $table->json('mapping');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['employer_id', 'signature']);
        });

        // งานอ่านเอกสาร: แยก "สร้างลูกจ้างใหม่" กับ "อัปเดต/แนบเข้าการ์ด"
        Schema::table('ai_doc_jobs', function (Blueprint $table) {
            $table->string('purpose', 16)->default('create')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('ai_doc_jobs', fn (Blueprint $table) => $table->dropColumn('purpose'));
        Schema::dropIfExists('ai_sheet_templates');
        Schema::dropIfExists('ai_update_jobs');
    }
};
