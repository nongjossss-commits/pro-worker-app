<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who opened which uploaded document, and when (security 2026-12-01 — PDPA). One row per
 * person, file and day (hits counts the rest), so pictures shown on every list page don't
 * flood the table. Written by StorageFileController; read in Super Admin → File access.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('path', 500);
            $table->date('day');
            $table->unsignedInteger('hits')->default(1);
            $table->string('ip', 45)->nullable();
            $table->string('how', 20)->nullable(); // image | document | download | …  (Sec-Fetch-Dest)
            $table->timestamp('first_at')->nullable();
            $table->timestamp('last_at')->nullable();
            $table->unique(['user_id', 'path', 'day']);
            $table->index(['day', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_access_logs');
    }
};
