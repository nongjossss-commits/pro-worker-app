@props(['item', 'steps', 'order' => null, 'isHistory' => false])

@php
    $order = $order ?? $item->order;
    $status = $item->status ?? 'pending';
    $isCompleted = $status === 'completed';
    $isCancelled = $status === 'cancelled';
    $isPreProduction = $order->status === 'pre_production';
    $activeTab = $activeTab ?? $order->workType ?? null;

    // Style: if completed/cancelled, flat/grey out.
    $cardClass = 'bg-white border shadow-sm';
    $overlayClass = '';

    if ($isCompleted) {
        $cardClass = 'bg-success bg-opacity-10 border-0 text-muted';
        $overlayClass = 'opacity-75 pointer-events-none';
    } elseif ($isCancelled) {
        $cardClass = 'bg-light border-0 text-secondary grayscale-mode';
        $overlayClass = 'opacity-50 pointer-events-none';
    } elseif ($isPreProduction) {
        // Pre-Production: Blue Border/Glow + "Preparing" visual cue (User Request: Blue/Cyan for Pre-Production)
        $cardClass = 'bg-white border border-info border-3 shadow';
    }

    // Employee Data Proxy
    $titleEn = $item->employee->employeeTitleEn ?? '';
    $nameEn = $item->employee->employeeNameEn ?? $item->new_employee_data['name_en'] ?? 'New Employee';
    $empNameEn = trim("$titleEn $nameEn");

    $titleTh = $item->employee->employeeTitleTh ?? '';
    $nameTh = $item->employee->employeeNameTh ?? $item->new_employee_data['name_th'] ?? '';
    $empNameTh = trim("$titleTh $nameTh");

    $empPhoto = $item->employee && $item->employee->employeePhoto ? asset('storage/' . $item->employee->employeePhoto) . '?t=' . time() : 'https://placehold.co/50x50/e2e8f0/6c757d?text=PIC';
    $empPassport = $item->employee->employeePassport ?? $item->new_employee_data['passport_no'] ?? '-';
    $empNationality = $item->employee->employeeNationality ?? $item->new_employee_data['nationality'] ?? '-';
    $empId = $item->employee_id;

    // MOU Group Color
    $mouGroup = $item->employee->workPermitMOUGroup ?? 'N/A';
    $mouBadgeClass = 'bg-secondary';
    if (str_contains($mouGroup, 'MOU')) {
        $mouBadgeClass = 'bg-primary'; // Blue
    } elseif (str_contains($mouGroup, 'มติขึ้นทะเบียน') || str_contains($mouGroup, 'มติ ลงทะเบียนในประเทศ')) {
        $mouBadgeClass = 'bg-danger'; // Red
    } elseif (str_contains($mouGroup, 'มติต่ออายุในประเทศ')) {
        $mouBadgeClass = 'bg-success'; // Green
    }

    // Appointment Date Logic
    $appDate = $item->appointment_date;
    $appDisplay = '-';
    $appValue = '';
    if ($appDate) {
        $appValue = $appDate->format('Y-m-d H:i');
        if ($appDate->format('H:i:s') === '00:00:00') {
            $appDisplay = $appDate->format('d/m/Y');
        } else {
            $appDisplay = $appDate->format('d/m/Y H:i');
        }
    }

    $appLocation = $item->appointment_location ?? '';
    $isAppCompleted = $item->appointment_completed_at ? true : false;
    $appUpdatedByName = $item->appointmentUpdatedBy->name ?? '';
    $appUpdatedAtHuman = $item->appointment_updated_at ? $item->appointment_updated_at->diffForHumans() : '';

    // Permissions
    $user = auth()->user();
    $isEmployer = $user->hasRole('employer');
    $canManage = $user->can('manage-own-workflow');
    $isReadOnly = $isEmployer && !$canManage;
    $canDelete = $user->hasAnyRole(['admin', 'super-admin']);

    // Restore Logic
    $canRestore = false;
    $expiresAtTimestamp = 0;

    if ($isCompleted && $item->completed_at && !$isHistory) {
        $completedAt = \Carbon\Carbon::parse($item->completed_at);
        $expiresAt = $completedAt->copy()->addHours(24);
        if ($expiresAt->isFuture()) {
            $canRestore = true;
            $expiresAtTimestamp = $expiresAt->timestamp * 1000;
        }
    }

    // Operator Logic — a user, or a typed outside name (custom_operator_name),
    // same as the Registration / Renewal / Pre-Production cards.
    $operator = $item->operator; // Relation must be loaded or accessible
    $customOperatorName = $item->custom_operator_name;
    $operatorName = $customOperatorName ? $customOperatorName . ' (ภายนอก)' : ($operator ? $operator->name : null);
    $operatorId = $item->operator_id;
    $isMe = $operatorId === auth()->id();
    $operatorBtnClass = $customOperatorName ? 'btn-info text-dark' : ($operatorId ? ($isMe ? 'btn-primary' : 'btn-secondary') : 'btn-outline-secondary');
@endphp

<div class="d-flex align-items-center item-card-outer mb-3 {{ $isCancelled ? 'status-cancelled' : '' }}"
     id="item-card-{{ $item->id }}"
     data-status="{{ $status }}"
     style="transition: all 0.3s ease; {{ $isCancelled ? 'filter: grayscale(100%);' : '' }}">

    <div class="card {{ $cardClass }} w-100 position-relative">
    <div class="item-sequence-number"></div>

    {{-- Operator Badge (Bottom Right) --}}
    <div class="position-absolute bottom-0 end-0 m-2 z-index-10">
        <button class="btn btn-sm {{ $operatorBtnClass }} rounded-pill shadow-sm py-0 px-2"
                style="font-size: 0.75rem; border-width: 1px;"
                @hasanyrole('super-admin|admin|staff')
                onclick="window.toggleOperator ? window.toggleOperator({{ $item->id }}, this, '{{ $operatorId ?? '' }}', {{ \Illuminate\Support\Js::from($customOperatorName ?? '') }}) : console.error('toggleOperator not defined')"
                title="{{ $operatorName ? 'Operator: '.$operatorName : 'Click to Assign' }}"
                @else
                disabled
                title="{{ $operatorName ? 'Operator: '.$operatorName : 'Not Assigned' }}"
                @endhasanyrole
                >
            <i class="bi bi-person-badge-fill"></i>
            @if($operatorName)
                <span class="ms-1 fw-bold">{{ $operatorName }}</span>
            @endif
        </button>
    </div>

    <div class="card-body p-3 pt-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start gap-3">
            {{-- Checkbox & Basic Info --}}
            <div class="d-flex align-items-center gap-3 w-100 item-info-section">
                {{-- Checkbox (Optional, for bulk actions if implemented later) --}}
                <div class="form-check" id="checkbox-container-{{ $item->id }}">
                <input class="form-check-input employee-checkbox"
                           type="checkbox"
                       value="{{ $item->employee_id ?? '' }}"
                       id="check_{{ $item->id }}"
                       data-request-context="item:{{ $item->id }}"
                       data-employee-id="{{ $item->employee_id ?? '' }}"
                       data-employer-id="{{ $order->employer_id ?? '' }}"
                       data-name-th="{{ $item->employee->employeeNameTh ?? '' }}"
                       data-name-en="{{ $item->employee->employeeNameEn ?? '' }}"
                       data-title-th="{{ $item->employee->employeeTitleTh ?? '' }}"
                       data-title-en="{{ $item->employee->employeeTitleEn ?? '' }}"
                       data-nationality="{{ $empNationality }}"
                       data-photo="{{ $empPhoto }}"
                       data-employer-name="{{ $order->employer->employerNameTh ?? 'N/A' }}"
                       data-insurance-type="{{ $item->employee->insurance_type ?? '' }}"
                       data-passport="{{ $empPassport }}"
                       {{ (!$item->employee_id || $isReadOnly) ? 'disabled' : '' }}>
                </div>

                <div class="d-flex align-items-center gap-3 {{ $overlayClass }}" id="info-container-{{ $item->id }}">
                    {{-- Avatar --}}
                    <div class="avatar-container position-relative">
                        <img src="{{ $empPhoto }}" class="rounded-circle shadow-sm" style="width: 50px; height: 50px; object-fit: cover;" @if($item->employee && $item->employee->employeePhoto) data-photo-view data-att-name="{{ $item->employee->employeeNameEn ?: $item->employee->employeeNameTh }}" @endif>

                        {{-- Status Badges --}}
                        <span id="badge-completed-{{ $item->id }}" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-success border border-white {{ !$isCompleted ? 'd-none' : '' }}">
                            <i class="bi bi-check"></i>
                        </span>
                        <span id="badge-cancelled-{{ $item->id }}" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-secondary border border-white {{ !$isCancelled ? 'd-none' : '' }}">
                            <i class="bi bi-x"></i>
                        </span>

                        {{-- ป้ายสถานะทางการเงิน (จ่ายแล้ว/บางส่วน/สร้าง installment/ตั้งราคาแล้ว) --}}
                        @if(isset($item->employee->financialStatus))
                            @if($item->employee->financialStatus === 'paid')
                                <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-success border border-white" title="{{ __('Fully Paid') }}">
                                    <i class="bi bi-currency-dollar"></i>
                                </span>
                            @elseif($item->employee->financialStatus === 'partial')
                                <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-primary border border-white" title="{{ __('Partial/Pending Payment') }}">
                                    <i class="bi bi-currency-dollar"></i>
                                </span>
                            @elseif($item->employee->financialStatus === 'installment_created')
                                <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-warning text-dark border border-white" title="{{ __('Installment Created') }}">
                                    <i class="bi bi-currency-dollar"></i>
                                </span>
                            @elseif($item->employee->financialStatus === 'waived')
                                <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-info text-dark border border-white" title="{{ __('No charge (approved)') }}">
                                    <i class="bi bi-slash-circle"></i>
                                </span>
                            @elseif($item->employee->financialStatus === 'waiver_pending')
                                <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-body-tertiary text-body border border-warning" title="{{ __('No charge — waiting for approval') }}">
                                    <i class="bi bi-hourglass-split"></i>
                                </span>
                            @elseif($item->employee->financialStatus === 'priced')
                                <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-secondary border border-white" title="{{ __('Priced') }}">
                                    <i class="bi bi-currency-dollar"></i>
                                </span>
                            @endif
                        @endif
                    </div>

                    {{-- Info --}}
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                             <div class="fw-bold text-dark">{{ $empNameEn }}</div>
                             {{-- Employee Preview Button --}}
                             @if($empId)
                             <button class="btn btn-sm btn-link p-0 btn-preview" style="text-decoration: none; line-height: 1;" data-model-type="employee" data-model-id="{{ $empId }}" title="{{ __('Preview Employee') }}">
                                 <i class="bi bi-search text-info"></i>
                             </button>
                             @endif
                             {{-- Resolution Badge --}}
                             @if($mouGroup !== 'N/A')
                                <span class="badge rounded-pill {{ $mouBadgeClass }} small" style="font-size: 0.65rem;">{{ $mouGroup }}</span>
                             @endif
                             {{-- Pre-Production Badge --}}
                             @if($isPreProduction)
                                <span class="badge rounded-pill bg-info text-dark small" style="font-size: 0.65rem;">{{ __('Preparing') }}</span>
                             @endif
                        </div>
                        <div class="text-muted small">
                            {{ $empNameTh }}
                        </div>

                        {{-- The employee was notified out / moved to another employer while this
                             job is still open — the job stays here until it is finished (2026-11-15). --}}
                        @php
                            $cardEmp = $item->employee;
                            $movedTo = ($cardEmp && $order && $cardEmp->employer_id && (int) $cardEmp->employer_id !== (int) $order->employer_id)
                                ? ($cardEmp->employer?->employerNameTh ?: $cardEmp->employer?->employerNameEn) : null;
                        @endphp
                        @php
                            // "แจ้งออก" ⇄ "แจ้งเข้า / เปลี่ยนนายจ้าง": the same employee's other open
                            // job at another employer (App\Support\ChangeEmployerLinks, 2026-11-19)
                            $otherJob = \App\Support\ChangeEmployerLinks::counterpart($item, $order);
                            $otherEmployer = $otherJob ? ($otherJob->order->employer?->employerNameTh ?: $otherJob->order->employer?->employerNameEn) : null;
                            $otherIsPrep = $otherJob && $otherJob->order->status === 'pre_production';
                        @endphp
                        @if($otherJob)
                        <div class="mt-1">
                            @if($order->workType?->slug === 'notify_out')
                                <span class="badge rounded-pill text-wrap text-start" style="font-size: 0.7rem; background:#fff7e6; border:1px solid #f59e0b; color:#92400e;">
                                    <i class="bi bi-box-arrow-in-right me-1"></i>{{ __('Changing employer — being notified in at: :name', ['name' => $otherEmployer ?: '-']) }}@if($otherIsPrep) ({{ __('Pre-Production') }})@endif
                                </span>
                            @else
                                <span class="badge rounded-pill text-wrap text-start" style="font-size: 0.7rem; background:#fff7e6; border:1px solid #f59e0b; color:#92400e;">
                                    <i class="bi bi-box-arrow-right me-1"></i>{{ __('Notify-out job still open at the old employer: :name', ['name' => $otherEmployer ?: '-']) }}@if($otherIsPrep) ({{ __('Pre-Production') }})@endif
                                </span>
                            @endif
                        </div>
                        @endif
                        @if($cardEmp && !$isCompleted && ($cardEmp->terminated_at || $movedTo))
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            @if($cardEmp->terminated_at)
                                <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle" style="font-size: 0.68rem;">
                                    <i class="bi bi-box-arrow-right me-1"></i>{{ __('Notified out :date', ['date' => $cardEmp->terminated_at->format('d/m/Y')]) }}
                                </span>
                            @endif
                            @if($movedTo)
                                <span class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle text-wrap text-start" style="font-size: 0.68rem;">
                                    <i class="bi bi-arrow-left-right me-1"></i>{{ __('Now with employer: :name', ['name' => $movedTo]) }}
                                </span>
                            @endif
                        </div>
                        @endif

                        {{-- แจ้งเข้า บต.52/55/56: the team this employee had in "แจ้งเข้า / เปลี่ยนนายจ้าง" (2026-11-19) --}}
                        @if($item->source_item_id && ($srcTeam = $item->sourceItem?->group_name ?: $item->group_name))
                            <div class="mt-1">
                                <span class="badge rounded-pill" style="font-size: 0.7rem; background:#f3e8ff; border:1px solid #c084fc; color:#6b21a8;">
                                    <i class="bi bi-people-fill me-1"></i>{{ __('Team (change employer): :team', ['team' => $srcTeam]) }}
                                </span>
                            </div>
                        @endif

                        {{-- Employer Info (Requested Feature) --}}
                        @if($order && $order->employer)
                        <div class="small text-primary mt-1">
                             <i class="bi bi-building me-1"></i> {{ $order->employer->employerNameTh ?? $order->employer->employerNameEn }}
                             <button class="btn btn-sm btn-link p-0 ms-1 btn-preview"
                                style="text-decoration: none;"
                                data-model-type="employer"
                                data-model-id="{{ $order->employer_id }}"
                                title="Preview Employer">
                                 <i class="bi bi-search"></i>
                             </button>
                        </div>
                        @endif

                        <div class="small text-muted mt-1">
                            {{-- Draft (not yet saved) employee: only the typed passport exists. --}}
                            @unless($item->employee)
                            <span class="me-2"><i class="bi bi-passport text-primary me-1"></i> {{ $empPassport }}</span>
                            @endunless
                            <span class="d-inline-flex align-items-center">
                                <i class="bi bi-geo-alt-fill text-danger me-1"></i>
                                {{ $empNationality }}
                            </span>
                        </div>
                        {{-- Same details as the Employees menu cards (Super Admin → Settings), with copy buttons. --}}
                        @include('partials._work_card_fields', ['employee' => $item->employee])
                    </div>
                </div>

                {{-- Info panel: appointment · outsource login · RA / request / reference no. · note —
                     one grid with the same label + box style (layout only: CSS .wf-panel in
                     workflow/partials/_item_card_panel_style). --}}
                <div class="wf-panel">
                {{-- Appointment Date & Location --}}
                <div class="ms-md-4 wf-appt" x-data="{
                    isAppCompleted: {{ $isAppCompleted ? 'true' : 'false' }},
                    dateValue: @js($appValue),
                    displayValue: @js($appDisplay),
                    locationValue: @js($appLocation),
                    updatedByName: @js($appUpdatedByName),
                    updatedAtHuman: @js($appUpdatedAtHuman),
                    toggleAppComplete() {
                        fetch('/workflow/item/{{ $item->id }}/appointment-complete', {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }
                        }).then(res => res.json()).then(data => {
                            if(data.success) {
                                // toggled
                            } else {
                                this.isAppCompleted = !this.isAppCompleted; // revert
                            }
                        });
                    },
                    openEditModal() {
                        Swal.fire({
                            title: '{{ __("อัพเดทวันนัดหมาย") }}',
                            html: `
                                <div class='mb-3 text-start'>
                                    <label class='form-label fw-bold'>{{ __('Date & Time') }}</label>
                                    <input type='text' id='swal-dateInput' class='form-control bg-white' placeholder='{{ __('Select Date...') }}'>
                                </div>
                                <div class='mb-3 text-start'>
                                    <label class='form-label fw-bold'>{{ __('Location') }}</label>
                                    <input type='text' id='swal-locationValue' class='form-control' value='${this.locationValue}' placeholder='{{ __('e.g., Office A') }}'>
                                </div>
                            `,
                            showCancelButton: true,
                            confirmButtonText: '<i class=\'bi bi-check-lg\'></i> {{ __('Save') }}',
                            cancelButtonText: '{{ __('Cancel') }}',
                            confirmButtonColor: '#198754',
                            focusConfirm: false,
                            didOpen: () => {
                                flatpickr(document.getElementById('swal-dateInput'), {
                                    enableTime: true,
                                    dateFormat: 'Y-m-d H:i',
                                    altInput: true,
                                    altFormat: 'd/m/Y H:i',
                                    allowInput: true,
                                    time_24hr: true,
                                    defaultDate: this.dateValue
                                });
                            },
                            preConfirm: () => {
                                return {
                                    date: document.getElementById('swal-dateInput').value,
                                    location: document.getElementById('swal-locationValue').value
                                }
                            }
                        }).then((result) => {
                            if (result.isConfirmed) {
                                const data = result.value;
                                fetch('/workflow/item/{{ $item->id }}/appointment', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                    body: JSON.stringify({ appointment_date: data.date, appointment_location: data.location })
                                }).then(res => res.json()).then(resData => {
                                    if(resData.success) {
                                        this.dateValue = data.date;
                                        this.locationValue = data.location;

                                        if (resData.appointment_updated_by_name) {
                                            this.updatedByName = resData.appointment_updated_by_name;
                                            this.updatedAtHuman = resData.appointment_updated_at_human;
                                        }

                                        Swal.fire({
                                            toast: true,
                                            position: 'top-end',
                                            icon: 'success',
                                            title: '{{ __("Saved") }}',
                                            showConfirmButton: false,
                                            timer: 1500
                                        });

                                        if (!this.dateValue) {
                                            this.displayValue = '-';
                                        } else {
                                            try {
                                                let parts = this.dateValue.split(' ');
                                                let dateParts = parts[0].split('-'); // [YYYY, MM, DD]
                                                let timePart = parts[1] || '00:00';
                                                let displayDate = `${dateParts[2]}/${dateParts[1]}/${dateParts[0]}`;
                                                if (timePart === '00:00') {
                                                    this.displayValue = displayDate;
                                                } else {
                                                    this.displayValue = `${displayDate} ${timePart}`;
                                                }
                                            } catch (e) {
                                                this.displayValue = this.dateValue;
                                            }
                                        }
                                    }
                                });
                            }
                        });
                    }
                }">
                    <div style="min-width: 170px;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <small class="text-muted d-block" style="font-size: 0.7rem;">{{ __('Appointment') }}</small>
                            <div class="form-check form-switch" title="{{ __('Mark Appointment Completed') }}">
                                <input class="form-check-input cursor-pointer" type="checkbox" x-model="isAppCompleted" @change="toggleAppComplete()">
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 cursor-pointer position-relative"
                             @click="openEditModal()"
                             :class="{ 'opacity-50': isAppCompleted }">

                             <div class="text-primary fw-bold small border rounded px-2 py-1 bg-white shadow-sm d-flex flex-column justify-content-center px-2 w-100" style="min-height: 38px;">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-calendar-event text-warning me-1"></i>
                                    <span x-text="displayValue"></span>
                                    <i x-show="isAppCompleted" class="bi bi-check-circle-fill text-success ms-auto"></i>
                                </div>
                                <div x-show="locationValue" class="text-muted wf-oneline" style="font-size: 0.7rem;" :title="locationValue">
                                    <i class="bi bi-geo-alt me-1"></i><span x-text="locationValue"></span>
                                </div>
                             </div>
                        </div>

                        <!-- Appt Updated By -->
                        <div x-show="updatedByName" class="mt-1 text-end wf-oneline" style="font-size: 0.65rem;" x-cloak :title="updatedAtHuman + ' โดย ' + updatedByName">
                            <span class="text-muted"><i class="bi bi-clock"></i> <span x-text="updatedAtHuman"></span> โดย <span x-text="updatedByName"></span></span>
                        </div>
                    </div>
                </div>

                {{-- NEW CREDENTIALS SECTION --}}
                <div class="ms-md-4 wf-cred" x-data="{
                    isEditing: false,
                    email: {{ json_encode($item->employee->email ?? '') }},
                    savedEmail: {{ json_encode($item->employee->email ?? '') }},
                    outsource_code: {{ json_encode($item->employee->outsource_code ?? '') }},
                    copy(el, text) {
                        if (!text) return;
                        navigator.clipboard.writeText(text).then(() => {
                            const originalHtml = el.innerHTML;
                            el.innerHTML = '<i class=\'bi bi-check text-success\'></i>';
                            setTimeout(() => el.innerHTML = originalHtml, 1000);
                        });
                    },
                    // Duplicate warning first (same popup as the Edit form) — partials/_duplicate_field_check
                    save() {
                        if (this.email === this.savedEmail) { this._saveNow(); return; }
                        window.checkEmployeeFieldDuplicates({ employeeEmail: this.email }, {{ $item->employee->id ?? 'null' }})
                            .then(ok => { if (ok) this._saveNow(); });
                    },
                    _saveNow() {
                        fetch('/workflow/item/{{ $item->id }}/update-credentials', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ email: this.email, outsource_code: this.outsource_code })
                        })
                        .then(res => {
                            if (!res.ok) {
                                return res.json().then(err => { throw err; });
                            }
                            return res.json();
                        })
                        .then(data => {
                            if(data.success) {
                                this.isEditing = false;
                                this.savedEmail = this.email;
                                Swal.fire({
                                    toast: true,
                                    position: 'top-end',
                                    icon: 'success',
                                    title: '{{ __("Saved") }}',
                                    showConfirmButton: false,
                                    timer: 1500
                                });
                            }
                        })
                        .catch(error => {
                            let msg = '{{ __("Failed to save.") }}';
                            if (error.message) msg = error.message;
                            if (error.errors) {
                                const firstKey = Object.keys(error.errors)[0];
                                if (firstKey) msg = error.errors[firstKey][0];
                            }
                            Swal.fire({
                                icon: 'error',
                                title: '{{ __("Error") }}',
                                text: msg,
                                confirmButtonText: '{{ __("OK") }}'
                            });
                        });
                    }
                }">
                    <small class="text-muted d-block wf-label">{{ __('Outsource login') }}</small>
                    {{-- Display Mode --}}
                    <div x-show="!isEditing" class="align-items-center gap-2" :class="{ 'd-flex': !isEditing }">
                        <div class="d-flex flex-column gap-1">
                             <div class="d-flex align-items-center gap-1 border rounded px-2 py-1 bg-white shadow-sm" style="min-width: 200px;">
                                <i class="bi bi-envelope text-muted me-1"></i>
                                <span x-text="email || '-'" class="small text-truncate" style="max-width: 150px;" :title="email"></span>
                                <button @click="copy($event.currentTarget, email)" class="btn btn-link p-0 ms-auto text-secondary" title="Copy Email" x-show="email">
                                    <i class="bi bi-clipboard"></i>
                                </button>
                             </div>
                             <div class="d-flex align-items-center gap-1 border rounded px-2 py-1 bg-white shadow-sm" style="min-width: 200px;">
                                <i class="bi bi-key text-muted me-1"></i>
                                <span x-text="outsource_code || '-'" class="small text-truncate" style="max-width: 150px;" :title="outsource_code"></span>
                                <button @click="copy($event.currentTarget, outsource_code)" class="btn btn-link p-0 ms-auto text-secondary" title="Copy Outsource Code" x-show="outsource_code">
                                    <i class="bi bi-clipboard"></i>
                                </button>
                             </div>
                        </div>
                        @if(!$isReadOnly)
                        <button @click="isEditing = true" class="btn btn-sm btn-outline-secondary rounded-circle" title="Edit Credentials">
                            <i class="bi bi-pencil-fill" style="font-size: 0.7rem;"></i>
                        </button>
                        @endif
                    </div>

                    {{-- Edit Mode --}}
                    <div x-show="isEditing" @click.outside="isEditing = false" class="flex-column gap-1 p-2 bg-white border rounded shadow-sm" :class="{ 'd-flex': isEditing }" style="display: none; min-width: 220px;">
                        <input x-model="email" type="text" class="form-control form-control-sm" placeholder="Email">
                        <input x-model="outsource_code" type="text" class="form-control form-control-sm" placeholder="Outsource Code">
                        <div class="d-flex gap-1 mt-1">
                            <button @click="save()" class="btn btn-sm btn-success flex-grow-1"><i class="bi bi-check-lg"></i></button>
                            <button @click="isEditing = false" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-lg"></i></button>
                        </div>
                    </div>
                </div>

                {{-- REMARKS & 3 Extra Fields SECTION --}}
                <div class="ms-md-4 d-flex flex-column gap-2 wf-more" style="min-width: 140px; max-width: 250px;">
                    <div class="wf-remark" x-data="{
                        isEditing: false,
                        remarkText: {{ json_encode($item->remarks ?? '') }},
                        tempRemarkText: '',
                        isSaving: false,
                        startEditing() {
                            this.tempRemarkText = this.remarkText;
                            this.isEditing = true;
                            this.$nextTick(() => { this.$refs.remarkInput.focus(); });
                        },
                        saveRemark() {
                            this.isSaving = true;
                            fetch('/workflow/item/{{ $item->id }}/remarks', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                    'Accept': 'application/json'
                                },
                                body: JSON.stringify({ remarks: this.tempRemarkText })
                            })
                            .then(response => {
                                if (!response.ok) throw new Error(response.statusText);
                                return response.json();
                            })
                            .then(data => {
                                if (data.success) {
                                    this.remarkText = data.remarks ?? this.tempRemarkText; // Update local text from response or input
                                    this.isEditing = false;
                                    Swal.fire({
                                        toast: true,
                                        position: 'top-end',
                                        icon: 'success',
                                        title: 'บันทึกหมายเหตุสำเร็จ',
                                        showConfirmButton: false,
                                        timer: 1500
                                    });
                                } else {
                                    Swal.fire('Error', 'เกิดข้อผิดพลาดในการบันทึก', 'error');
                                }
                            })
                            .catch(error => {
                                Swal.fire('Error', `เกิดข้อผิดพลาด: ${error}`, 'error');
                            })
                            .finally(() => {
                                this.isSaving = false;
                            });
                        }
                    }">
                        <div>
                            <small class="text-muted d-block fw-bold" style="font-size: 0.7rem;">หมายเหตุ</small>

                            <div class="d-flex align-items-start gap-1">
                                <div x-cloak :style="{ display: !isEditing ? 'flex' : 'none' }" class="align-items-start gap-1 w-100">
                                    <div class="text-dark small border rounded px-2 py-1 bg-light flex-grow-1 text-wrap overflow-hidden wf-remark-box" style="min-height: 31px; word-break: break-word;" :title="remarkText">
                                        <span x-text="remarkText || '-'"></span>
                                    </div>
                                    <button @click="startEditing()" class="btn btn-sm btn-outline-secondary rounded-circle flex-shrink-0" style="padding: 2px 6px;" title="แก้ไขหมายเหตุ">
                                        <i class="bi bi-pencil-fill" style="font-size: 0.75rem;"></i>
                                    </button>
                                </div>

                                <div x-cloak :style="{ display: isEditing ? 'block' : 'none' }" class="w-100">
                                    <textarea x-ref="remarkInput" x-model="tempRemarkText" class="form-control form-control-sm mb-1" rows="3" placeholder="กรอกข้อความหมายเหตุ..."></textarea>
                                    <div class="d-flex gap-1">
                                        <button @click="saveRemark()" :disabled="isSaving" class="btn btn-sm btn-success flex-grow-1">
                                            <i class="bi bi-check-lg" x-show="!isSaving"></i>
                                            <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true" x-show="isSaving" style="display: none;"></span>
                                        </button>
                                        <button @click="isEditing = false" :disabled="isSaving" class="btn btn-sm btn-outline-secondary flex-shrink-0">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 3 Extra Fields (Editable) --}}
                    {{-- Use @js() (single-quoted output) — @json() outputs
                         "value" which breaks the outer x-data="..." HTML
                         attribute at the first inner double-quote, leaking
                         the entire JS block onto the page as visible text.
                         See _employee_card.blade.php for full explanation. --}}
                    <div class="d-flex flex-column gap-2 wf-fields" x-data="{
                        isEditing: false,
                        nameList: @js($item->employee->name_list_number ?? ''),
                        savedNameList: @js($item->employee->name_list_number ?? ''),
                        reqNo: @js($item->request_number ?? ''),
                        refId: @js($item->employee->employee_reference_id ?? ''),
                        updateMethod: 'item_update',
                        updateUrl: @js(route('production.items.update_fields', $item->id)),
                        copy(el, text) {
                            if (!text) return;
                            navigator.clipboard.writeText(text).then(() => {
                                const originalHtml = el.innerHTML;
                                el.innerHTML = '<i class=\'bi bi-check text-success\'></i>';
                                setTimeout(() => el.innerHTML = originalHtml, 1000);
                            });
                        },
                        fitText(el) {
                            if (!el) return;
                            el.style.fontSize = '';
                            this.$nextTick(() => {
                                if (el.offsetParent === null) return;
                                if (el.scrollWidth > el.clientWidth) {
                                     let size = 87.5;
                                     while (el.scrollWidth > el.clientWidth && size > 50) {
                                         size -= 5;
                                         el.style.fontSize = size + '%';
                                     }
                                }
                            });
                        },
                        init() {
                            this.$watch('isEditing', value => {
                                if (!value) {
                                    this.$nextTick(() => {
                                        this.fitText(this.$refs.raDisplay);
                                        this.fitText(this.$refs.reqDisplay);
                                        this.fitText(this.$refs.refDisplay);
                                    });
                                }
                            });
                        },
                        // Duplicate warning for the RA number first (same popup as the Edit form)
                        saveFields() {
                            if (this.nameList === this.savedNameList) { this._saveFieldsNow(); return; }
                            window.checkEmployeeFieldDuplicates({ name_list_number: this.nameList }, {{ $item->employee->id ?? 'null' }})
                                .then(ok => { if (ok) this._saveFieldsNow(); });
                        },
                        _saveFieldsNow() {
                            let formData = new FormData();
                            formData.append('_method', 'PUT');
                            formData.append('_token', '{{ csrf_token() }}');
                            formData.append('request_number', this.reqNo);

                            // Request 1: Update the specific request number (item)
                            let req1 = fetch(this.updateUrl, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                body: formData
                            });

                            // Request 2: Update the global fields (name_list_number, employee_reference_id)
                            let empFormData = new FormData();
                            empFormData.append('_method', 'PUT');
                            empFormData.append('_token', '{{ csrf_token() }}');
                            empFormData.append('name_list_number', this.nameList);
                            empFormData.append('employee_reference_id', this.refId);
                            empFormData.append('employer_id', @js($item->employee->employer_id ?? ''));
                            empFormData.append('employeeNameEn', @js($item->employee?->getRawOriginal('employeeNameEn') ?? ''));

                            let req2 = fetch('{{ route('employees.update', $item->employee->id ?? 0) }}', {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                body: empFormData
                            });

                            Promise.all([req1, req2])
                            .then(responses => Promise.all(responses.map(res => res.json())))
                            .then(dataArray => {
                                // Check if both succeeded, or if at least the primary one succeeded
                                if (typeof showToast === 'function') {
                                    showToast('{{ __('Saved successfully') }}', 'success');
                                } else {
                                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: '{{ __('Saved successfully') }}', showConfirmButton: false, timer: 1500 });
                                }
                                this.savedNameList = this.nameList;
                                this.isEditing = false;
                            })
                            .catch(err => {
                                console.error(err);
                                if (typeof showToast === 'function') {
                                    showToast('{{ __('Error saving') }}', 'danger');
                                } else {
                                    Swal.fire({ toast: true, position: 'top-end', icon: 'error', title: '{{ __('Error saving') }}', showConfirmButton: false, timer: 1500 });
                                }
                            });
                        }
                    }">
                        <div class="d-flex align-items-end gap-2">
                            {{-- Field 1: Name List (Renamed to RA) --}}
                            <div style="flex-grow: 1;">
                                <small class="text-muted d-block" style="font-size: 0.7rem;">เลข RA จากระบบ outsource</small>
                                <div x-show="!isEditing" class="d-flex align-items-center justify-content-between small text-dark border rounded px-2 py-1 bg-light overflow-hidden" style="min-height: 31px;">
                                    <div x-ref="raDisplay" x-init="fitText($el)" class="text-nowrap overflow-hidden flex-grow-1" x-text="nameList || '-'" :title="nameList"></div>
                                    <button x-show="nameList" @click="copy($event.currentTarget, nameList)" class="btn btn-link p-0 text-secondary ms-1 flex-shrink-0" title="{{ __('Copy') }}">
                                        <i class="bi bi-clipboard" style="font-size: 0.8rem;"></i>
                                    </button>
                                </div>
                                <input x-show="isEditing" type="text" class="form-control form-control-sm" x-model="nameList" placeholder="RA No.">
                            </div>

                            {{-- Action Buttons --}}
                            <div class="d-flex gap-1 mb-1">
                                <button x-show="!isEditing" @click="isEditing = true" class="btn btn-sm btn-outline-secondary rounded-circle" title="Edit Fields">
                                    <i class="bi bi-pencil-fill"></i>
                                </button>
                                <button x-show="isEditing" @click="saveFields()" class="btn btn-sm btn-success rounded-circle" title="Save Fields">
                                    <i class="bi bi-check-lg"></i>
                                </button>
                                <button x-show="isEditing" @click="isEditing = false" class="btn btn-sm btn-outline-danger rounded-circle" title="Cancel">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>

                        {{-- Field 2: Request No --}}
                        <div style="width: 100%;">
                            <small class="text-muted d-block" style="font-size: 0.7rem;">เลขที่คำขอ</small>
                            <div x-show="!isEditing" class="d-flex align-items-center justify-content-between small text-dark border rounded px-2 py-1 bg-light overflow-hidden" style="min-height: 31px;">
                                <div x-ref="reqDisplay" x-init="fitText($el)" class="text-nowrap overflow-hidden flex-grow-1" x-text="reqNo || '-'" :title="reqNo"></div>
                                <button x-show="reqNo" @click="copy($event.currentTarget, reqNo)" class="btn btn-link p-0 text-secondary ms-1 flex-shrink-0" title="{{ __('Copy') }}">
                                    <i class="bi bi-clipboard" style="font-size: 0.8rem;"></i>
                                </button>
                            </div>
                            <input x-show="isEditing" type="text" class="form-control form-control-sm" x-model="reqNo" placeholder="Request No.">
                        </div>

                        {{-- Field 3: Ref ID --}}
                        <div style="width: 100%;">
                            <small class="text-muted d-block" style="font-size: 0.7rem;">เลขอ้างอิงคนงาน</small>
                            <div x-show="!isEditing" class="d-flex align-items-center justify-content-between small text-dark border rounded px-2 py-1 bg-light overflow-hidden" style="min-height: 31px;">
                                <div x-ref="refDisplay" x-init="fitText($el)" class="text-nowrap overflow-hidden flex-grow-1" x-text="refId || '-'" :title="refId"></div>
                                <button x-show="refId" @click="copy($event.currentTarget, refId)" class="btn btn-link p-0 text-secondary ms-1 flex-shrink-0" title="{{ __('Copy') }}">
                                    <i class="bi bi-clipboard" style="font-size: 0.8rem;"></i>
                                </button>
                            </div>
                            <input x-show="isEditing" type="text" class="form-control form-control-sm" x-model="refId" placeholder="Ref ID">
                        </div>
                    </div>
                </div>
                </div>{{-- /.wf-panel --}}

            </div>

            @php
                $isNotifyOut = isset($activeTab) && ($activeTab->slug ?? '') === 'notify_out';
            @endphp

            {{-- Actions row — notify_out panel is inserted as the first flex
                 item so it sits adjacent to (rather than below) the button row.
                 With justify-content-end + flex-wrap, on wide screens they
                 share one horizontal band; on narrow screens they wrap
                 together, keeping the card compact vertically. --}}
            <div class="d-flex gap-2 flex-wrap justify-content-end align-items-center mt-2">

                {{-- notify_out compact panel — first flex item so it appears
                     just to the left of the action buttons on the same row. --}}
                @if($isNotifyOut && !$isCompleted && !$isCancelled)
                    @php
                        $noDate = $item->notify_out_date ? \Carbon\Carbon::parse($item->notify_out_date)->format('Y-m-d') : '';
                        $noReason = $item->notify_out_reason ?? '';
                        $hasDate = !empty($noDate);
                    @endphp
                    <div class="border border-warning border-2 rounded p-2 bg-warning bg-opacity-10 me-auto"
                         style="max-width: 460px; width: 100%; min-width: 260px;"
                         x-data="notifyOutFields({ itemId: {{ $item->id }}, initialDate: '{{ $noDate }}', initialReason: @js($noReason) })">
                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                            <span class="small fw-bold text-muted"><i class="bi bi-calendar-x-fill me-1"></i>{{ __('แจ้งออก') }}</span>
                            <template x-if="hasDate">
                                <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">
                                    <i class="bi bi-check-circle me-1"></i>{{ __('พร้อมเสร็จสิ้น') }}
                                </span>
                            </template>
                            <template x-if="!hasDate">
                                <span class="badge bg-warning text-dark border" style="font-size: 0.68rem;">
                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ __('ต้องระบุวันแจ้งออกก่อนเสร็จสิ้น') }}
                                </span>
                            </template>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label text-muted small mb-1" style="font-size: 0.72rem;">{{ __('วันแจ้งออก') }} <span class="text-danger">*</span></label>
                                <input type="date" class="form-control form-control-sm"
                                       x-model="data.notify_out_date"
                                       @change="save()"
                                       :class="{'border-warning bg-warning bg-opacity-10': !hasDate}">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label text-muted small mb-1" style="font-size: 0.72rem;">{{ __('เหตุผล') }} <span class="text-muted">({{ __('ไม่บังคับ') }})</span></label>
                                <div class="input-group input-group-sm">
                                    <select class="form-select form-select-sm" x-model="data.notify_out_reason" @change="save()" style="max-width: 180px;">
                                        <option value="">-- {{ __('เลือกเหตุผล') }} --</option>
                                        <option value="ลาออก">{{ __('ลาออก') }}</option>
                                        <option value="เลิกจ้าง">{{ __('เลิกจ้าง') }}</option>
                                        <option value="ครบสัญญา">{{ __('ครบสัญญา') }}</option>
                                        <option value="เปลี่ยนนายจ้าง">{{ __('เปลี่ยนนายจ้าง') }}</option>
                                        <option value="หนีกลับประเทศ">{{ __('หนีกลับประเทศ') }}</option>
                                        <option value="เสียชีวิต">{{ __('เสียชีวิต') }}</option>
                                    </select>
                                    <input type="text" class="form-control form-control-sm" x-model="data.notify_out_reason" @blur="save()" placeholder="{{ __('หรือพิมพ์เหตุผลเอง') }}">
                                </div>
                            </div>
                        </div>
                        <div class="small text-muted mt-1" x-show="lastSaved" style="display: none;" x-text="lastSaved"></div>
                    </div>
                @endif

                {{-- notify_out completed: single-line recorded info, first flex item --}}
                @if($isNotifyOut && $isCompleted && $item->notify_out_date)
                    <div class="small text-muted align-self-center" style="max-width: 460px; margin-right: auto;">
                        <i class="bi bi-calendar-x-fill me-1"></i>
                        <strong>{{ __('แจ้งออกเมื่อ') }}:</strong> {{ \Carbon\Carbon::parse($item->notify_out_date)->format('d/m/Y') }}
                        @if($item->notify_out_reason)
                            <span class="ms-2"><strong>{{ __('เหตุผล') }}:</strong> {{ $item->notify_out_reason }}</span>
                        @endif
                    </div>
                @endif

                @if(!$isReadOnly)
                    @if($isPreProduction)
                        @if($activeTab && $activeTab->slug !== 'mou')
                            @can('approve-production')
                            {{-- Send to Workflow Button (Only in Pre-Production) --}}
                            <button class="btn btn-primary btn-sm fw-bold shadow-sm px-3"
                                    onclick="sendToWorkflow({{ $item->id }})"
                                    title="{{ __('Send to Workflow') }}">
                                <i class="bi bi-box-arrow-right"></i> <span class="d-none d-lg-inline">{{ __('Send to Workflow') }}</span>
                            </button>
                            @endcan
                        @endif
                    @else
                        {{-- Send Back to Pre-Production --}}
                        @if(!$isCompleted && !$isCancelled)
                            @if($order->workType?->isNotifyInReport())
                            {{-- Tab 5 has no preparation stage: instead, take the employee off
                                 this card and back into the "Add Employees" list (picked by
                                 mistake / to put them on another card). --}}
                            @if($order->status === 'active')
                            <button class="btn btn-outline-info btn-sm fw-bold shadow-sm px-3"
                                    onclick="returnNotifyInReportItem({{ $item->id }})"
                                    title="{{ __('Take off this card and back to the list of employees to pick') }}">
                                 <i class="bi bi-arrow-return-left"></i> <span class="d-none d-lg-inline">{{ __('Return to list') }}</span>
                            </button>
                            @endif
                            @elseif($activeTab && $activeTab->slug !== 'mou')
                            <button class="btn btn-info btn-sm fw-bold shadow-sm px-3 text-white"
                                    onclick="sendBackToPreProduction({{ $item->id }})"
                                    title="{{ __('Back to Preparation') }}">
                                 <i class="bi bi-arrow-counterclockwise"></i> <span class="d-none d-lg-inline">{{ __('Back to Prep') }}</span>
                            </button>
                            @endif
                        @endif
                    @endif

                    {{-- Edit Button --}}
                    @if($empId)
                        <button class="btn btn-sm btn-outline-primary rounded-pill px-3"
                            onclick="openEditEmployeeModal({{ $empId }}, {{ $item->id }})"
                            title="Edit Employee">
                            <i class="bi bi-pencil-square"></i>
                        </button>
                    @else
                        {{-- Temp Employee (Edit not fully linked yet, but button visible as requested) --}}
                        <button class="btn btn-sm btn-outline-primary rounded-pill px-3"
                            onclick="Swal.fire('{{ __('Notice') }}', '{{ __('Please register this employee first to edit full details.') }}', 'info')"
                            title="Edit Employee">
                            <i class="bi bi-pencil-square"></i>
                        </button>
                    @endif
                @endif

                {{-- Work expenses of this card (2026-11-27) --}}
                @if($empId)
                    <x-expense-button :employee-id="$empId" type="production_item" :context-id="$item->id" />
                @endif

                @if(!$isReadOnly)
                    {{-- Manage Team --}}
                    <button class="btn btn-sm btn-outline-primary rounded-pill px-3"
                        onclick="openManageTeamModal({{ $item->id }}, this)"
                        data-group-name="{{ $item->group_name }}"
                        data-order-id="{{ $order->id }}"
                        title="{{ __('Manage Team') }}">
                        <i class="bi bi-people-fill"></i> <span class="d-none d-lg-inline">{{ __('Team') }}</span>
                    </button>

                    {{-- SAVE TO DB (Finalize) — hidden for multi-card (allow_multiple_orders)
                         tabs like MOU Import: each card there is its own one-off job, finished
                         all at once via the card-level "Finish this job" button instead (see
                         WorkflowController::finalizeOrder()), not employee-by-employee. --}}
                    @unless($order->workType->allow_multiple_orders ?? false)
                    <button class="btn btn-sm btn-success rounded-pill px-3 {{ ($isCompleted || $isCancelled) ? 'd-none' : '' }}"
                        id="btn-save-{{ $item->id }}"
                        title="Mark as Completed"
                        onclick="finalizeItem({{ $item->id }})">
                        <i class="bi bi-check-lg"></i> <span class="d-none d-lg-inline">{{ __('Finish') }}</span>
                    </button>
                    @endunless

                    {{-- CANCEL --}}
                    <button class="btn btn-sm btn-outline-secondary rounded-pill px-3 {{ ($isCompleted || $isCancelled) ? 'd-none' : '' }}"
                        id="btn-cancel-{{ $item->id }}"
                        title="Cancel Item"
                        onclick="cancelItem({{ $item->id }})">
                        <i class="bi bi-x-circle"></i> <span class="d-none d-lg-inline">{{ __('Cancel') }}</span>
                    </button>

                    {{-- RESTORE (For Cancelled) --}}
                    <button class="btn btn-sm btn-outline-warning rounded-pill px-3 {{ !$isCancelled ? 'd-none' : '' }}"
                        id="btn-restore-{{ $item->id }}"
                        title="Restore"
                        onclick="restoreItem({{ $item->id }})">
                        <i class="bi bi-arrow-counterclockwise"></i> {{ __('Restore') }}
                    </button>

                    {{-- UNDO (For Completed - Within 24h) --}}
                    @if($canRestore)
                    <div x-data="{
                        expires: {{ $expiresAtTimestamp }},
                        text: '',
                        init() {
                             this.tick();
                             setInterval(() => this.tick(), 60000);
                        },
                        tick() {
                             const now = new Date().getTime();
                             const diff = this.expires - now;
                             if (diff <= 0) {
                                 this.text = 'Expired';
                             } else {
                                 const hours = Math.floor(diff / (1000 * 60 * 60));
                                 const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
                                 this.text = hours + 'h ' + minutes + 'm';
                             }
                        }
                    }" class="d-inline-block">
                        <button class="btn btn-sm btn-outline-warning rounded-pill px-3"
                            id="btn-undo-{{ $item->id }}"
                            title="Undo"
                            onclick="restoreItem({{ $item->id }})">
                            <i class="bi bi-arrow-counterclockwise"></i> {{ __('Undo') }}
                            <span class="badge bg-warning text-dark ms-1" x-text="text"></span>
                        </button>
                    </div>
                    @endif

                    @if($isHistory)
                        <span class="badge bg-secondary align-self-center">{{ __('Archived') }}</span>
                    @endif
                @endif

                {{-- Delete (Soft) --}}
                @if($canDelete)
                <button class="btn btn-sm btn-outline-danger rounded-pill px-3" title="Delete" onclick="deleteItem({{ $item->id }})">
                    <i class="bi bi-trash-fill"></i>
                </button>
                @endif

                {{-- Drag into LINE / click to copy or share (partials/_share_card_scripts) --}}
                @if($empId)
                <x-share-handle type="employee" :id="$empId" :name="$nameEn" :context="'item:' . $item->id" class="btn btn-sm btn-light border rounded-pill px-3" />
                @endif
            </div>
        </div>

        {{-- COUNTDOWN TIMER (If Completed & Within 24h) --}}
        @if($canRestore)
             <div class="mt-3 w-100 d-flex justify-content-center" x-data="{
                expires: {{ $expiresAtTimestamp }},
                displayText: '',
                init() {
                        this.update();
                        setInterval(() => this.update(), 60000);
                },
                update() {
                        const now = new Date().getTime();
                        const diff = this.expires - now;
                        if (diff <= 0) {
                            this.displayText = '{{ __('Locked') }}';
                        } else {
                            const totalMinutes = Math.floor(diff / (1000 * 60));
                            const hours = Math.floor(totalMinutes / 60);
                            const minutes = totalMinutes % 60;

                            if (hours >= 1) {
                                this.displayText = hours + ' {{ __('Hours remaining') }}';
                            } else {
                                this.displayText = minutes + ' {{ __('Minutes remaining') }}';
                            }
                        }
                }
            }">
                <span class="badge bg-success fs-6 shadow-sm px-3 py-2" x-text="displayText" x-show="displayText !== '{{ __('Locked') }}'"></span>
            </div>
        @endif

        {{-- Steps Progress Bar --}}
        <div class="mt-3 {{ $overlayClass }}" id="steps-container-{{ $item->id }}">
            <div class="d-flex gap-2 flex-wrap">
                @foreach($steps as $step)
                    @php
                        // Check if completed via completedWorkTypeSteps pivot
                        // $item->completedWorkTypeSteps is loaded
                        $isStepCompleted = $item->completedWorkTypeSteps->contains('id', $step->id);

                        // Default Style
                        $btnClass = 'btn-light border text-secondary';
                        $btnStyle = '';

                        if ($isStepCompleted) {
                             $btnClass = "btn-success text-white"; // Default success for workflow
                        }

                        // Tab 5: steps are ticked on the employer card only (everyone moves together).
                        $canManage = auth()->user()->can('update-progress-steps') && !($order->workType?->isNotifyInReport() ?? false);
                        $disabled = ($isCompleted || $isCancelled || $isReadOnly || !$canManage) ? 'disabled' : '';
                        $onclick = $canManage ? "onclick=\"toggleWorkStep({$item->id}, {$step->id}, " . ($isStepCompleted ? 'false' : 'true') . ")\"" : '';
                    @endphp
                    <button
                        class="btn btn-sm {{ $btnClass }} rounded-pill px-3 step-btn-{{ $item->id }}-{{ $step->id }}"
                            style="font-size: 0.8rem; {{ $btnStyle }}"
                            {!! $onclick !!}
                        data-step-id="{{ $step->id }}"
                            {{ $disabled }}
                    >
                        {{ $step->name }}
                        @if($isStepCompleted) <i class="bi bi-check-circle-fill ms-1"></i> @endif
                    </button>
                @endforeach
            </div>
        </div>
    </div>
    </div>
</div>
@include('workflow.partials._item_card_panel_style')
