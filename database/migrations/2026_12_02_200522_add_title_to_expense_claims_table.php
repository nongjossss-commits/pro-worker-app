<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('expense_claims', function (Blueprint $table) {
            // What the claim is for, shown in the list before opening it (2026-12-02) — e.g.
            // "ค่าเปลี่ยนนายจ้างประจำเดือนพฤศจิกายน". claim_no alone doesn't say what it's about.
            $table->string('title')->nullable()->after('claim_no');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('expense_claims', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};
