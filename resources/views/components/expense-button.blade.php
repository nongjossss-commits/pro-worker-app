{{--
    "Expenses" button on an employee job card (2026-11-27) — opens the card's
    expense popup (public/js/employee-expenses.js); the number = expenses on
    this card (yellow while some are not on a claim yet).
    <x-expense-button :employee-id="$id" type="production_item|registration|renewal" :context-id="$itemOrTabId" />
--}}
@props(['employeeId', 'type', 'contextId'])
@php
    $u = auth()->user();
    $show = $employeeId && $contextId && $u && ($u->can('create-employee-expenses') || $u->can('manage-expense-claims') || $u->can('approve-expense-claims') || $u->can('view-finance'));
@endphp
@if($show)
    <button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-3 js-expense-btn xp-btn"
            data-employee-id="{{ $employeeId }}" data-context-type="{{ $type }}" data-context-id="{{ $contextId }}"
            title="{{ __('Work expenses') }}">
        <i class="bi bi-receipt-cutoff"></i> <span class="d-none d-lg-inline">{{ __('Expenses') }}</span>
        <span class="badge rounded-pill bg-danger xp-count d-none">0</span>
        {{-- per status: not claimed (yellow) · on a claim (blue) · paid (green ✓) — filled by employee-expenses.js (2026-11-28) --}}
        <span class="badge rounded-pill bg-warning text-dark xp-st xp-st-open d-none" title="{{ __('Not claimed yet') }}"></span>
        <span class="badge rounded-pill bg-info text-dark xp-st xp-st-wait d-none" title="{{ __('On a claim, not paid yet') }}"></span>
        <span class="badge rounded-pill bg-success xp-st xp-st-paid d-none" title="{{ __('Paid') }}"></span>
    </button>
@endif
