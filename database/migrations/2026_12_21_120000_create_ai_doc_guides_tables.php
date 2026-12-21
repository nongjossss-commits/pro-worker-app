<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * สมุดคู่มือเอกสารของ AI (2026-12-21 เจ้าของ) — คนสอน AI ทีละแบบเอกสาร:
 * แบบเอกสาร (หมวด ช่วงที่ใช้ได้ รอยต่อ หมายเหตุ ประเภทใบอนุญาตทำงาน) → หน้าตัวอย่าง → กรอบไฮไลต์บนหน้า (ช่องอะไร + คำอธิบาย)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_doc_guides', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('category', 30)->default('other');            // passport, visa, work_permit, pink_card, receipt, resolution, other
            $t->foreignId('work_permit_type_id')->nullable()->constrained('work_permit_types')->nullOnDelete();
            $t->date('valid_from')->nullable();                       // แบบเอกสารนี้เริ่มใช้
            $t->date('valid_until')->nullable();                      // หมดช่วงใช้ (มติเก่า)
            $t->text('transition_note')->nullable();                  // รอยต่อ เช่น หมดอายุ … แต่เปิดให้ต่อได้ถึง …
            $t->text('notes')->nullable();                            // จุดสังเกต / วิธีตรวจ
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('ai_doc_guide_pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ai_doc_guide_id')->constrained('ai_doc_guides')->cascadeOnDelete();
            $t->string('path');                                       // รูปหน้า (ดิสก์ส่วนตัว)
            $t->string('source_name')->nullable();                    // ชื่อไฟล์ที่อัปโหลด
            $t->unsignedSmallInteger('page_no')->default(1);          // หน้าที่เท่าไรของไฟล์
            $t->string('side', 20)->nullable();                       // front / back / page
            $t->unsignedInteger('width')->default(0);
            $t->unsignedInteger('height')->default(0);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('ai_doc_guide_marks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ai_doc_guide_page_id')->constrained('ai_doc_guide_pages')->cascadeOnDelete();
            $t->string('field', 60)->nullable();                      // ช่องข้อมูลลูกจ้าง หรือ other
            $t->text('label')->nullable();                            // คำอธิบายที่คนพิมพ์
            $t->decimal('x', 6, 5);                                   // ตำแหน่ง/ขนาด เป็นสัดส่วนของหน้า 0–1
            $t->decimal('y', 6, 5);
            $t->decimal('w', 6, 5);
            $t->decimal('h', 6, 5);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_doc_guide_marks');
        Schema::dropIfExists('ai_doc_guide_pages');
        Schema::dropIfExists('ai_doc_guides');
    }
};
