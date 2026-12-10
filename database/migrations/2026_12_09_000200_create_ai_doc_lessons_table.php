<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ผู้ช่วย AI — สร้างลูกจ้างจากเอกสาร: "บทเรียนจากคน" (2026-12-09)
 * ทุกครั้งที่พนักงานย้ายหน้าเอกสารไปช่องอื่นจากที่ AI เสนอ แล้วกดยืนยัน
 * ระบบเก็บ "ลายนิ้วมือการจัดหน้า" ของหน้านั้น + ช่องที่คนเลือก
 * ครั้งต่อไปเจอหน้าแบบเดียวกัน (ฟอร์มเดียวกัน) เครื่อง AI จะวางช่องตามที่คนเคยจัด
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_doc_lessons', function (Blueprint $t) {
            $t->id();
            $t->text('sig');                        // ลายนิ้วมือการจัดหน้า (base64 1024 ไบต์)
            $t->string('slot', 40);                 // employee_doc_N / employeePhoto / loose (= ไม่แนบ)
            $t->string('ai_type', 40)->nullable();  // ประเภทที่ AI เดาไว้
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('ai_doc_job_id')->nullable();
            $t->timestamps();
            $t->index('id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_doc_lessons');
    }
};
