<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-head pricing without assigning employees to tiers first (2026-11-30).
 *
 * Price tiers are now only the price options of a finance tab. Employees go
 * on an installment straight away and each one's tier is picked on the bill —
 * then or later. `price_tier_id` remembers WHICH tier was picked (its name /
 * note for documents, the choice shown again when editing); the money is
 * still `unit_price` (the price at the time it was picked).
 *
 * NULL = not picked on the bill. Existing rows stay NULL: they keep their
 * unit_price, and the tier the employee was assigned to before (the tab's
 * pricing_tiers item_ids, left untouched) is still found for them — nothing
 * already billed changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_transaction_items', function (Blueprint $table) {
            $table->string('price_tier_id', 64)->nullable()->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('financial_transaction_items', function (Blueprint $table) {
            $table->dropColumn('price_tier_id');
        });
    }
};
