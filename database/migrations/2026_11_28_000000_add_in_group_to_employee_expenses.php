<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Group expenses that can be opened again (2026-11-28).
 *
 * A group = a shared payment channel (payment_channels.is_shared) + one
 * expense per member made by the group popup (in_group = true). The group
 * popup edits exactly those; an expense a member adds on their own card later
 * (even paying through the group's QR) is a separate one (in_group = false).
 * A group's channel may be "not specified yet" (payment_channels.kind = 'none')
 * and filled in later for everybody at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employee_expenses', 'in_group')) {
            Schema::table('employee_expenses', function (Blueprint $table) {
                $table->boolean('in_group')->default(false)->after('payment_channel_id');
                $table->index(['payment_channel_id', 'in_group'], 'ee_group_idx');
            });
        }
        // expenses made by the selection-bar popup before this column existed
        DB::table('employee_expenses')
            ->whereIn('payment_channel_id', DB::table('payment_channels')->where('is_shared', true)->pluck('id'))
            ->update(['in_group' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('employee_expenses', 'in_group')) {
            Schema::table('employee_expenses', function (Blueprint $table) {
                $table->dropIndex('ee_group_idx');
                $table->dropColumn('in_group');
            });
        }
    }
};
