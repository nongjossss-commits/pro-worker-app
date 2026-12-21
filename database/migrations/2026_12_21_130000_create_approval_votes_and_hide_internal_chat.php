<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-21 (เจ้าของ):
 * 1) กล่องอนุมัติของผู้บริหาร — เก็บการอนุมัติของแต่ละคนแยกไว้ (approval_votes) รองรับอนาคต "ต้องอนุมัติ 2–3 คน"
 *    ตอนนี้ 1 คนพอ (ตั้งค่าได้ที่กล่องอนุมัติ โดย Super Admin — super_admin_settings key approval_policy)
 * 2) ซ่อนแชทภายใน — ตั้งค่า internal_chat = ไม่แสดง (เปิดกลับได้ที่ Super Admin → ตั้งค่าเมนู) · ไม่ลบข้อมูลแชท
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_votes', function (Blueprint $t) {
            $t->id();
            $t->string('approvable_type');                 // เช่น expense_claim (ApprovalInbox::TYPES)
            $t->unsignedBigInteger('approvable_id');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('method', 20)->default('direct');   // direct = กดในระบบ · paper = บันทึกลายเซ็นบนกระดาษ
            $t->string('signer_name')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index(['approvable_type', 'approvable_id']);
        });

        if (Schema::hasTable('super_admin_settings') && ! DB::table('super_admin_settings')->where('key', 'internal_chat')->exists()) {
            DB::table('super_admin_settings')->insert(['key' => 'internal_chat', 'is_visible' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        \Illuminate\Support\Facades\Cache::forget('super_admin_settings');   // SuperAdminService::CACHE_KEY — take effect now
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_votes');
        if (Schema::hasTable('super_admin_settings')) {
            DB::table('super_admin_settings')->where('key', 'internal_chat')->delete();
        }
    }
};
