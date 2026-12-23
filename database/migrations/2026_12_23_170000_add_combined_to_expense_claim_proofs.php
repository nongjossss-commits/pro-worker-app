<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-23 (เจ้าของ): สลิป / ใบเสร็จแนบรวมที่จุดเดียวของใบเบิก (ไม่ต้องแยกตามช่องทางทีละคน)
 * combined = true → หลักฐานของทั้งใบเบิก (payment_channel_id = null) — ต่างจาก "ยังไม่ระบุช่องทาง" (combined = false, channel null)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_claim_proofs', function (Blueprint $t) {
            $t->boolean('combined')->default(false)->after('payment_channel_id');
        });
    }

    public function down(): void
    {
        Schema::table('expense_claim_proofs', function (Blueprint $t) {
            $t->dropColumn('combined');
        });
    }
};
