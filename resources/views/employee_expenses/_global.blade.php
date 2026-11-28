{{--
    Work expenses on job cards + expense claims — shared popup and script
    (2026-11-27). Included once by layouts/app for users who may see them.
    Card buttons: <x-expense-button>; selection-bar items:
    employee_expenses._selection_items. Logic: public/js/employee-expenses.js.
--}}
<div class="modal fade" id="expenseModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="expenseModalTitle"><i class="bi bi-receipt-cutoff me-2 text-warning"></i>{{ __('Work expenses') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body" id="expenseModalBody"></div>
        </div>
    </div>
</div>
<style>
    .xp-btn .xp-count { font-size: .65rem; }
    .xp-thumbs { display: flex; flex-wrap: wrap; gap: .4rem; }
    .xp-thumb { position: relative; width: 84px; height: 84px; border: 1px solid var(--bs-border-color); border-radius: .4rem; overflow: hidden; background: var(--bs-tertiary-bg); display: flex; align-items: center; justify-content: center; font-size: .65rem; text-align: center; }
    .xp-thumb img { width: 100%; height: 100%; object-fit: cover; }
    /* remove: quiet until pointed at (2026-11-28) — a saved file is only marked, with ↺ to keep it */
    .xp-thumb .xp-x { position: absolute; top: 2px; right: 2px; border: 0; border-radius: 50%; width: 20px; height: 20px; line-height: 18px; padding: 0; background: rgba(255, 255, 255, .9); color: var(--bs-secondary-color); font-size: .7rem; box-shadow: 0 1px 3px rgba(0,0,0,.25); opacity: .55; transition: opacity .15s, color .15s, background .15s; }
    .xp-thumb:hover .xp-x, .xp-thumb .xp-x:focus { opacity: 1; }
    .xp-thumb .xp-x:hover { background: var(--bs-danger); color: #fff; }
    .xp-thumb[data-att-view] { cursor: zoom-in; }
    .xp-thumb.has-thumb > i { display: none; }
    .xp-thumb .xp-kind { position: absolute; left: 0; right: 0; bottom: 0; font-size: .6rem; text-align: center; background: rgba(0,0,0,.55); color: #fff; }
    /* expense button: one badge per status — not claimed / on a claim / paid (2026-11-28) */
    .xp-btn .xp-st { font-size: .65rem; margin-left: .15rem; }
    .xp-btn.xp-all-paid { border-color: var(--bs-success); color: var(--bs-success); }
    .xp-btn.xp-all-paid:hover { background: var(--bs-success); color: #fff; }
    .xp-thumb.is-removed { opacity: .35; }
    .xp-drop { border: 2px dashed var(--bs-border-color); border-radius: .5rem; padding: .6rem; background: var(--bs-body-bg); }
    .xp-drop.is-over, .xp-drop:focus-within { border-color: var(--bs-warning); }
    .xp-card { border: 1px solid var(--bs-border-color); border-radius: .6rem; padding: .75rem; margin-bottom: .75rem; background: var(--bs-body-bg); }
    .xp-card.is-locked { background: var(--bs-tertiary-bg); }
    .xp-line-row input[type=number] { max-width: 140px; }
    .xp-filtered { display: none !important; }
</style>
<script>
    window.EXPENSE_CFG = {!! json_encode([
        'csrf' => csrf_token(),
        'urls' => [
            'panel' => route('employee-expenses.panel'),
            'store' => route('employee-expenses.store'),
            'update' => url('employee-expenses') . '/:id',
            'bulkForm' => route('employee-expenses.bulk-form'),
            'bulk' => route('employee-expenses.bulk'),
            'counts' => route('employee-expenses.counts'),
            'prepare' => route('expense-claims.prepare'),
            'claimStore' => route('expense-claims.store'),
        ],
        'text' => [
            'title' => __('Work expenses'),
            'bulkTitle' => __('Record expenses — one shared payment channel'),
            'claimTitle' => __('Create expense claim'),
            'selectFirst' => __('Please select employees first.'),
            'saved' => __('Expense saved'),
            'deleteTitle' => __('Delete this expense?'),
            'deleteText' => __('Its lines and proof files are deleted too.'),
            'delete' => __('Delete'),
            'cancel' => __('Cancel'),
            'error' => __('Could not save. Please try again.'),
            'loadError' => __('Could not open. Please try again.'),
            'openClaim' => __('Open the expense claim'),
            'skipped' => __('Skipped (no open job card here):'),
            'needLine' => __('Add at least one item with an amount.'),
        ],
        'statusText' => [
            'title' => __('Work expenses'),
            'open' => __('Not claimed yet'),
            'wait' => __('On a claim, not paid yet'),
            'paid' => __('Paid'),
        ],
    ], JSON_UNESCAPED_UNICODE) !!};
</script>
<script src="{{ asset('js/employee-expenses.js') }}?v={{ @filemtime(public_path('js/employee-expenses.js')) }}" defer></script>
