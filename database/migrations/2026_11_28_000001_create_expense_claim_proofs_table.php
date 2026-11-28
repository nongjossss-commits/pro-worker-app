<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proof that an expense claim was paid, per payment channel (2026-11-28):
 * kind 'slip' = the transfer slip / proof of payment, kind 'receipt' = the
 * receipt the payee's system issued — the pair is kept together so the books
 * can show "money out → this slip → this receipt". A shared (group) QR gets
 * one set for everybody paid through it. payment_channel_id null = the
 * expenses of the claim that have no payment channel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_claim_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained('expense_claims')->cascadeOnDelete();
            $table->unsignedBigInteger('payment_channel_id')->nullable();
            $table->string('kind', 10);                 // slip | receipt
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['expense_claim_id', 'payment_channel_id'], 'ecp_claim_channel_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_claim_proofs');
    }
};
