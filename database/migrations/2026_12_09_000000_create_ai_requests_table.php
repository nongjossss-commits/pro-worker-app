<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * ผู้ช่วย AI (2026-12-09): คิวคำถามของพนักงาน — สมอง AI อยู่ที่เครื่องในออฟฟิศ
 * (AI Team Hub) มารับงานจากคิวนี้เอง เซิร์ฟเวอร์ไม่ต้องติดตั้งโปรแกรมเพิ่ม
 * สิทธิ์ use-ai-assistant: Super Admin มีเสมอ, Admin/Staff ต้องติ๊กให้รายคน
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->text('message');
            $t->string('status', 20)->default('queued'); // queued / working / done / failed
            $t->text('reply')->nullable();
            $t->json('data')->nullable();                // ตาราง/ปุ่มดาวน์โหลดที่ AI แนบมา
            $t->string('error', 500)->nullable();
            $t->timestamp('claimed_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
            $t->index(['user_id', 'id']);
        });

        Permission::firstOrCreate(['name' => 'use-ai-assistant', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_requests');
        Permission::where('name', 'use-ai-assistant')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
