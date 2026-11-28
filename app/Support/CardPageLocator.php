<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Links that point at one job card (?order=…&item=…, e.g. the status badges
 * on the Employees menu cards) must open the page of the list that holds that
 * card. The Workflow / Pre-Production lists show 20 / 50 / 100 cards per page
 * sorted by employer code, so a card past the first page was never found and
 * the link just showed page 1 (2026-11-28). Registration / Renewal do the same
 * by employer (highlight_employer_id) in their own controllers.
 */
class CardPageLocator
{
    /**
     * @param  Builder  $sorted  the list query with its filters AND its final ordering, before paginate()
     */
    public static function redirectToOrderPage(Request $request, Builder $sorted, $perPage): ?RedirectResponse
    {
        $orderId = (int) $request->query('order');
        if ($orderId <= 0 || $request->filled('page') || $request->ajax() || $request->wantsJson()) {
            return null;
        }
        $perPage = max(1, (int) $perPage);

        // get() (not pluck()): the ordering uses the withCount() columns, which a
        // pluck() would drop from the select
        $ids = (clone $sorted)->get()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $position = array_search($orderId, $ids, true);
        if ($position === false) {
            return null; // not in this list (other tab, finished, filtered out) — open as asked
        }
        $page = intdiv($position, $perPage) + 1;

        return $page > 1 ? redirect()->to($request->fullUrlWithQuery(['page' => $page])) : null;
    }

    /**
     * The page of an employer's employee list (Registration / Renewal, 100 a
     * page) to open: the one holding ?highlight_employee_id= when a link points
     * at that employee and no page was asked for — else the page asked for.
     *
     * @param  iterable  $ids  employee ids in list order
     */
    public static function employeePage(Request $request, iterable $ids, $perPage): int
    {
        $asked = max(1, (int) $request->input('page', 1));
        $target = (int) $request->input('highlight_employee_id');
        if ($target <= 0 || $request->filled('page')) {
            return $asked;
        }
        $position = 0;
        foreach ($ids as $id) {
            if ((int) $id === $target) {
                return intdiv($position, max(1, (int) $perPage)) + 1;
            }
            $position++;
        }

        return $asked;
    }
}
