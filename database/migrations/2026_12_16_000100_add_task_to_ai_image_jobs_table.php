<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-16 — งานรูปของเครื่อง AI ในออฟฟิศมีหลายแบบ:
 * enhance = ซ่อมหน้าให้ชัด (GFPGAN) · cutout = ตัดพื้นหลังแบบรู้ว่าเป็นคน · idphoto = จัดวางเป็นรูปติดบัตร
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_image_jobs', function (Blueprint $table) {
            $table->string('task', 20)->default('enhance')->after('status');
            $table->json('options')->nullable()->after('upscale');
            $table->json('info')->nullable()->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('ai_image_jobs', function (Blueprint $table) {
            $table->dropColumn(['task', 'options', 'info']);
        });
    }
};
