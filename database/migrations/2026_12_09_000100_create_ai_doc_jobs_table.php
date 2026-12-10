<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ผู้ช่วย AI — สร้างลูกจ้างจากเอกสาร (2026-12-09)
 * พนักงานอัปโหลด PDF/รูป → เครื่อง AI ในออฟฟิศมารับไปอ่าน (แยกประเภทหน้า อ่าน MRZ ครอปพาสปอร์ต/บัตร)
 * → ส่งผลกลับมาเป็น "การ์ดร่าง" ให้คนตรวจแล้วกดยืนยันเอง ระบบไม่สร้างลูกจ้างเองโดยไม่มีคนยืนยัน
 * ไฟล์เก็บใน disk local (ไม่เปิดสาธารณะ) ที่ ai-doc-jobs/{id}/in และ /out
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_doc_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('employer_id')->nullable();
            $t->string('status', 20)->default('queued'); // queued / working / done / failed
            $t->json('inputs')->nullable();               // [{name, path, size}]
            $t->json('result')->nullable();               // ผลจากเครื่อง AI (หน้า/ประเภท/MRZ/ไฟล์ครอป)
            $t->json('created_employees')->nullable();    // {file name: employee id} ที่ยืนยันแล้ว
            $t->string('error', 500)->nullable();
            $t->timestamp('claimed_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
            $t->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_doc_jobs');
    }
};
