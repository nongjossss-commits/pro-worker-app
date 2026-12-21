<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-21 (เจ้าของ): หน้าตรวจการ์ดร่างจาก AI
 * 1) ai_typed_values — จดจำค่าที่คนพิมพ์ในช่อง (ที่ซ้ำกันได้ เช่น ประเภทวีซ่า สถานที่ออก วันที่ของล็อตเดียวกัน)
 *    ครั้งต่อไปกดเลือกจากรายการได้เลย
 * 2) ai_doc_lessons.words / from_slot — ตอนคนย้ายหน้าเอกสารไปช่องอื่น จำ "คำบนหน้า" ด้วย (ไม่ใช่แค่หน้าตาการจัดหน้า)
 *    และช่องที่ AI เลือกไว้ตอนแรก → ครั้งหน้าเอกสารแบบเดียวกันที่สแกนต่างกันก็จำได้
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_typed_values', function (Blueprint $t) {
            $t->id();
            $t->string('field', 60);
            $t->string('value', 191);
            $t->unsignedInteger('uses')->default(1);
            $t->timestamp('last_used_at')->nullable();
            $t->foreignId('last_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['field', 'value']);
        });
        Schema::table('ai_doc_lessons', function (Blueprint $t) {
            $t->string('from_slot', 40)->nullable()->after('slot');   // ช่องที่ AI จัดไว้ตอนแรก
            $t->text('words')->nullable()->after('ai_type');           // คำบนหน้า (ตัดชื่อเจ้าของ/ตัวเลขออก)
        });
        // บทเรียนเก่า: เติมคำบนหน้าจากผลการอ่านเดิม (ไม่ได้ก็ไม่เป็นไร — ใช้ลายนิ้วมือแบบเดิมต่อ)
        try {
            \App\Services\AiAssistant\AiFieldLearn::backfillLessons();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        Schema::table('ai_doc_lessons', function (Blueprint $t) {
            $t->dropColumn(['from_slot', 'words']);
        });
        Schema::dropIfExists('ai_typed_values');
    }
};
