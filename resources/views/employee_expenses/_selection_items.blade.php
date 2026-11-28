{{--
    Selection-bar items for work expenses (2026-11-27) — in the "Manage
    selected" dropdown of Pre-Production, Workflow, Registration and Renewal.
    @include('employee_expenses._selection_items', ['menu' => 'workflow', 'tab' => $slugOrTabId])
--}}
@php $u = auth()->user(); @endphp
@if($u && ($u->can('create-employee-expenses') || $u->can('manage-expense-claims')))
    <li><hr class="dropdown-divider"></li>
    @can('create-employee-expenses')
        <li><a class="dropdown-item js-expense-bulk" href="#" data-menu="{{ $menu }}" data-tab="{{ $tab }}"><i class="bi bi-qr-code me-2 text-warning"></i>{{ __('Record expenses (one shared payment channel)') }}</a></li>
    @endcan
    @can('manage-expense-claims')
        <li><a class="dropdown-item js-expense-claim" href="#"><i class="bi bi-file-earmark-plus me-2 text-primary"></i>{{ __('Create expense claim') }}</a></li>
    @endcan
@endif
