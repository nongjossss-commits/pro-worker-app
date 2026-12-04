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
            'destroyMany' => route('employee-expenses.destroy-many'),
            'destroyGroup' => url('employee-expenses/groups') . '/:id/delete',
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
            'deleteManyTitle' => __('Delete the selected expenses?'),
            'deleteManyText' => __('They are deleted with their proof files — nothing stays waiting to be claimed. Expenses already on a claim are not touched.'),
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
