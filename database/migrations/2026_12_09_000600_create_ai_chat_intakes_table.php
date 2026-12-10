<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * แชทรับไฟล์ (2026-12-09): ไฟล์ + คำสั่งที่ส่งในแชทผู้ช่วย AI → ระบบอ่านคำสั่ง ถามกลับถ้าไม่ครบ
     * → ส่งงานเข้าฮับเอกสาร (ai_doc_jobs / ai_update_jobs) · เก็บไว้ย้อนดูว่าใครสั่งอะไร
     */
    public function up(): void
    {
        Schema::create('ai_chat_intakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('command')->nullable();          // ข้อความที่ผู้ใช้พิมพ์สั่ง
            $table->json('files');                        // [{name, path, size, ext, group}]
            $table->json('state')->nullable();            // สิ่งที่เข้าใจแล้ว: action, employer_id, destination, work_type_id, tab_id, grouping
            $table->string('status', 16)->index();        // asking | sent | cancelled
            $table->json('result')->nullable();           // งานที่ส่งเข้าฮับ
            $table->timestamps();
        });
        Schema::table('ai_doc_jobs', function (Blueprint $table) {
            $table->json('options')->nullable()->after('inputs');   // ปลายทางที่สั่งไว้ (ข้อมูลลูกจ้าง / Workflow / มติ)
        });
    }

    public function down(): void
    {
        Schema::table('ai_doc_jobs', fn (Blueprint $table) => $table->dropColumn('options'));
        Schema::dropIfExists('ai_chat_intakes');
    }
};
