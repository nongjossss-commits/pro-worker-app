{{--
    Selection-bar items for work expenses (2026-11-27) — in the "Manage
    selected" dropdown of Pre-Production, Workflow, Registration and Renewal.
    @include('employee_expenses._selection_items', ['menu' => 'workflow', 'tab' => $slugOrTabId])
--}}
@php
    $u = auth()->user();
    // shortcut to the Expense Claims page with the ticked employees (2026-12-04)
    $canSeeClaims = $u && ($u->can('view-finance') || $u->can('manage-expense-claims') || $u->can('approve-expense-claims'));
@endphp
@if($u && ($u->can('create-employee-expenses') || $u->can('manage-expense-claims') || $canSeeClaims))
    <li><hr class="dropdown-divider"></li>
    @can('create-employee-expenses')
        <li><a class="dropdown-item js-expense-bulk" href="#" data-menu="{{ $menu }}" data-tab="{{ $tab }}"><i class="bi bi-qr-code me-2 text-warning"></i>{{ __('Record expenses (one shared payment channel)') }}</a></li>
    @endcan
    @can('manage-expense-claims')
        <li><a class="dropdown-item js-expense-claim" href="#"><i class="bi bi-file-earmark-plus me-2 text-primary"></i>{{ __('Create expense claim') }}</a></li>
    @endcan
    @if($canSeeClaims)
        <li><a class="dropdown-item js-expense-goto-claims" href="#" data-url="{{ route('expense-claims.index', ['view' => 'waiting']) }}"><i class="bi bi-receipt me-2 text-secondary"></i>{{ __('Open on the Expense Claims page') }}</a></li>
    @endif
@endif
