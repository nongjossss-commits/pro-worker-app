{{--
    Filter the employee cards by work expenses (2026-11-28): all / expenses
    recorded / none recorded yet. Works on the cards shown (open employer
    cards); public/js/employee-expenses.js applies it as the counts arrive.
    In Pre-Production, Workflow, Registration and Renewal.
--}}
@php $u = auth()->user(); @endphp
@if($u && ($u->can('create-employee-expenses') || $u->can('manage-expense-claims') || $u->can('approve-expense-claims') || $u->can('view-finance')))
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2 small xp-filter-bar">
        <span class="text-muted"><i class="bi bi-receipt-cutoff text-warning me-1"></i>{{ __('Work expenses') }}:</span>
        <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-secondary js-xp-filter" data-xp-filter="all">{{ __('All') }}</button>
            <button type="button" class="btn btn-outline-warning js-xp-filter" data-xp-filter="has">{{ __('Recorded') }} <span class="badge bg-warning text-dark js-xp-n-has">0</span></button>
            <button type="button" class="btn btn-outline-danger js-xp-filter" data-xp-filter="none">{{ __('Not recorded yet') }} <span class="badge bg-danger js-xp-n-none">0</span></button>
        </div>
        {{-- by where the money is (2026-11-28): a card counts in each that applies,
             e.g. one paid + one not claimed → "Not claimed yet" and "Partly paid" --}}
        <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-warning js-xp-filter" data-xp-filter="open" title="{{ __('Has an expense not on a claim yet') }}">{{ __('Not claimed yet') }} <span class="badge bg-warning text-dark js-xp-n-open">0</span></button>
            <button type="button" class="btn btn-outline-info js-xp-filter" data-xp-filter="wait" title="{{ __('Has an expense on a claim that is not paid yet') }}">{{ __('On a claim, not paid yet') }} <span class="badge bg-info text-dark js-xp-n-wait">0</span></button>
            <button type="button" class="btn btn-outline-secondary js-xp-filter" data-xp-filter="partly" title="{{ __('Some expenses paid, some not') }}">{{ __('Partly paid') }} <span class="badge bg-secondary js-xp-n-partly">0</span></button>
            <button type="button" class="btn btn-outline-success js-xp-filter" data-xp-filter="paid" title="{{ __('Every expense on the card is paid') }}">{{ __('All paid') }} <span class="badge bg-success js-xp-n-paid">0</span></button>
        </div>
        <span class="text-muted">{{ __('(employees on the employer cards that are open)') }}</span>
    </div>
@endif
