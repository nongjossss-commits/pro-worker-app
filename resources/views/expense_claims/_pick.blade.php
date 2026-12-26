{{-- Tick box of one person on the expense-claim pages (2026-12-26 owner): the claim page, and the
     approval / accounting / returned boxes. The program-wide employee selection (.employee-checkbox —
     layouts/_app_scripts, remembered across pages) → the usual toolbar: Download files, Advanced
     Export / Edit, Automated PDF, Save as card images (expense_claims/_people_bar).
     The job card goes along (item:{production item} / tab:{resolution tab}) so documents print that
     card's request number (App\Support\RequestNumberContext).
     @include('expense_claims._pick', ['e' => $expense]) --}}
@php
    $emp = $e->employee;
    $ctx = $e->context_type === 'production_item' ? 'item:'.$e->context_id
        : (in_array($e->context_type, ['registration', 'renewal'], true) ? 'tab:'.$e->context_id : '');
@endphp
@if($emp)
    <input class="form-check-input employee-checkbox flex-shrink-0 mt-2" type="checkbox" value="{{ $emp->id }}"
           title="{{ __('Select') }}" aria-label="{{ __('Select') }}"
           data-employee-id="{{ $emp->id }}" data-employer-id="{{ $emp->employer_id }}"
           data-name-th="{{ $emp->employeeNameTh }}" data-name-en="{{ $emp->getRawOriginal('employeeNameEn') }}"
           data-photo="{{ $emp->photo_url }}" data-employer-name="{{ $e->employer?->display_name ?? '' }}"
           data-passport="{{ $emp->employeePassport }}"
           @if($ctx) data-request-context="{{ $ctx }}" @endif
           @if($e->context_type === 'production_item') data-production-item-id="{{ $e->context_id }}" @endif>
@endif
