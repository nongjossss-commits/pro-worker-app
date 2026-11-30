<?php

namespace App\Support;

/**
 * Per-head prices of a finance tab (2026-11-30) — ONE rule for the bills, the
 * employee cards' finance status, the Finance hub and the documents.
 *
 * A tab's pricing tiers (financial_data.pricing_tiers) are the price options.
 * Employees are no longer assigned to a tier before billing: they go on an
 * installment and their tier is picked there (then or later). Per employee
 * on a bill (financial_transaction_items):
 *   unit_price     — the price picked (money; kept even if the tier changes)
 *   price_tier_id  — which tier was picked (name / note, shown again on edit)
 *
 * Before this, employees were put in a tier (tier.item_ids). That is kept as
 * it was and still counts: someone in a tier keeps that tier (and its price)
 * until a tier is picked for them on a bill — nothing billed before changes.
 *
 * Tier ids: a tier keeps its `id`; an older tier without one is "idx{n}" (its
 * place in the list) until the tab's prices are saved, which stores the ids.
 */
class PerHeadPricing
{
    /** The tiers, each with an `id`. */
    public static function tiers(?array $financialData): array
    {
        $tiers = array_values(is_array($financialData['pricing_tiers'] ?? null) ? $financialData['pricing_tiers'] : []);
        foreach ($tiers as $i => $t) {
            if (! is_array($t)) {
                $tiers[$i] = $t = [];
            }
            if (empty($t['id'])) {
                $tiers[$i]['id'] = 'idx' . $i;
            }
        }

        return $tiers;
    }

    public static function tierById(array $tiers, $id): ?array
    {
        if ($id === null || $id === '') {
            return null;
        }
        foreach ($tiers as $t) {
            if ((string) ($t['id'] ?? '') === (string) $id) {
                return $t;
            }
        }

        return null;
    }

    /**
     * The tier a screen picked: its id — or, from a page opened before this
     * change (old script still in the browser), its place in the list (0, 1, …).
     */
    public static function resolve(array $tiers, $picked): ?array
    {
        $t = self::tierById($tiers, $picked);
        if ($t === null && is_scalar($picked) && ctype_digit((string) $picked)) {
            $t = $tiers[(int) $picked] ?? null;
        }

        return $t;
    }

    /** The tier someone was assigned to before (tier.item_ids: item id, emp_{item}, emp_{employee}, employee id). */
    public static function legacyTier(array $tiers, $itemId, $employeeId = null): ?array
    {
        foreach ($tiers as $t) {
            $ids = array_map('strval', $t['item_ids'] ?? []);
            if (($itemId !== null && (in_array((string) $itemId, $ids, true) || in_array('emp_' . $itemId, $ids, true)))
                || ($employeeId && (in_array('emp_' . $employeeId, $ids, true) || in_array((string) $employeeId, $ids, true)))) {
                return $t;
            }
        }

        return null;
    }

    /**
     * The tier of an employee on a bill: the one picked on the bill, else the
     * one they were assigned to before. $item = ProductionItem with ->pivot.
     */
    public static function itemTier(array $tiers, $item): ?array
    {
        $picked = $item->pivot->price_tier_id ?? null;
        if ($picked !== null && $picked !== '') {
            return self::tierById($tiers, $picked);
        }

        return self::legacyTier($tiers, $item->id, $item->employee_id ?? null);
    }

    /**
     * Price of an employee on a bill — null = no price yet: the price picked
     * on the bill, else (older bills) the price of the tier they were in.
     */
    public static function itemPrice(array $tiers, $item): ?float
    {
        $snap = $item->pivot->unit_price ?? null;
        if ($snap !== null && $snap !== '') {
            return (float) $snap;
        }
        if (($item->pivot->price_tier_id ?? null) !== null && ($item->pivot->price_tier_id ?? '') !== '') {
            $t = self::tierById($tiers, $item->pivot->price_tier_id);

            return $t ? (float) ($t['price'] ?? 0) : null;
        }
        $t = self::legacyTier($tiers, $item->id, $item->employee_id ?? null);

        return $t ? (float) ($t['price'] ?? 0) : null;
    }
}
