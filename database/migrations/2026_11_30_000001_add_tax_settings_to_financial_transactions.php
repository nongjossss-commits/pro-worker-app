<?php

use App\Models\FinancialTransaction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tax settings per installment (2026-11-30).
 *
 * VAT / WHT used to come only from the finance tab's settings (financial_data)
 * for every document. Now each installment has its own; the tab's settings are
 * for the Document Center's documents and are copied onto each NEW installment
 * as its starting values.
 *
 * Backfill: every existing installment gets the settings its documents use
 * TODAY (its tab's, with the same defaults the documents apply — VAT on 7 %,
 * not included, WHT off 3 %), so nothing printed for an existing bill changes,
 * and changing the tab's settings later no longer touches existing bills.
 * Only these new columns are written — amounts, payments and statuses are not.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->boolean('tax_vat_enabled')->nullable();
            $table->boolean('tax_vat_included')->nullable();
            $table->decimal('tax_vat_rate', 5, 2)->nullable();
            $table->boolean('tax_wht_enabled')->nullable();
            $table->decimal('tax_wht_rate', 5, 2)->nullable();
        });

        $groupData = [];
        $firstGroupOfOrder = [];
        $orderData = [];
        DB::table('financial_transactions')->select('id', 'production_order_id', 'production_financial_group_id')
            ->orderBy('id')
            ->chunk(500, function ($rows) use (&$groupData, &$firstGroupOfOrder, &$orderData) {
                foreach ($rows as $row) {
                    // the data the documents of this bill use today (ProductionDocumentController::show):
                    // its tab's — else the order's first tab's — else the order's own
                    $gid = $row->production_financial_group_id;
                    if (! $gid && $row->production_order_id) {
                        if (! array_key_exists($row->production_order_id, $firstGroupOfOrder)) {
                            $firstGroupOfOrder[$row->production_order_id] = DB::table('production_financial_groups')
                                ->where('production_order_id', $row->production_order_id)->orderBy('id')->value('id');
                        }
                        $gid = $firstGroupOfOrder[$row->production_order_id];
                    }
                    if ($gid) {
                        if (! array_key_exists($gid, $groupData)) {
                            $groupData[$gid] = self::decode(DB::table('production_financial_groups')->where('id', $gid)->value('financial_data'));
                        }
                        $data = $groupData[$gid];
                    } else {
                        if (! array_key_exists((int) $row->production_order_id, $orderData)) {
                            $orderData[(int) $row->production_order_id] = self::decode(DB::table('production_orders')->where('id', $row->production_order_id)->value('financial_data'));
                        }
                        $data = $orderData[(int) $row->production_order_id];
                    }

                    DB::table('financial_transactions')->where('id', $row->id)->update(FinancialTransaction::taxColumnsFrom($data));
                }
            });
    }

    private static function decode($v): array
    {
        if (is_array($v)) {
            return $v;
        }
        $d = is_string($v) ? json_decode($v, true) : null;

        return is_array($d) ? $d : [];
    }

    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table) {
            $table->dropColumn(['tax_vat_enabled', 'tax_vat_included', 'tax_vat_rate', 'tax_wht_enabled', 'tax_wht_rate']);
        });
    }
};
