{{-- Who: small photo, name, passport / work permit no. (+ type), employer — expense claim lists (2026-11-28).
     🔍 after the employee name and the employer name = the usual preview (.btn-preview, app.js) (2026-12-26 owner).
     @include('expense_claims._person', ['emp' => $employee, 'fallbackId' => $id, 'employer' => $employerName, 'employerId' => $employerId]) --}}
@php
    $nm = $emp ? (trim(($emp->employeeTitleEn ?? '') . ' ' . ($emp->getRawOriginal('employeeNameEn') ?? '')) ?: trim(($emp->employeeTitleTh ?? '') . ' ' . ($emp->employeeNameTh ?? ''))) : '#' . ($fallbackId ?? '');
@endphp
<div class="d-flex gap-2 align-items-start" @if($emp) data-emp-person="{{ $emp->id }}" @endif>
    @if($emp)<img src="{{ $emp->photo_url }}" class="rounded-circle flex-shrink-0 border" style="width:36px;height:36px;object-fit:cover" alt="">@endif
    <div class="small" style="line-height:1.25">
        <div class="fw-bold">{{ $nm }}@if($emp && ! $emp->trashed())<button type="button" class="btn btn-sm btn-outline-info btn-preview p-0 border-0 bg-transparent ms-1 align-baseline" data-model-type="employee" data-model-id="{{ $emp->id }}" title="{{ __('Preview Data') }}" aria-label="{{ __('Preview Data') }}"><i class="bi bi-search"></i></button>@endif</div>
        @if($emp && ($emp->employeePassport || $emp->employeeWorkPermit))
            <div class="text-muted">
                @if($emp->employeePassport)<span class="me-2"><i class="bi bi-passport me-1"></i>{{ $emp->employeePassport }}</span>@endif
                @if($emp->employeeWorkPermit)<span><i class="bi bi-briefcase me-1"></i>{{ $emp->employeeWorkPermit }}</span>@endif
            </div>
        @endif
        {{-- ประเภทใบอนุญาตทำงาน (2026-11-30) --}}
        @if($emp && ($wpType = $emp->workPermitTypeLabel()))
            <div><span class="badge bg-body-secondary text-body-secondary border fw-normal" title="{{ __('Work Permit Type') }}"><i class="bi bi-card-list me-1"></i>{{ $wpType }}</span></div>
        @endif
        @if(!empty($employer))<div class="text-muted">{{ $employer }}@if(! empty($employerId))<button type="button" class="btn btn-sm btn-outline-info btn-preview p-0 border-0 bg-transparent ms-1 align-baseline" data-model-type="employer" data-model-id="{{ $employerId }}" title="{{ __('Preview Data') }}" aria-label="{{ __('Preview Data') }}"><i class="bi bi-search"></i></button>@endif</div>@endif
    </div>
</div>
