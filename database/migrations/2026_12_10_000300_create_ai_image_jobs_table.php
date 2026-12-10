<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ปุ่ม AI Enhance รูปพนักงาน (2026-12-10): ส่งให้การ์ดจอของเครื่อง AI ในออฟฟิศทำ — คิวงานสั้นๆ ลบไฟล์ทิ้งเมื่อเสร็จ */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_image_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('queued')->index(); // queued · working · done · failed · cancelled
            $table->unsignedTinyInteger('upscale')->default(2);
            $table->string('error', 500)->nullable();
            $table->string('device', 120)->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_image_jobs');
    }
};
