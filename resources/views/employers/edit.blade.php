{{-- DEFINITIVE MASTER FIX: This is the user's full original file with the final corrections. --}}
@extends('layouts.app')


@push('styles')
<style>
    .highlight {
        animation: highlight-fade 3s ease-out forwards;
        border: 2px solid #f97316 !important; /* An orange border */
        border-radius: 0.5rem; /* Match card/row radius */
        box-shadow: 0 0 15px rgba(249, 115, 22, 0.5);
    }
    @keyframes highlight-fade {
        from { background-color: #fef9c3; } /* A light yellow */
        to { background-color: transparent; }
    }
    canvas#signature-pad {
        touch-action: none; /* Prevent scrolling when drawing on touch devices */
        border: 1px solid #ced4da;
        border-radius: 0.25rem;
        cursor: crosshair;
    }
</style>
@endpush

@section('title', __('Edit Employer'))

@section('content')

{{-- Employer Info Form --}}
<div class="content-section">
    <h2 class="mb-4">{{ __('Edit Employer') }}</h2>
    @php
        // Filter / pagination / view links reload the page on the employee list.
        $empListParams = ['search', 'nationality', 'mou_group', 'insurance_type', 'pink_card', 'passport_status', 'visa_status',
            'passport_type_myanmar', 'passport_type_cambodia', 'work_permit_expiry_date', 'page', 'view', 'per_page'];
        $initialTab = request()->hasAny($empListParams) ? 'employees' : 'info';
        $activeEmployeeCount = $employer->employees()->whereNull('terminated_at')->count();
        $emprAttachedCount = collect(['employer_doc_company', 'employer_doc_lease', 'employer_doc_construction', 'employer_doc_other_1', 'employer_doc_other_2', 'employer_doc_other_3'])
            ->filter(fn ($f) => !empty($employer->{$f}))->count();
    @endphp
    @include('employers.partials._profile_header', ['employer' => $employer, 'stats' => (object) ['total' => $activeEmployeeCount]])

    {{-- Tabs (partials/_record_tabs): the form covers the first four; addresses,
         employees and history are separate lists with their own actions. --}}
    <div class="rec-tabs" data-rec-tabs data-rec-initial="{{ $initialTab }}" data-error-fields="{{ json_encode($errors->keys()) }}">
    <div class="rec-tabs-nav" role="tablist">
        <button type="button" class="rec-tab active" data-rec-tab="info" role="tab"><i class="bi bi-building"></i><span>{{ __('Employer Info') }}</span><span class="rec-tab-alert"></span></button>
        <button type="button" class="rec-tab" data-rec-tab="access" role="tab"><i class="bi bi-key"></i><span>{{ __('System Access & Outsource') }}</span><span class="rec-tab-alert"></span></button>
        <button type="button" class="rec-tab" data-rec-tab="signers" role="tab"><i class="bi bi-pen"></i><span>{{ __('Authorized Signatories & Stamp') }}</span><span class="rec-tab-alert"></span></button>
        <button type="button" class="rec-tab" data-rec-tab="docs" role="tab"><i class="bi bi-paperclip"></i><span>{{ __('Employer Attachments') }}</span>@if($emprAttachedCount)<span class="rec-tab-count">{{ $emprAttachedCount }}</span>@endif<span class="rec-tab-alert"></span></button>
        <button type="button" class="rec-tab" data-rec-tab="addresses" role="tab"><i class="bi bi-geo-alt"></i><span>{{ __('Addresses') }}</span></button>
        <button type="button" class="rec-tab" data-rec-tab="employees" role="tab"><i class="bi bi-people"></i><span>{{ __('Employees') }}</span><span class="rec-tab-count">{{ $activeEmployeeCount }}</span></button>
        <button type="button" class="rec-tab" data-rec-tab="history" role="tab"><i class="bi bi-clock-history"></i><span>{{ __('Employment History') }}</span></button>
    </div>

    <form id="employerForm" action="{{ route('employers.update', $employer->id) }}" method="POST" enctype="multipart/form-data"
        data-duplicate-check-url="{{ route('employers.check_duplicate') }}"
        data-duplicate-model-type="employer"
        data-duplicate-fields='["employerTaxId"]'
        data-duplicate-exclude-id="{{ $employer->id }}"
        data-duplicate-label-title="{{ __('Duplicate data found') }}"
        data-duplicate-label-proceed="{{ __('Save anyway') }}"
        data-duplicate-label-fix="{{ __('Cancel, fix data first') }}"
        data-duplicate-label-ok="{{ __('OK') }}"
        data-duplicate-label-suffix-hint="{{ __('If this is intentional (e.g. a branch), add a Name Suffix above to tell the two records apart.') }}">
        @csrf
        {{-- When the form was opened — someone else's later changes are not overwritten (App\Support\StaleFormGuard) --}}
        <input type="hidden" name="_form_loaded_at" value="{{ now()->timestamp }}">
        @method('PUT')
        <input type="hidden" id="return_url" name="return_url" value="{{ request('return_url', route('employers.index')) }}">

        @if ($errors->any())
            <div class="alert alert-danger">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="rec-tab-pane active" data-rec-pane="info">
        <h5>{{ __('Employer Info') }}</h5>
        <hr>
        <div class="row mb-3">
            <div class="col-md-6">
                <label for="employerNameTh" class="form-label">{{ __('Employer Name (Thai)') }}</label>
                <input type="text" class="form-control" id="employerNameTh" name="employerNameTh" value="{{ old('employerNameTh', $employer->getRawOriginal('employerNameTh')) }}">
            </div>
            <div class="col-md-6">
                <label for="name_suffix" class="form-label">{{ __('Name Suffix') }}</label>
                <input type="text" class="form-control" id="name_suffix" name="name_suffix" value="{{ old('name_suffix', $employer->name_suffix) }}" placeholder="{{ __('Suffix appended to employer name') }}">
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-md-6">
                <label class="form-label text-muted">{{ __('Display Preview') }}</label>
                <p class="form-control-plaintext text-muted mb-0">{{ $employer->getRawOriginal('employerNameTh') ?? '' }} {{ $employer->name_suffix ? '(' . $employer->name_suffix . ')' : '' }}</p>
            </div>
            <div class="col-md-6">
                <label for="employerNameEn" class="form-label">{{ __('Employer Name (English)') }}</label>
                <input type="text" class="form-control" id="employerNameEn" name="employerNameEn" value="{{ old('employerNameEn', $employer->employerNameEn) }}">
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-md-6">
                <label for="employerId" class="form-label">{{ __('Employer ID') }}</label>
                <input type="text" class="form-control" id="employerId" name="employerId" value="{{ old('employerId', $employer->employerId) }}" readonly required>
            </div>
            <div class="col-md-6">
                <label for="job_owner_id" class="form-label">{{ __('Job Owner') }}</label>
                <div class="input-group">
                    <select class="form-select" id="job_owner_id" name="job_owner_id">
                        <option selected disabled>{{ __('Select Job Owner') }}</option>
                        @foreach($jobOwners as $owner)
                            <option value="{{ $owner->id }}" {{ $employer->job_owner_id == $owner->id ? 'selected' : '' }}>{{ $owner->name }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-outline-success" type="button" data-bs-toggle="modal" data-bs-target="#jobOwnerModal">+</button>
                    <button class="btn btn-outline-danger" type="button" id="deleteJobOwnerBtn">-</button>
                </div>
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-md-6">
                <label class="form-label">{{ __('Responsible Person') }}</label>
                <div class="position-relative" x-data="{
                    open: false,
                    selected: {{ json_encode(old('assigned_staff_ids', $employer->caretakers->pluck('id')->toArray())) }},
                    options: {{ $staffUsers->map(fn($u) => ['id' => $u->id, 'name' => $u->name])->toJson() }},
                    search: '',
                    get filteredOptions() {
                        if (this.search === '') return this.options;
                        return this.options.filter(option => option.name.toLowerCase().includes(this.search.toLowerCase()));
                    },
                    get buttonText() {
                        if (this.selected.length === 0) return '{{ __('Select Responsible Person') }}';
                        if (this.selected.length <= 2) {
                            return this.selected.map(id => this.options.find(o => o.id == id)?.name).filter(Boolean).join(', ');
                        }
                        return this.selected.length + ' {{ __('Selected') }}';
                    }
                }">
                    <button type="button" class="form-select text-start" @click="open = !open" x-text="buttonText"></button>

                    <div x-show="open" @click.outside="open = false" style="display: none; z-index: 1050; max-height: 300px; overflow-y: auto;" class="position-absolute w-100 bg-white border rounded shadow mt-1 p-2">
                        <input type="text" class="form-control form-control-sm mb-2" placeholder="{{ __('Search...') }}" x-model="search">
                        <template x-for="option in filteredOptions" :key="option.id">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" :id="'staff_' + option.id" :value="option.id" x-model="selected" name="assigned_staff_ids[]">
                                <label class="form-check-label w-100" :for="'staff_' + option.id" x-text="option.name" style="cursor: pointer;"></label>
                            </div>
                        </template>
                        <div x-show="filteredOptions.length === 0" class="text-muted small text-center">{{ __('No results found') }}</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-md-6">
                <label for="employerTaxId" class="form-label">{{ __('Employer Tax ID') }}</label>
                <input type="text" class="form-control" id="employerTaxId" name="employerTaxId" value="{{ old('employerTaxId', $employer->employerTaxId) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">{{ __('Select Business Type') }}</label>
                <div class="input-group">
                    <select class="form-select" id="business_type_select">
                        <option value="">{{ __('Select...') }}</option>
                    </select>
                    @if(auth()->user()->hasAnyRole(['admin', 'super-admin']))
                    <button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#manageBusinessTypeModal">
                        <i class="bi bi-gear"></i> {{ __('Manage') }}
                    </button>
                    @endif
                </div>
            </div>
        </div>

        <div class="row mb-3">
            <div class="col-md-6">
                <label for="businessType" class="form-label">{{ __('Business Type (Thai)') }}</label>
                <input type="text" class="form-control" id="businessType" name="businessType" value="{{ old('businessType', $employer->businessType) }}">
            </div>
            <div class="col-md-6">
                <label for="businessTypeEn" class="form-label">{{ __('Business Type (English)') }}</label>
                <input type="text" class="form-control" id="businessTypeEn" name="businessTypeEn" value="{{ old('businessTypeEn', $employer->businessTypeEn) }}">
            </div>
        </div>

 <div class="row mb-3">
 <div class="col-md-6">
 <label for="employerPhone" class="form-label">{{ __('Phone Number') }}</label>
 <input type="text" class="form-control @error('employerPhone') is-invalid @enderror" id="employerPhone" name="employerPhone" value="{{ old('employerPhone', $employer->employerPhone ?? '') }}">
 @error('employerPhone')
 <div class="invalid-feedback">{{ $message }}</div>
 @enderror
 </div>
 <div class="col-md-6">
 <label for="socialSecurityHospital" class="form-label">{{ __('Social Security Hospital') }}</label>
 <input type="text" class="form-control @error('socialSecurityHospital') is-invalid @enderror" id="socialSecurityHospital" name="socialSecurityHospital" value="{{ old('socialSecurityHospital', $employer->socialSecurityHospital ?? '') }}">
 @error('socialSecurityHospital')
 <div class="invalid-feedback">{{ $message }}</div>
 @enderror
 </div>
 </div>


        <div class="row mb-3">
            <div class="col-md-6">
                <label for="regCapital" class="form-label">{{ __('Registered Capital') }}</label>
                <input type="text" class="form-control" id="regCapital" name="regCapital" value="{{ old('regCapital', $employer->regCapital) }}">
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-md-6">
                <label for="regDate" class="form-label">{{ __('Registration Date') }}</label>
                <input type="date" class="form-control" id="regDate" name="regDate" value="{{ old('regDate', $employer->regDate) }}">
            </div>
            <div class="col-md-6">
                <label for="minimum_wage" class="form-label">{{ __('Minimum Wage') }}</label>
                <input type="text" class="form-control" id="minimum_wage" name="minimum_wage" value="{{ old('minimum_wage', $employer->minimum_wage) }}">
            </div>
        </div>

        </div>{{-- /pane info --}}

        <div class="rec-tab-pane" data-rec-pane="access">
 <!-- System Access Group -->
 <h5 class="mb-3 text-primary mt-4">System Access & Outsource</h5>
        <div class="row mb-3">
 <div class="col-md-6">
 <label for="employerEmail" class="form-label">{{ __('Employer Email') }}</label>
 <input type="text" class="form-control @error('employerEmail') is-invalid @enderror" id="employerEmail" name="employerEmail" value="{{ old('employerEmail', $employer->employerEmail ?? '') }}">
 @error('employerEmail')
 <div class="invalid-feedback">{{ $message }}</div>
 @enderror
 </div>
 <div class="col-md-6">
 <label for="employerPassword" class="form-label">{{ __('Email Password (รหัสสำหรับอีเมล)') }}</label>
 <input type="text" class="form-control @error('employerPassword') is-invalid @enderror" id="employerPassword" name="employerPassword" value="{{ old('employerPassword', $employer->employerPassword) }}">
 @error('employerPassword')
 <div class="invalid-feedback">{{ $message }}</div>
 @enderror
 </div>
 </div>
 <div class="row mb-3">
 <div class="col-md-6">
 <label for="outsource_re_code" class="form-label">{{ __('RE Code') }}</label>
 <input type="text" class="form-control @error('outsource_re_code') is-invalid @enderror" id="outsource_re_code" name="outsource_re_code" value="{{ old('outsource_re_code', $employer->outsource_re_code) }}">
 @error('outsource_re_code')
 <div class="invalid-feedback">{{ $message }}</div>
 @enderror
 </div>
 <div class="col-md-6">
 <label for="outsource_password" class="form-label">{{ __('Outsource Password (รหัสสำหรับเข้าระบบ Outsource)') }}</label>
 <input type="text" class="form-control @error('outsource_password') is-invalid @enderror" id="outsource_password" name="outsource_password" value="{{ old('outsource_password', $employer->outsource_password) }}">
 @error('outsource_password')
 <div class="invalid-feedback">{{ $message }}</div>
 @enderror
 </div>
 </div>

        </div>{{-- /pane access --}}

        <div class="rec-tab-pane" data-rec-pane="signers">
        <h5 class="mb-3 text-primary mt-4">{{ __('Authorized Signatories & Stamp') }}</h5>
        <!-- Signer 1 -->
        <div class="card bg-light mb-3" x-data="signatureField('signature_1', '{{ $employer->signature_1_path ? Storage::disk('public')->url($employer->signature_1_path) : '' }}')">
            <div class="card-body">
                <h6 class="card-title text-muted fw-bold">Signer 1</h6>
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label for="signerNameTh" class="form-label">{{ __('Name (Thai)') }}</label>
                        <input type="text" class="form-control" id="signerNameTh" name="signerNameTh" value="{{ old('signerNameTh', $employer->signerNameTh) }}">
                    </div>
                    <div class="col-md-6">
                        <label for="signerNameEn" class="form-label">{{ __('Name (English)') }}</label>
                        <input type="text" class="form-control" id="signerNameEn" name="signerNameEn" value="{{ old('signerNameEn', $employer->signerNameEn) }}">
                    </div>
                </div>

                <!-- Hidden Inputs for State Persistence -->
                @unless(auth()->user()->hasRole('employer'))
                <input type="hidden" name="signature_1_action" x-model="action">
                <input type="hidden" name="signature_1_base64" x-model="base64">
                <div x-ref="fileInputContainer" class="d-none"></div>

                <!-- Preview and Trigger -->
                <div class="d-flex flex-column flex-md-row align-items-start gap-3 mt-2">
                     <div class="d-flex flex-column">
                        <label class="form-label small text-muted mb-1">{{ __('Signature Preview') }}</label>
                        <div class="border rounded bg-white d-flex justify-content-center align-items-center overflow-hidden position-relative" style="width: 180px; height: 100px;">
                             <template x-if="previewUrl">
                                 <img :src="previewUrl" class="img-fluid" style="max-height: 100%;">
                             </template>
                             <template x-if="!previewUrl">
                                 <span class="text-muted small italic">{{ __('No Signature') }}</span>
                             </template>
                             <template x-if="action !== 'keep' && action !== ''">
                                 <span class="position-absolute top-0 end-0 badge bg-warning text-dark m-1" style="font-size: 0.6rem;">{{ __('Pending Save') }}</span>
                             </template>
                        </div>
                     </div>
                     <div class="mt-md-4">
                        <button type="button" class="btn btn-outline-primary" @click="$dispatch('open-signature-modal', { field: 'signature_1', currentAction: action, currentUrl: previewUrl, currentBase64: base64 })">
                            <i class="bi bi-pen me-2"></i> {{ __('Signature Settings') }}
                        </button>
                        <div class="form-text mt-1">{{ __('Click to edit, upload, or draw signature.') }}</div>
                     </div>
                </div>
                @endunless
            </div>
        </div>

        <!-- Signer 2 -->
        <div class="card bg-light mb-3" x-data="signatureField('signature_2', '{{ $employer->signature_2_path ? Storage::disk('public')->url($employer->signature_2_path) : '' }}')">
            <div class="card-body">
                <h6 class="card-title text-muted fw-bold">Signer 2 (Optional)</h6>
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label for="signer_2_name_th" class="form-label">{{ __('Name (Thai)') }}</label>
                        <input type="text" class="form-control" id="signer_2_name_th" name="signer_2_name_th" value="{{ old('signer_2_name_th', $employer->signer_2_name_th) }}">
                    </div>
                    <div class="col-md-6">
                        <label for="signer_2_name_en" class="form-label">{{ __('Name (English)') }}</label>
                        <input type="text" class="form-control" id="signer_2_name_en" name="signer_2_name_en" value="{{ old('signer_2_name_en', $employer->signer_2_name_en) }}">
                    </div>
                </div>

                 <!-- Hidden Inputs for State Persistence -->
                 @unless(auth()->user()->hasRole('employer'))
                 <input type="hidden" name="signature_2_action" x-model="action">
                 <input type="hidden" name="signature_2_base64" x-model="base64">
                 <div x-ref="fileInputContainer" class="d-none"></div>

                 <!-- Preview and Trigger -->
                 <div class="d-flex flex-column flex-md-row align-items-start gap-3 mt-2">
                      <div class="d-flex flex-column">
                         <label class="form-label small text-muted mb-1">{{ __('Signature Preview') }}</label>
                         <div class="border rounded bg-white d-flex justify-content-center align-items-center overflow-hidden position-relative" style="width: 180px; height: 100px;">
                              <template x-if="previewUrl">
                                  <img :src="previewUrl" class="img-fluid" style="max-height: 100%;">
                              </template>
                              <template x-if="!previewUrl">
                                  <span class="text-muted small italic">{{ __('No Signature') }}</span>
                              </template>
                              <template x-if="action !== 'keep' && action !== ''">
                                <span class="position-absolute top-0 end-0 badge bg-warning text-dark m-1" style="font-size: 0.6rem;">{{ __('Pending Save') }}</span>
                            </template>
                         </div>
                      </div>
                      <div class="mt-md-4">
                         <button type="button" class="btn btn-outline-primary" @click="$dispatch('open-signature-modal', { field: 'signature_2', currentAction: action, currentUrl: previewUrl, currentBase64: base64 })">
                             <i class="bi bi-pen me-2"></i> {{ __('Signature Settings') }}
                         </button>
                         <div class="form-text mt-1">{{ __('Click to edit, upload, or draw signature.') }}</div>
                      </div>
                 </div>
                 @endunless
            </div>
        </div>

        <!-- Employer Stamp -->
        @unless(auth()->user()->hasRole('employer'))
        <div class="card bg-light mb-3" x-data="signatureField('employer_stamp', '{{ $employer->employer_stamp_path ? Storage::disk('public')->url($employer->employer_stamp_path) : '' }}')">
            <div class="card-body">
                <h6 class="card-title text-muted fw-bold">{{ __('Employer Stamp') }} (Optional)</h6>

                 <!-- Hidden Inputs for State Persistence -->
                 <input type="hidden" name="employer_stamp_action" x-model="action">
                 <input type="hidden" name="employer_stamp_base64" x-model="base64">
                 <div x-ref="fileInputContainer" class="d-none"></div>

                 <!-- Preview and Trigger -->
                 <div class="d-flex flex-column flex-md-row align-items-start gap-3 mt-2">
                      <div class="d-flex flex-column">
                         <label class="form-label small text-muted mb-1">{{ __('Stamp Preview') }}</label>
                         <div class="border rounded bg-white d-flex justify-content-center align-items-center overflow-hidden position-relative" style="width: 180px; height: 100px;">
                              <template x-if="previewUrl">
                                  <img :src="previewUrl" class="img-fluid" style="max-height: 100%;">
                              </template>
                              <template x-if="!previewUrl">
                                  <span class="text-muted small italic">{{ __('No Stamp') }}</span>
                              </template>
                              <template x-if="action !== 'keep' && action !== ''">
                                <span class="position-absolute top-0 end-0 badge bg-warning text-dark m-1" style="font-size: 0.6rem;">{{ __('Pending Save') }}</span>
                            </template>
                         </div>
                      </div>
                      <div class="mt-md-4">
                         <button type="button" class="btn btn-outline-primary" @click="$dispatch('open-signature-modal', { field: 'employer_stamp', currentAction: action, currentUrl: previewUrl, currentBase64: base64 })">
                             <i class="bi bi-pen me-2"></i> {{ __('Stamp Settings') }}
                         </button>
                         <div class="form-text mt-1">{{ __('Click to upload or draw stamp.') }}</div>
                      </div>
                 </div>

                 {{-- Real stamp dimensions — used by the PDF renderer to place
                      the stamp at its true physical size instead of stretching
                      it to fill the template's stamp area. Blank on both fields
                      means "auto-detect from image aspect ratio". --}}
                 <div class="mt-3 border-top pt-3"
                      x-data="{
                          w: '{{ old('employer_stamp_width_mm', $employer->employer_stamp_width_mm ?? '') }}',
                          h: '{{ old('employer_stamp_height_mm', $employer->employer_stamp_height_mm ?? '') }}',
                          isSquare: false,
                          syncHeight() { if (this.isSquare) this.h = this.w; }
                      }">
                     <div class="fw-bold small text-primary mb-2">
                         <i class="bi bi-rulers me-1"></i> {{ __('Real Stamp Dimensions (Optional)') }}
                     </div>
                     <div class="small text-muted mb-2">
                         {{ __('Enter the real physical size of the stamp in millimetres. This prevents the PDF from stretching the stamp to fill the template area.') }}
                         <br>
                         <span class="text-muted">{{ __('Leave blank to auto-detect from image aspect ratio.') }}</span>
                     </div>

                     <div class="row g-2 align-items-end">
                         <div class="col-md-3">
                             <label class="form-label small mb-1">{{ __('Width') }} (mm)</label>
                             <input type="number" name="employer_stamp_width_mm" class="form-control form-control-sm"
                                    min="1" max="200" step="0.1"
                                    x-model="w" @input="syncHeight()"
                                    placeholder="{{ __('e.g., 30 for a 3cm stamp') }}">
                         </div>
                         <div class="col-md-3">
                             <label class="form-label small mb-1">{{ __('Height') }} (mm)</label>
                             <input type="number" name="employer_stamp_height_mm" class="form-control form-control-sm"
                                    min="1" max="200" step="0.1"
                                    x-model="h"
                                    :readonly="isSquare"
                                    placeholder="{{ __('e.g., 30 for a 3cm stamp') }}">
                         </div>
                         <div class="col-md-6">
                             <div class="form-check form-check-inline mt-md-3">
                                 <input class="form-check-input" type="checkbox" id="stampSquareCheckbox"
                                        x-model="isSquare" @change="syncHeight()">
                                 <label class="form-check-label small" for="stampSquareCheckbox">
                                     {{ __('Square/Round stamp (auto-sync height to width)') }}
                                 </label>
                             </div>
                         </div>
                     </div>
                 </div>
            </div>
        </div>
        @endunless
        </div>{{-- /pane signers --}}

        <div class="rec-tab-pane" data-rec-pane="docs">
        <h5>{{ __('Employer Attachments') }}</h5>
        @php
            $emprDocs = [
                ['employer_doc_company', __('Company Certificate / ID Card'), null],
                ['employer_doc_lease', __('Lease Agreement / House Registration'), null],
                ['employer_doc_construction', __('Construction Contract / Map'), null],
                ['employer_doc_other_1', __('Other Document') . ' 1', 'employer_doc_other_1_desc'],
                ['employer_doc_other_2', __('Other Document') . ' 2', 'employer_doc_other_2_desc'],
                ['employer_doc_other_3', __('Other Document') . ' 3', 'employer_doc_other_3_desc'],
            ];
            $emprAttached = collect($emprDocs)->filter(fn ($d) => !empty($employer->{$d[0]}))->count();
        @endphp
        <div class="att-section-title">
            <i class="bi bi-paperclip"></i>{{ __('Employer Attachments') }}
            <span class="att-section-count">{{ __('Attached :done/:total', ['done' => $emprAttached, 'total' => count($emprDocs)]) }}</span>
        </div>
        <div class="att-grid att-grid-wide">
            @foreach($emprDocs as $n => [$field, $docLabel, $descField])
                <x-file-input-group
                    variant="card"
                    :number="$n + 1"
                    :id="$field"
                    :name="$field"
                    :label="$docLabel"
                    :value="$employer->{$field}"
                    :pdfRoute="route('employers.documents.pdf', ['employer' => $employer->id, 'field' => $field])"
                    :description="$descField"
                    :descriptionValue="$descField ? $employer->{$descField} : null"
                >
                    @if($field === 'employer_doc_company')
                        <div class="att-extra">
                            <label for="employer_doc_company_expiry" class="text-nowrap mb-0">{{ __('Expiry Date') }}</label>
                            <input type="date" class="form-control form-control-sm @error('employer_doc_company_expiry') is-invalid @enderror" id="employer_doc_company_expiry" name="employer_doc_company_expiry" value="{{ old('employer_doc_company_expiry', $employer->employer_doc_company_expiry) }}">
                        </div>
                        @error('employer_doc_company_expiry')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    @endif
                </x-file-input-group>
            @endforeach
        </div>
        </div>{{-- /pane docs --}}

        <div class="d-flex justify-content-end gap-2 rec-savebar" data-rec-only="info access signers docs">
            {{-- Back to where the edit was opened from (e.g. a preview, which then reopens) — this site's URLs only. --}}
            @php
                $cancelUrl = (string) request('return_url');
                if (!(str_starts_with($cancelUrl, url('/') . '/') || (str_starts_with($cancelUrl, '/') && !str_starts_with($cancelUrl, '//')))) {
                    $cancelUrl = route('employers.index');
                }
            @endphp
            <a href="{{ $cancelUrl }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
            @can('edit-employers')
            <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> {{ __('Save Employer Info') }}</button>
            @endcan
        </div>
    </form>

<div class="rec-tab-pane" data-rec-pane="addresses">
<div id="addressListsContainer" data-url="{{ route('addresses.thai_data') }}">
    {{-- Registered Address Section --}}
    <div class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">{{ __('Registered Address') }}</h5>
            <button type="button" class="btn btn-sm btn-primary add-address-btn"
                    data-bs-toggle="modal"
                    data-bs-target="#addressModal"
                    data-type="registered"
                    data-addressable-id="{{ $employer->id }}">
                {{ __('Add Address') }}
            </button>
        </div>
        <div id="registeredAddressList" class="vstack gap-3">
            @forelse ($employer->addresses->where('type', 'registered') as $address)
                <div class="address-card d-flex gap-3 align-items-start" id="address-card-{{$address->id}}">
                    <div class="pt-1">
                        <input type="radio"
                               class="form-check-input"
                               name="document_address_radio"
                               value="{{ $address->id }}"
                               {{ $address->is_document_address ? 'checked' : '' }}
                               onchange="setDocumentAddress({{ $address->id }})"
                               title="{{ __('Use this address for documents') }}"
                               style="cursor: pointer;">
                    </div>
                    <div class="flex-grow-1">
                        <p class="mb-0"><strong>TH:</strong> {{ $address->full_address_th }}</p>
                        <p class="mb-0"><strong>EN:</strong> {{ $address->full_address_en }}</p>
                        @if($address->is_document_address)
                            <span class="badge bg-success text-white" style="font-size: 0.7rem;">{{ __('Default for Documents') }}</span>
                        @endif
                    </div>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-sm btn-outline-secondary edit-address-btn"
                                data-address-id="{{ $address->id }}"
                                data-bs-toggle="modal"
                                data-bs-target="#addressModal"
                                title="{{ __('Edit') }}">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-delete-address" data-address-id="{{ $address->id }}" title="{{ __('Delete') }}">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            @empty
                <p class="text-muted">{{ __('No address yet') }}</p>
            @endforelse
        </div>
    </div>

    {{-- Workplace Address Section --}}
    <div class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">{{ __('Workplace Address') }}</h5>
            <button type="button" class="btn btn-sm btn-primary add-address-btn"
                    data-bs-toggle="modal"
                    data-bs-target="#addressModal"
                    data-type="workplace"
                    data-addressable-id="{{ $employer->id }}">
                {{ __('Add Address') }}
            </button>
        </div>
        <div id="workplaceAddressList" class="vstack gap-3">
            @forelse ($employer->addresses->where('type', 'workplace') as $address)
                <div class="address-card d-flex gap-3 align-items-start" id="address-card-{{$address->id}}">
                    <div class="pt-1">
                        <input type="radio"
                               class="form-check-input"
                               name="document_address_radio"
                               value="{{ $address->id }}"
                               {{ $address->is_document_address ? 'checked' : '' }}
                               onchange="setDocumentAddress({{ $address->id }})"
                               title="{{ __('Use this address for documents') }}"
                               style="cursor: pointer;">
                    </div>
                    <div class="flex-grow-1">
                        <p class="mb-0"><strong>TH:</strong> {{ $address->full_address_th }}</p>
                        <p class="mb-0"><strong>EN:</strong> {{ $address->full_address_en }}</p>
                        @if($address->is_document_address)
                            <span class="badge bg-success text-white" style="font-size: 0.7rem;">{{ __('Default for Documents') }}</span>
                        @endif
                    </div>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-sm btn-outline-secondary edit-address-btn"
                                data-address-id="{{ $address->id }}"
                                data-bs-toggle="modal"
                                data-bs-target="#addressModal"
                                title="{{ __('Edit') }}">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-delete-address" data-address-id="{{ $address->id }}" title="{{ __('Delete') }}">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            @empty
                <p class="text-muted">{{ __('No address yet') }}</p>
            @endforelse
        </div>
    </div>
</div>


</div>{{-- /pane addresses --}}

<div class="rec-tab-pane" data-rec-pane="employees">
<div id="employee-list-container">
    @php
        $totalEmployees = $employees->total();
        // CORRECTED FATAL ERROR: Use 'employeeTitleTh' for both counts.
        $maleCount = $employer->employees()->whereIn('employeeTitleTh', ['นาย'])->count();
        $femaleCount = $employer->employees()->whereIn('employeeTitleTh', ['นางสาว', 'นาง'])->count();
    @endphp

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">
            {{ __('Employee Info (Total: :total | Male: :male | Female: :female)', ['total' => $totalEmployees, 'male' => $maleCount, 'female' => $femaleCount]) }}
        </h5>
        @can('create-employees')
        <a href="{{ route('employees.create', ['employer_id' => $employer->id]) }}" class="btn btn-primary">
            <i class="bi bi-plus-circle me-1"></i> {{ __('Add Employee') }}
        </a>
        @endcan
    </div>

    <div class="card p-3 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <form method="GET" action="{{ route('employers.edit', $employer->id) }}" class="d-flex flex-wrap align-items-center gap-2">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="{{ __('Search') }}..." value="{{ request('search') }}" style="width: 200px;">
                <x-nationality-select name="nationality" class="form-select form-select-sm" style="width: auto;" :selected="request('nationality')" :empty="'-- ' . __('All Nationalities') . ' --'" />
                <select name="mou_group" class="form-select form-select-sm" style="width: auto;">
                    <option value="">-- {{ __('All MOU Types') }} --</option>
                    @foreach(\App\Models\WorkPermitType::ordered()->get() as $wpType)
                        <option value="{{ $wpType->name }}" @if(request('mou_group') == $wpType->name) selected @endif>{{ $wpType->name }}</option>
                    @endforeach
                    <option value="อื่นๆ" @if(request('mou_group') == 'อื่นๆ') selected @endif>อื่นๆ</option>
                </select>
                <select name="insurance_type" class="form-select form-select-sm" style="width: auto;">
                    <option value="">-- {{ __('Insurance Type') }} --</option>
                    <option value="none" {{ request('insurance_type') == 'none' ? 'selected' : '' }}>{{ __('No Insurance') }}</option>
                    <option value="ประกันสังคม" {{ request('insurance_type') == 'ประกันสังคม' ? 'selected' : '' }}>{{ __('Social Security') }}</option>
                    <option value="ประกันโรงพยาบาล" {{ request('insurance_type') == 'ประกันโรงพยาบาล' ? 'selected' : '' }}>{{ __('Hospital Insurance') }}</option>
                    <option value="ประกันเอกชน" {{ request('insurance_type') == 'ประกันเอกชน' ? 'selected' : '' }}>{{ __('Private Insurance') }}</option>
                </select>
                <select name="pink_card" class="form-select form-select-sm" style="width: auto;">
                    <option value="">-- {{ __('Pink Card') }} --</option>
                    <option value="yes" @if(request('pink_card') == 'yes') selected @endif>{{ __('Has Pink Card') }}</option>
                    <option value="no" @if(request('pink_card') == 'no') selected @endif>{{ __('No Pink Card') }}</option>
                </select>
                <select name="passport_status" class="form-select form-select-sm" style="width: auto;">
                    <option value="">-- {{ __('Passport Status') }} --</option>
                    <option value="has_passport" {{ request('passport_status') == 'has_passport' ? 'selected' : '' }}>{{ __('Has Passport') }}</option>
                    <option value="no_passport" {{ request('passport_status') == 'no_passport' ? 'selected' : '' }}>{{ __('No Passport') }}</option>
                </select>
                <select name="visa_status" class="form-select form-select-sm" style="width: auto;">
                    <option value="">-- {{ __('Visa Status') }} --</option>
                    <option value="has_visa" {{ request('visa_status') == 'has_visa' ? 'selected' : '' }}>{{ __('มีวีซ่า') }}</option>
                    <option value="no_visa" {{ request('visa_status') == 'no_visa' ? 'selected' : '' }}>{{ __('ไม่มีวีซ่า') }}</option>
                </select>
                <select name="passport_type_myanmar" class="form-select form-select-sm" style="width: auto;">
                    <option value="">-- {{ __('Passport Type (Myanmar)') }} --</option>
                    <option value="CI" {{ request('passport_type_myanmar') == 'CI' ? 'selected' : '' }}>เล่ม CI</option>
                    <option value="PJ" {{ request('passport_type_myanmar') == 'PJ' ? 'selected' : '' }}>เล่ม PJ</option>
                </select>
                <select name="passport_type_cambodia" class="form-select form-select-sm" style="width: auto;">
                    <option value="">-- {{ __('Passport Type (Cambodia)') }} --</option>
                    <option value="เล่ม TD" {{ request('passport_type_cambodia') == 'เล่ม TD' ? 'selected' : '' }}>เล่ม TD</option>
                    <option value="เล่มอินเตอร์" {{ request('passport_type_cambodia') == 'เล่มอินเตอร์' ? 'selected' : '' }}>เล่มอินเตอร์</option>
                </select>
                <div class="flex-shrink-0" style="width: 23.5rem; max-width: 100%;">
                    {{-- Matches employees whose work permit OR visa expires on this date. --}}
                    <input type="date" name="work_permit_expiry_date" class="form-control form-control-sm" value="{{ request('work_permit_expiry_date') }}" placeholder="{{ __('Filter by work permit and visa expiry date') }}" title="{{ __('Filter by work permit and visa expiry date') }}">
                </div>
                <button type="submit" class="btn btn-sm btn-primary">{{ __('Filter') }}</button>
                <a href="{{ route('employers.edit', $employer->id) }}" class="btn btn-sm btn-secondary">{{ __('Clear') }}</a>
            </form>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('employers.exportEmployees', ['employer' => $employer->id] + request()->query()) }}" class="btn btn-sm btn-outline-success">
                     <i class="bi bi-file-earmark-excel me-1"></i> Export
                </a>
                <div class="btn-group btn-group-sm">
                    <a href="{{ route('employers.edit', ['employer' => $employer->id] + array_merge(request()->query(), ['view' => 'card'])) }}" class="btn {{ $currentView == 'card' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ __('Card') }}</a>
                    <a href="{{ route('employers.edit', ['employer' => $employer->id] + array_merge(request()->query(), ['view' => 'table'])) }}" class="btn {{ $currentView == 'table' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ __('Table') }}</a>
                </div>
                {{-- Items per page — the last pick is remembered for this browser (RemembersPerPage). --}}
                <div class="btn-group btn-group-sm" title="{{ __('Items per page:') }}">
                    @foreach($perPageOptions as $option)
                        <a href="{{ route('employers.edit', ['employer' => $employer->id] + array_merge(request()->query(), ['per_page' => $option, 'page' => null])) }}" class="btn {{ $currentPerPage == $option ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $option }}</a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <x-bulk-action-bar id="employer-edit-bulk-bar">
        <li><a class="dropdown-item" href="#" id="employer-bulk-advanced-edit-btn"><i class="bi bi-pencil-square me-2"></i>{{ __('Advanced Edit') }}</a></li>
        <li><a class="dropdown-item" href="#" id="employer-bulk-advanced-export-btn"><i class="bi bi-file-earmark-spreadsheet me-2"></i>{{ __('Advanced Export') }}</a></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="#" id="employer-bulk-download-btn"><i class="bi bi-download me-2"></i>{{ __('Download Files') }}</a></li>
        <li><a class="dropdown-item" href="#" id="employer-bulk-send-data-btn"><i class="bi bi-send me-2"></i>{{ __('Send Data') }}</a></li>
        <li><a class="dropdown-item" href="#" id="employer-bulk-send-production-btn"><i class="bi bi-diagram-3 me-2"></i>{{ __('Send to P Production') }}</a></li>
        @can('manage-tickets')
        <li><a class="dropdown-item" href="#" id="employer-bulk-generate-pdf-btn"><i class="bi bi-file-earmark-pdf me-2"></i>{{ __('Automated PDF') }}</a></li>
        @endcan
        <li><hr class="dropdown-divider"></li>
        @can('view-finance')
        <li><a class="dropdown-item text-primary" href="#" id="employer-bulk-finance-btn"><i class="bi bi-cash-stack me-2"></i>{{ __('การเงิน (Finance)') }}</a></li>
        @endcan
    </x-bulk-action-bar>

    <div id="employeeList">
        @if($currentView === 'card')
            <div class="list-group emp-tile-grid">
            @forelse($employees as $employee)
                <div class="position-relative">
                    @include('partials._employee_card', [
                        'employee' => $employee,
                        'loop' => $loop,
                        'pagination' => $employees,
                        'showLocateButton' => false,
                        'elementId' => 'employee-card-' . $employee->id,
                        'dragUrl' => request()->fullUrl() . '#employee-card-' . $employee->id
                    ])
                </div>
            @empty
                <p class="text-center text-muted">{{ __('No employees found matching criteria') }}</p>
            @endforelse
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle">
                    <thead>
                        <tr>
                            <th style="width: 1%;"><input class="form-check-input" type="checkbox" id="table-select-all-checkbox"></th>
                            <th style="width: 1%;"></th>
                            <th style="width: 5%;">#</th>
                            <th style="width: 10%;">Photo</th>
                            <th style="width: 25%;">Name (EN)</th>
                            <th style="width: 25%;">Name (TH)</th>
                            <th style="width: 15%;">Passport</th>
                            <th style="width: 10%;">{{ __('Status') }}</th>
                            <th style="width: 10%;">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($employees as $employee)
                            <tr id="employee-row-{{ $employee->id }}">
                                <td><input class="form-check-input employee-checkbox" type="checkbox" value="{{ $employee->id }}" data-employer-id="{{ $employer->id }}"></td>
                                <td>
                                    <span class="cursor-grab"
                                          draggable="true"
                                          data-drag-payload="{{ json_encode([
                                              'id' => $employee->id,
                                              'title' => $employee->employeeNameEn ?? $employee->employeeNameTh,
                                              'title_th' => $employee->employeeNameTh,
                                              'title_en' => $employee->employeeNameEn,
                                              'subtitle' => $employee->job_title ?? 'N/A',
                                              'photo_url' => $employee->employeePhoto ? asset('storage/' . $employee->employeePhoto) : asset('images/default-profile.png'),
                                              'url' => request()->fullUrl() . '#employee-row-' . $employee->id,
                                              'source_menu' => 'Employer Info',
                                              'employer_name' => $employer->employerNameTh,
                                              'nationality' => $employee->employeeNationality
                                          ]) }}"
                                          data-share-menu data-share-type="employee" data-share-id="{{ $employee->id }}"
                                          ondragstart="window.startDragGlobal(event, 'employee', JSON.parse(this.dataset.dragPayload))"
                                         title="{{ __('Drag') }}">
                                        <i class="bi bi-grid-3x2-gap-fill text-muted"></i>
                                    </span>
                                </td>
                                <td>{{ $employees->firstItem() + $loop->index }}</td>
                                <td class="align-middle text-center" style="width: 60px;">
                                    @if($employee->employeePhoto)
                                        <img src="{{ asset('storage/' . $employee->employeePhoto) }}" alt="Photo" class="img-fluid rounded-circle" style="width: 40px; height: 40px; object-fit: cover;">
                                    @else
                                        <div class="bg-secondary rounded-circle d-flex justify-content-center align-items-center text-white" style="width: 40px; height: 40px;">
                                            <i class="bi bi-person-fill"></i>
                                        </div>
                                    @endif
                                </td>
                                <td>{{ $employee->employeeTitleEn ?? '' }} {{ $employee->employeeNameEn ?? __('No English Name') }}</td>
                                <td>{{ $employee->employeeTitleTh ?? '' }} {{ $employee->employeeNameTh ?? __('No Thai Name') }}<br><small class="text-muted">{{ $employee->employeePosition ?? __('Unspecified Position') }}</small></td>
                                <td>{{ $employee->employeePassport ?? '-' }}</td>
                                <td>
                                    @php
                                        $countryCode = \App\Helpers\CountryHelper::getCountryCode($employee->employeeNationality);
                                    @endphp
                                    @if($countryCode)
                                        <div class="d-flex align-items-center">
                                            <img src="{{ asset('images/flags/' . strtolower($countryCode) . '.png') }}" alt="{{ $countryCode }}" class="me-2" style="width: 20px;">
                                            <span>{{ $employee->employeeNationality }}</span>
                                        </div>
                                    @else
                                        {{ $employee->employeeNationality ?? '-' }}
                                    @endif
                                </td>
                                <td>
                                    <x-employee-action-buttons :employee="$employee" :show-locate-button="false" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-3">{{ __('No employees found matching criteria') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="mt-3">
        {{ $employees->links() }}
    </div>
</div>

</div>{{-- /pane employees --}}

<div class="rec-tab-pane" data-rec-pane="history">
{{-- Employment History Section --}}
<div class="d-flex justify-content-between align-items-center mt-5">
    <div>
        <h4 class="mb-0">{{ __('Employment History') }}</h4>
        <p class="text-muted small">{{ __('View all past employment history here') }}</p>
    </div>
    <button type="button" class="btn btn-outline-secondary"
            data-bs-toggle="modal"
            data-bs-target="#employmentHistoryModal"
            data-employer-id="{{ $employer->id }}">
        <i class="bi bi-clock-history me-2"></i>{{ __('View Employment History') }}
    </button>
</div>

</div>{{-- /pane history --}}
    </div>{{-- /rec-tabs --}}
</div>{{-- /content-section --}}

    @include('partials._address_management')
    @include('partials._employee_action_modals')
    {{-- Already on every page for users who can edit employees (layouts/app.blade.php) —
         only include our own copy when that's not the case, so the IDs are never duplicated. --}}
    @unless(auth()->user()->can('edit-employees'))
        @include('employees.modals.advanced_export')
    @endunless
    @include('employees.modals.select_target_employer_modal')

<!-- Business Type Management Modal -->
<div class="modal fade" id="manageBusinessTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ __('Manage Business Types') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="addBusinessTypeForm" class="mb-4">
                    <div class="mb-2">
                        <label class="form-label">{{ __('Thai Name') }}</label>
                        <input type="text" class="form-control form-control-sm" name="name_th" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">{{ __('English Name') }}</label>
                        <input type="text" class="form-control form-control-sm" name="name_en" required>
                    </div>
                    <button type="submit" class="btn btn-sm btn-success w-100">{{ __('Add Type') }}</button>
                </form>
                <hr>
                <h6>{{ __('Existing Types') }}</h6>
                <ul class="list-group" id="businessTypeList">
                    <!-- Loaded via JS -->
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Signature Settings Modal -->
<div class="modal fade" id="signatureSettingsModal" tabindex="-1" aria-labelledby="signatureSettingsModalLabel" aria-hidden="true" x-data="signatureModalController">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="signatureSettingsModalLabel">{{ __('Signature Settings') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" :class="{ 'active': activeTab === 'generate' }" @click="activeTab = 'generate'" type="button">{{ __('Auto Generate') }}</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" :class="{ 'active': activeTab === 'upload' }" @click="activeTab = 'upload'" type="button">{{ __('Upload File') }}</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" :class="{ 'active': activeTab === 'draw' }" @click="activeTab = 'draw'" type="button">{{ __('Draw Signature') }}</button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- Auto Generate Tab -->
                    <div class="tab-pane fade" :class="{ 'show active': activeTab === 'generate' }">
                        <div class="text-center p-4 border rounded bg-light">
                             <p class="mb-3">{{ __('A signature will be automatically generated and saved for this user.') }}</p>
                             <div class="alert alert-info small mb-0">
                                <i class="bi bi-info-circle me-1"></i> {{ __('If a generated signature already exists, it will be kept unless you choose to regenerate.') }}
                             </div>
                        </div>
                    </div>

                    <!-- Upload Tab -->
                    <div class="tab-pane fade" :class="{ 'show active': activeTab === 'upload' }">
                        <div class="mb-3">
                            <label class="form-label">{{ __('Upload Signature Image') }}</label>
                            <input type="file" class="form-control" accept="image/png, image/jpeg, image/jpg" @change="handleFileSelect">
                            <div class="form-text">{{ __('Max size: 2MB. Allowed formats: PNG, JPG.') }}</div>
                        </div>
                    </div>

                    <!-- Draw Tab -->
                    <div class="tab-pane fade" :class="{ 'show active': activeTab === 'draw' }">
                        <div class="mb-2">
                             <label class="form-label">{{ __('Draw Signature below') }}</label>
                             <div class="position-relative">
                                 <canvas id="signature-pad" width="450" height="200" class="bg-white w-100"></canvas>
                             </div>
                        </div>
                        <div class="d-flex justify-content-end">
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="clearCanvas">
                                <i class="bi bi-eraser"></i> {{ __('Clear') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                <button type="button" class="btn btn-primary" @click="saveSettings">{{ __('Save Temporary') }}</button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('signatureField', (fieldName, initialUrl) => ({
            action: 'keep', // keep, generate, upload, draw
            base64: '',
            previewUrl: initialUrl || '',

            init() {
                // Listen for save event from the modal
                window.addEventListener('signature-saved', (event) => {
                    if (event.detail.field === fieldName) {
                        this.action = event.detail.action;
                        this.base64 = event.detail.base64 || '';

                        // Update preview
                        if (this.action === 'draw' && this.base64) {
                            this.previewUrl = this.base64;
                        } else if (this.action === 'upload' && event.detail.file) {
                             // Create a local preview for the uploaded file
                             const reader = new FileReader();
                             reader.onload = (e) => { this.previewUrl = e.target.result; };
                             reader.readAsDataURL(event.detail.file);

                             // Instead of moving the DOM element which can be problematic,
                             // create a new input with DataTransfer to hold the file
                             const container = this.$refs.fileInputContainer;
                             container.innerHTML = ''; // clear previous

                             const dt = new DataTransfer();
                             dt.items.add(event.detail.file);

                             const newFileInput = document.createElement('input');
                             newFileInput.type = 'file';
                             newFileInput.name = fieldName + '_file';
                             newFileInput.classList.add('d-none');
                             newFileInput.files = dt.files;

                             container.appendChild(newFileInput);
                        } else if (this.action === 'generate') {
                            // We can't easily show a preview of server-generated signature before saving
                            // Show a placeholder
                            this.previewUrl = ''; // Clear it or show a placeholder icon
                            // Maybe set a placeholder image via JS? For now, the text "No Signature" or "Pending" will show.
                        }
                    }
                });
            }
        }));

        Alpine.data('signatureModalController', () => ({
            activeTab: 'generate',
            targetField: '',
            canvas: null,
            ctx: null,
            isDrawing: false,
            uploadedFile: null,
            uploadedFileInput: null,
            modalInstance: null,

            init() {
                window.addEventListener('open-signature-modal', (event) => {
                    if (!this.modalInstance) {
                        this.modalInstance = new bootstrap.Modal(document.getElementById('signatureSettingsModal'));
                    }

                    this.targetField = event.detail.field;
                    const currentAction = event.detail.currentAction;

                    // Set initial tab based on current action
                    if (currentAction === 'keep') this.activeTab = 'generate'; // Default to generate if keeping
                    else if (currentAction === 'draw') this.activeTab = 'draw';
                    else if (currentAction === 'upload') this.activeTab = 'upload';
                    else this.activeTab = currentAction; // fallback

                    this.modalInstance.show();

                    // Init canvas after modal is shown
                    setTimeout(() => {
                        this.initCanvas();
                        if (currentAction === 'draw' && event.detail.currentBase64) {
                            this.loadCanvas(event.detail.currentBase64);
                        }
                    }, 500);
                });
            },

            initCanvas() {
                this.canvas = document.getElementById('signature-pad');
                this.ctx = this.canvas.getContext('2d');
                this.ctx.lineWidth = 2;
                this.ctx.lineCap = 'round';
                this.ctx.strokeStyle = '#000';

                const getPos = (e) => {
                    const rect = this.canvas.getBoundingClientRect();
                    const scaleX = this.canvas.width / rect.width;
                    const scaleY = this.canvas.height / rect.height;

                    let clientX, clientY;
                    if (e.changedTouches) {
                         clientX = e.changedTouches[0].clientX;
                         clientY = e.changedTouches[0].clientY;
                    } else {
                         clientX = e.clientX;
                         clientY = e.clientY;
                    }

                    return {
                        x: (clientX - rect.left) * scaleX,
                        y: (clientY - rect.top) * scaleY
                    };
                };

                // Mouse Events
                this.canvas.onmousedown = (e) => {
                    this.isDrawing = true;
                    this.ctx.beginPath();
                    const pos = getPos(e);
                    this.ctx.moveTo(pos.x, pos.y);
                };
                this.canvas.onmousemove = (e) => {
                    if (this.isDrawing) {
                        const pos = getPos(e);
                        this.ctx.lineTo(pos.x, pos.y);
                        this.ctx.stroke();
                    }
                };
                this.canvas.onmouseup = () => { this.isDrawing = false; };
                this.canvas.onmouseout = () => { this.isDrawing = false; };

                // Touch Events
                this.canvas.ontouchstart = (e) => {
                    e.preventDefault();
                    this.isDrawing = true;
                    this.ctx.beginPath();
                    const pos = getPos(e);
                    this.ctx.moveTo(pos.x, pos.y);
                };
                this.canvas.ontouchmove = (e) => {
                    if (this.isDrawing) {
                        e.preventDefault();
                        const pos = getPos(e);
                        this.ctx.lineTo(pos.x, pos.y);
                        this.ctx.stroke();
                    }
                };
                this.canvas.ontouchend = () => { this.isDrawing = false; };
            },

            clearCanvas() {
                if(this.ctx) this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
            },

            loadCanvas(base64) {
                 const img = new Image();
                 img.onload = () => {
                     this.clearCanvas();
                     this.ctx.drawImage(img, 0, 0);
                 };
                 img.src = base64;
            },

            handleFileSelect(e) {
                if (e.target.files.length > 0) {
                    this.uploadedFile = e.target.files[0];
                    this.uploadedFileInput = e.target;
                }
            },

            saveSettings() {
                let eventData = {
                    field: this.targetField,
                    action: this.activeTab,
                };

                if (this.activeTab === 'draw') {
                    eventData.base64 = this.canvas.toDataURL('image/png');
                } else if (this.activeTab === 'upload') {
                    if (this.uploadedFile) {
                        eventData.file = this.uploadedFile;

                        // Clear the modal's input so it can be reused without issue
                        if (this.uploadedFileInput) {
                            this.uploadedFileInput.value = '';
                        }
                    } else {
                        // Validate if an upload was required but missing
                        alert('{{ __("Please select a file to upload.") }}');
                        return;
                    }
                }

                window.dispatchEvent(new CustomEvent('signature-saved', { detail: eventData }));
                this.modalInstance.hide();

                // Clear state
                this.clearCanvas();
                this.uploadedFile = null;
                this.uploadedFileInput = null;
            }
        }));
    });

    document.addEventListener('DOMContentLoaded', function () {
        // --- Employer Form AJAX Submission ---
        const employerForm = document.getElementById('employerForm');
        if (employerForm) {
            employerForm.addEventListener('submit', function (e) {
                e.preventDefault();

                // Clear previous errors
                document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
                document.querySelectorAll('.invalid-feedback').forEach(el => el.remove());

                const formData = new FormData(this);
                const submitBtn = this.querySelector('button[type="submit"]');
                if (!submitBtn) return; // Guard clause

                const originalBtnText = submitBtn.innerHTML;

                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> {{ __("Saving...") }}';

                fetch(this.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: formData
                })
                .then(response => {
                    return response.json().then(data => {
                        if (!response.ok) {
                            throw { status: response.status, data: data };
                        }
                        return data;
                    });
                })
                .then(data => {
                    if (data.success) {
                        Swal.fire({
                            icon: 'success',
                            title: '{{ __("Success") }}',
                            text: data.message || '{{ __("Employer updated successfully.") }}',
                            showConfirmButton: true,
                            confirmButtonText: 'OK'
                        }).then((result) => {
                             if (result.isConfirmed || result.isDismissed) {
                                 const returnUrl = document.getElementById('return_url').value;
                                 window.location.href = returnUrl;
                             }
                        });
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    if (error.status === 422) {
                        // Validation Errors
                        const errors = error.data.errors;
                        let errorMsg = '<div class="text-start"><ul>';
                        for (const field in errors) {
                            errorMsg += `<li>${errors[field][0]}</li>`;
                            const input = document.getElementById(field) || document.querySelector(`[name="${field}"]`);
                            if (input) {
                                input.classList.add('is-invalid');
                                // Check if feedback div already exists (it shouldn't because we removed them, but for safety)
                                let feedbackDiv = input.parentElement.querySelector('.invalid-feedback');
                                if (!feedbackDiv) {
                                     feedbackDiv = document.createElement('div');
                                     feedbackDiv.className = 'invalid-feedback';
                                     input.parentElement.appendChild(feedbackDiv);
                                }
                                feedbackDiv.innerText = errors[field][0];
                            }
                        }
                        errorMsg += '</ul></div>';
                        // Open the first tab holding a rejected field (red dot on each such tab).
                        const recTabs = document.querySelector('#employerForm')?.closest('[data-rec-tabs]');
                        if (recTabs && window.RecordTabs) {
                            const firstTab = window.RecordTabs.refresh(recTabs);
                            if (firstTab) window.RecordTabs.activate(recTabs, firstTab);
                        }

                        Swal.fire({
                            icon: 'error',
                            title: '{{ __("Validation Error") }}',
                            html: errorMsg
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: error.data?.message || '{{ __("An error occurred while saving.") }}'
                        });
                    }
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalBtnText;
                });
            });
        }

        // --- Business Type Logic ---
        const businessTypeSelect = document.getElementById('business_type_select');
        const businessTypeThInput = document.getElementById('businessType');
        const businessTypeEnInput = document.getElementById('businessTypeEn');
        const businessTypeList = document.getElementById('businessTypeList');

        function fetchBusinessTypes() {
            fetch('{{ route('admin.business-types.index') }}')
                .then(response => response.json())
                .then(data => {
                    // Populate Select
                    businessTypeSelect.innerHTML = '<option value="">{{ __('Select...') }}</option>';
                    data.forEach(item => {
                        const option = document.createElement('option');
                        option.value = item.id;
                        option.textContent = `${item.name_th} / ${item.name_en}`;
                        option.dataset.th = item.name_th;
                        option.dataset.en = item.name_en;
                        businessTypeSelect.appendChild(option);
                    });

                    // Populate List in Modal (if exists)
                    if (businessTypeList) {
                        businessTypeList.innerHTML = '';
                        data.forEach(item => {
                            const li = document.createElement('li');
                            li.className = 'list-group-item d-flex justify-content-between align-items-center';
                            li.innerHTML = `
                                <span>${item.name_th} / ${item.name_en}</span>
                                <button class="btn btn-sm btn-outline-danger delete-business-type" data-id="${item.id}"><i class="bi bi-trash"></i></button>
                            `;
                            businessTypeList.appendChild(li);
                        });
                    }
                });
        }

        // Initial Fetch
        fetchBusinessTypes();

        // Handle Select Change
        if (businessTypeSelect) {
            businessTypeSelect.addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                if (selectedOption.value) {
                    businessTypeThInput.value = selectedOption.dataset.th;
                    businessTypeEnInput.value = selectedOption.dataset.en;
                }
            });
        }

        // Handle Add New Type
        const addBusinessTypeForm = document.getElementById('addBusinessTypeForm');
        if (addBusinessTypeForm) {
            addBusinessTypeForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(this);
                const data = {
                    name_th: formData.get('name_th'),
                    name_en: formData.get('name_en')
                };

                fetch('{{ route('admin.business-types.store') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify(data)
                })
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        fetchBusinessTypes();
                        this.reset();
                        showToast('Business Type added', 'success');
                    }
                });
            });
        }

        // Handle Delete Type
        if (businessTypeList) {
            businessTypeList.addEventListener('click', function(e) {
                if (e.target.closest('.delete-business-type')) {
                    const btn = e.target.closest('.delete-business-type');
                    const id = btn.dataset.id;
                    appConfirm('Delete this type?', { danger: true }).then((confirmed) => { if (confirmed) {
                        fetch(`{{ url('admin/business-types') }}/${id}`, {
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            }
                        })
                        .then(response => response.json())
                        .then(result => {
                            if (result.success) {
                                fetchBusinessTypes();
                            }
                        });
                    } });
                }
            });
        }

        // --- End Business Type Logic ---
        // Handle Advanced Edit
        const bulkEditBtn = document.getElementById('employer-bulk-advanced-edit-btn');
        if (bulkEditBtn) {
            bulkEditBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const selected = Array.from(window.getSelectedEmployeeCheckboxes()).map(cb => cb.value);

                if (selected.length === 0) {
                    showToast('{{ __('Please select employees first.') }}', 'danger');
                    return;
                }

                // Create a form dynamically and submit POST
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '{{ route('employees.bulk_edit.select_fields') }}';

                const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                const csrfInput = document.createElement('input');
                csrfInput.type = 'hidden';
                csrfInput.name = '_token';
                csrfInput.value = csrfToken;
                form.appendChild(csrfInput);

                const redirectInput = document.createElement('input');
                redirectInput.type = 'hidden';
                redirectInput.name = 'redirect_to';
                redirectInput.value = window.location.href;
                form.appendChild(redirectInput);

                selected.forEach(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'employee_ids[]';
                    input.value = id;
                    form.appendChild(input);
                });

                document.body.appendChild(form);
                form.submit();
            });
        }

        // Handle Download Files
        const bulkDownloadBtn = document.getElementById('employer-bulk-download-btn');
        if (bulkDownloadBtn) {
            bulkDownloadBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const selected = Array.from(window.getSelectedEmployeeCheckboxes()).map(cb => cb.value);
                if (selected.length === 0) {
                    showToast('{{ __('Please select employees first.') }}', 'danger');
                    return;
                }

                if (window.openBulkDownloadModal) {
                    window.openBulkDownloadModal(selected);
                } else {
                    console.error('Download modal function not found.');
                    showToast('Download function not available.', 'danger');
                }
            });
        }

        const bulkExportBtn = document.getElementById('employer-bulk-advanced-export-btn');
        if (bulkExportBtn) {
            bulkExportBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const selected = Array.from(window.getSelectedEmployeeCheckboxes()).map(cb => cb.value);

                if (selected.length === 0) {
                    showToast('{{ __('Please select employees first.') }}', 'danger');
                    return;
                }

                document.getElementById('export_employee_ids').value = JSON.stringify(selected);
                const modalEl = document.getElementById('advancedExportModal');
                const modal = new bootstrap.Modal(modalEl);
                modal.show();
            });
        }

        const bulkSendDataBtn = document.getElementById('employer-bulk-send-data-btn');
        if (bulkSendDataBtn) {
            bulkSendDataBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const selected = window.getGlobalSelectedIds();

                if (selected.length === 0) {
                    showToast('{{ __('Please select employees first.') }}', 'danger');
                    return;
                }

                // Step 1: Check if all selected employees belong to the same employer (based on current view context)
                let employerIds = new Set();
                checkboxes.forEach(cb => {
                    const empId = cb.getAttribute('data-employer-id');
                    if (empId) employerIds.add(empId);
                });

                if (employerIds.size > 1) {
                     Swal.fire({
                        icon: 'warning',
                        title: '{{ __('Multiple Employers Selected') }}',
                        text: '{{ __('You selected employees from different employers. Please select employees from the same employer for one transaction.') }}'
                    });
                    return;
                }

                // Step 2: Store selected IDs
                window.pendingTicketEmployeeIds = selected;

                // Step 3: Open Modal to Select Target Employer
                const modalEl = document.getElementById('selectTargetEmployerModal');
                const modal = new bootstrap.Modal(modalEl);
                modal.show();
            });
        }

        const bulkFinanceBtn = document.getElementById('employer-bulk-finance-btn');
        if (bulkFinanceBtn) {
            bulkFinanceBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const selected = Array.from(window.getSelectedEmployeeCheckboxes()).map(cb => cb.value);

                if (selected.length === 0) {
                    showToast('{{ __('Please select employees first.') }}', 'danger');
                    return;
                }

                if (typeof window.FinancialSecurity !== 'undefined') {
                    window.FinancialSecurity.checkAndRun(function() {
                        const form = document.createElement('form');
                        form.method = 'GET';
                        form.action = '{{ route("finance.create") }}';

                        // Pass employer_id if we have one
                        const empInput = document.createElement('input');
                        empInput.type = 'hidden';
                        empInput.name = 'employer_id';
                        empInput.value = '{{ $employer->id }}';
                        form.appendChild(empInput);

                        selected.forEach(id => {
                            const input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = 'employee_ids[]';
                            input.value = id;
                            form.appendChild(input);
                        });

                        document.body.appendChild(form);
                        form.submit();
                    });
                } else {
                    console.error('FinancialSecurity module not loaded');
                }
            });
        }

        const bulkSendProductionBtn = document.getElementById('employer-bulk-send-production-btn');
        if (bulkSendProductionBtn) {
            bulkSendProductionBtn.addEventListener('click', function(e) {
                e.preventDefault();
                // Get selected employees
                const checkboxes = window.getSelectedEmployeeCheckboxes();
                const selected = Array.from(checkboxes).map(cb => cb.value);

                // Prepare URL params
                const employerId = '{{ $employer->id }}';
                let url = '{{ route("production.create") }}?employer_id=' + employerId;

                if (selected.length > 0) {
                     const idsJson = encodeURIComponent(JSON.stringify(selected));
                     url += '&employee_ids_json=' + idsJson;
                }

                window.location.href = url;
            });
        }

        const bulkGeneratePdfBtn = document.getElementById('employer-bulk-generate-pdf-btn');
        if (bulkGeneratePdfBtn) {
            bulkGeneratePdfBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const selected = Array.from(window.getSelectedEmployeeCheckboxes()).map(cb => cb.value);

                if (selected.length === 0) {
                    showToast('{{ __('Please select employees first.') }}', 'danger');
                    return;
                }

                // Create form to post to generation modal setup
                const form = document.createElement('form');
                form.method = 'POST';
                // Use relative path to avoid protocol mismatch (http vs https) redirects which strip POST data
                form.action = '{{ route("admin.pdf-templates.generate.modal", [], false) }}';

                const csrf = document.createElement('input');
                csrf.type = 'hidden';
                csrf.name = '_token';
                csrf.value = document.querySelector('meta[name="csrf-token"]').content;
                form.appendChild(csrf);

                const redirectInput = document.createElement('input');
                redirectInput.type = 'hidden';
                redirectInput.name = 'redirect_url';
                redirectInput.value = window.location.href;
                form.appendChild(redirectInput);

                selected.forEach(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'employees[]';
                    input.value = id;
                    form.appendChild(input);
                });

                document.body.appendChild(form);
                form.submit();
            });
        }

        @if (session('highlight_employee'))
            const employeeId = '{{ session('highlight_employee') }}';
            // Try both card ID (Card View) and row ID (Table View)
            const targetElement = document.getElementById('employee-card-' + employeeId) || document.getElementById('employee-row-' + employeeId);

            if (targetElement) {
                // Add a highlight class
                targetElement.classList.add('highlight');

                // Scroll to the element
                targetElement.scrollIntoView({ behavior: 'smooth', block: 'center' });

                // Optional: Remove the highlight after a few seconds
                setTimeout(() => {
                    targetElement.classList.remove('highlight');
                }, 5000); // Highlight for 5 seconds
            }
        @endif
    });

    window.setDocumentAddress = function(addressId) {
        // Show loading state if desired (optional)
        const radio = document.querySelector(`input[name="document_address_radio"][value="${addressId}"]`);

        fetch(`/addresses/${addressId}/set-document`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Refresh page to update badges? Or just toast.
                // Since we added badges via PHP, they won't update without reload.
                // However, the radio button state is correct.
                // We can reload to show the badge correctly if we want.
                // For now, a toast + reload is safest to ensure visual consistency.
                Swal.fire({
                    icon: 'success',
                    title: 'Updated',
                    text: data.message,
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    window.location.reload();
                });
            } else {
                Swal.fire('Error', 'Failed to update document address', 'error');
                // Revert radio?
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire('Error', 'An error occurred', 'error');
        });
    }
</script>
@endpush
