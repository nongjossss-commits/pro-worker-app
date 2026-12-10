<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ผู้ช่วย AI "นักเรียนช่างถาม" (Jarvis ระยะ 3–4, 2026-12-10)
 * - ai_questions: สิ่งที่ AI สังเกตจากการใช้งานของคนแล้วสงสัย (แก้ค่าที่ AI กรอก / แก้หลายช่องคู่กัน / ขัดกับความรู้ที่จดไว้)
 *   ทีมตอบได้ภายหลัง · คำตอบจดเป็นความรู้ได้
 * - ai_knowledge: สมุดความรู้ที่คนยืนยันแล้ว — ส่งให้ AI ตอบคำถามอ่านทุกครั้ง
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_questions', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);                         // correction | pattern | contradiction
            $table->string('fingerprint', 120)->unique();       // เรื่องเดียวกันไม่ถามซ้ำ
            $table->string('title');
            $table->text('body');
            $table->json('evidence')->nullable();
            $table->unsignedInteger('seen_count')->default(1);
            $table->string('status', 20)->default('open');     // open | answered | dismissed
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'updated_at']);
        });

        Schema::create('ai_knowledge', function (Blueprint $table) {
            $table->id();
            $table->string('topic', 120)->nullable();
            $table->text('rule');
            $table->string('source', 20)->default('team');      // team | answer | chat
            $table->foreignId('ai_question_id')->nullable()->constrained('ai_questions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_knowledge');
        Schema::dropIfExists('ai_questions');
    }
};
