<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * บทเรียนช่องข้อมูลจากคน (2026-12-10): ตอนอนุมัติ คนกรอก/แก้ค่าที่ AI ไม่ได้เติม → ถ้าเจอค่านั้นในตัวหนังสือของเอกสาร
 * จำไว้ว่า "ช่องนี้ อยู่หลังคำนี้ ในเอกสารแบบนี้ รูปแบบแบบนี้" ให้ตัวอ่านใช้กับคนถัดไป
 * ไม่เก็บค่าจริงของลูกจ้าง — เก็บแค่คำนำหน้า (ป้ายชื่อช่องบนเอกสาร) และรูปแบบ (เช่น AA9999999 / date)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_field_lessons', function (Blueprint $table) {
            $table->id();
            $table->string('field', 60);
            $table->string('doc_type', 40)->nullable();
            $table->string('before', 80);
            $table->string('shape', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('ai_doc_job_id')->nullable();
            $table->timestamps();
            $table->index(['field', 'doc_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_field_lessons');
    }
};
