@php
    $employerName = $employee->employer->employerNameTh ?? 'N/A';
    // Fix for duplicate IDs in list views
    $cardId = 'employee-card-' . ($idPrefix ?? '') . $employee->id;
    // Determine the source menu name if passed, otherwise try to infer or default
    $sourceMenu = $source_menu ?? __('Employee List');
    // Generate the drag source URL. Use the 'dragUrl' prop if provided (for custom anchors like in Groups),
    // otherwise fallback to a standard hash link on the current page.
    $dragSourceUrl = $dragUrl ?? (request()->fullUrlWithQuery(['highlight_employee' => $employee->id]) . '#' . $cardId);

    $dragPayload = [
        'id' => $employee->id,
        'title' => $employee->employeeNameEn ?? $employee->employeeNameTh,
        'title_th' => $employee->employeeNameTh,
        'title_en' => $employee->employeeNameEn,
        'subtitle' => $employee->job_title ?? 'N/A',
        'photo_url' => $employee->employeePhoto ? asset('storage/' . $employee->employeePhoto) : asset('images/default-profile.png'),
        'url' => $dragSourceUrl,
        'source_menu' => $sourceMenu,
        'employer_name' => $employerName,
        'nationality' => $employee->employeeNationality
    ];
@endphp

@php
    $cardBorderStyle = '';
    $cardTone = ''; // status colour → --emp-tone (tile look in partials/_employee_tiles)
    if (isset($employee->active_workflows) && $employee->active_workflows->isNotEmpty()) {
        $isRegistration = $employee->active_workflows->contains('is_registration', true);
        $isRenewal = $employee->active_workflows->contains('is_renewal', true);
        $hasStandardWorkflow = $employee->active_workflows->contains(function ($value, $key) {
            return ($value->is_pre_production === false) && (!isset($value->is_registration) || !$value->is_registration) && (!isset($value->is_renewal) || !$value->is_renewal);
        });

        if ($isRegistration) {
            $cardBorderStyle = 'border-left: 4px solid #8B5CF6;';
            $cardTone = '#8B5CF6';
            $overlayBorder = 'border: 2px solid #8B5CF6;';
            $overlayBg = 'background-color: rgba(139, 92, 246, 0.08);';
        } elseif ($isRenewal) {
            $cardBorderStyle = 'border-left: 4px solid #EC4899;';
            $cardTone = '#EC4899';
            $overlayBorder = 'border: 2px solid #EC4899;';
            $overlayBg = 'background-color: rgba(236, 72, 153, 0.08);';
        } elseif ($hasStandardWorkflow) {
            $cardBorderStyle = 'border-left: 4px solid #ffc107;';
            $cardTone = '#ffc107';
            $overlayBorder = 'border: 2px solid #ffc107;';
            $overlayBg = 'background-color: rgba(255, 223, 0, 0.08);';
        } else {
            $cardBorderStyle = 'border-left: 4px solid #0dcaf0;';
            $cardTone = '#0dcaf0';
            $overlayBorder = 'border: 2px solid #0dcaf0;';
            $overlayBg = 'background-color: rgba(13, 202, 240, 0.08);';
        }

        // Every kind of work the employee is in (e.g. changing employer in
        // Workflow AND in Renewal resolution) — the tile splits its colours
        // between them (partials/_employee_tiles). Fixed order = the priority above.
        $hasPreProduction = $employee->active_workflows->contains('is_pre_production', true);
        $cardTones = array_values(array_filter([
            $isRegistration ? '#8B5CF6' : null,
            $isRenewal ? '#EC4899' : null,
            $hasStandardWorkflow ? '#ffc107' : null,
            $hasPreProduction ? '#0dcaf0' : null,
        ])) ?: [$cardTone];
    }
    $cardToneStyle = '';
    if ($cardTone) {
        $tones = $cardTones;
        $n = count($tones);
        // hard colour stops: [a 0 50%, b 50% 100%] — split, not blended
        $stops = implode(', ', array_map(fn ($c, $i) => $c . ' ' . round($i * 100 / $n, 2) . '% ' . round(($i + 1) * 100 / $n, 2) . '%', $tones, array_keys($tones)));
        $cardToneStyle = ' --emp-tone: ' . $tones[0] . '; --emp-tone-2: ' . ($tones[1] ?? $tones[0]) . ';'
            . ' --emp-tone-bar: linear-gradient(90deg, ' . $stops . '); --emp-tone-ring: conic-gradient(from -90deg, ' . $stops . ');';
    }
@endphp
<div id="{{ $cardId }}" class="employee-card card mb-3 position-relative{{ ($cardTones ?? null) && count($cardTones) > 1 ? ' emp-multi-tone' : '' }}" style="{{ $cardBorderStyle }}{{ $cardToneStyle }}"@if(($cardTones ?? null) && count($cardTones) > 1) data-tone-count="{{ count($cardTones) }}"@endif>
    <x-last-edited-badge :model="$employee" />
    @if(isset($employee->active_workflows) && $employee->active_workflows->isNotEmpty())
        {{-- Desktop/Tablet: overlay centered on card (≥576px) --}}
        <div class="d-none d-sm-flex position-absolute top-0 start-0 w-100 h-100 justify-content-center align-items-center rounded"
             style="{{ $overlayBorder }} {{ $overlayBg }} z-index: 10; pointer-events: none;">
             <div class="d-flex flex-column gap-2" style="pointer-events: auto; touch-action: auto;">
                @foreach($employee->active_workflows as $wf)
                    @php
                        $url = $wf->url;
                        if (isset($wf->is_registration) && $wf->is_registration) {
                            $style = 'background-color: #8B5CF6; color: white;';
                            $icon = 'bi-person-badge';
                            $tooltip = __('Go to Registration Resolution');
                            $badgeClass = '';
                        } elseif (isset($wf->is_renewal) && $wf->is_renewal) {
                            $style = 'background-color: #EC4899; color: white;';
                            $icon = 'bi-arrow-repeat';
                            $tooltip = __('Go to Renewal Resolution');
                            $badgeClass = '';
                        } elseif (isset($wf->is_pre_production) && $wf->is_pre_production) {
                            $style = '';
                            $icon = 'bi-hourglass-split';
                            $tooltip = __('Go to Pre-Production');
                            $badgeClass = 'bg-info';
                        } else {
                            $style = '';
                            $icon = 'bi-gear-fill';
                            $tooltip = __('Go to Workflow');
                            $badgeClass = 'bg-warning';
                        }
                    @endphp
                    <a href="{{ $url }}"
                       class="badge {{ $badgeClass }} text-dark text-decoration-none shadow-sm border border-dark resolution-badge"
                       title="{{ $tooltip }}"
                       style="{{ $style }}">
                       <i class="bi {{ $icon }}"></i><span class="rb-text">@if(!empty($wf->status_label)){{ $wf->status_label }}: @endif{{ $wf->name }}</span>
                    </a>
                @endforeach
             </div>
        </div>
    @endif
    <div class="card-body d-flex flex-wrap align-items-center" style="row-gap: 0.5rem;">
        <div class="me-3 flex-shrink-0">
            <input class="form-check-input employee-checkbox" type="checkbox" value="{{ $employee->id }}" data-employee-id="{{ $employee->id }}" data-employer-id="{{ $employee->employer_id }}" data-name-th="{{ $employee->employeeNameTh }}" data-name-en="{{ $employee->employeeNameEn }}" data-photo="{{ $employee->employeePhoto ? asset('storage/' . $employee->employeePhoto) : asset('images/default-profile.png') }}" data-employer-name="{{ $employee->employer->employerNameTh ?? 'N/A' }}">
        </div>

        <div class="position-relative flex-shrink-0" style="margin-right: 1rem;">
            <img src="{{ $employee->employeePhoto ? asset('storage/' . $employee->employeePhoto) : asset('images/default-profile.png') }}"
                loading="lazy"
                alt="Photo" class="employee-photo-thumb" style="width: 48px; height: 48px; object-fit: cover; border-radius: 50%;" @if($employee->employeePhoto) data-photo-view data-att-name="{{ $employee->employeeNameEn ?: $employee->employeeNameTh }}" @endif>
            @if(isset($employee->financialStatus))
                @if($employee->financialStatus === 'paid')
                    <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-success border border-white" title="{{ __('Fully Paid') }}" style="font-size: 0.6rem; padding: 0.25em 0.4em;">
                        <i class="bi bi-currency-dollar"></i>
                    </span>
                @elseif($employee->financialStatus === 'partial')
                    <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-primary border border-white" title="{{ __('Partial/Pending Payment') }}" style="font-size: 0.6rem; padding: 0.25em 0.4em;">
                        <i class="bi bi-currency-dollar"></i>
                    </span>
                @elseif($employee->financialStatus === 'installment_created')
                    <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-warning text-dark border border-white" title="{{ __('Installment Created') }}" style="font-size: 0.6rem; padding: 0.25em 0.4em;">
                        <i class="bi bi-currency-dollar"></i>
                    </span>
                @elseif($employee->financialStatus === 'waived')
                    <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-info text-dark border border-white" title="{{ __('No charge (approved)') }}" style="font-size: 0.6rem; padding: 0.25em 0.4em;">
                        <i class="bi bi-slash-circle"></i>
                    </span>
                @elseif($employee->financialStatus === 'waiver_pending')
                    <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-body-tertiary text-body border border-warning" title="{{ __('No charge — waiting for approval') }}" style="font-size: 0.6rem; padding: 0.25em 0.4em;">
                        <i class="bi bi-hourglass-split"></i>
                    </span>
                @elseif($employee->financialStatus === 'priced')
                    <span class="position-absolute bottom-0 start-100 translate-middle badge rounded-pill bg-secondary border border-white" title="{{ __('Priced') }}" style="font-size: 0.6rem; padding: 0.25em 0.4em;">
                        <i class="bi bi-currency-dollar"></i>
                    </span>
                @endif
            @endif
        </div>

        <div class="employee-info flex-grow-1 position-relative">
            {{-- Group & Team Tags --}}
            @if($employee->teams && $employee->teams->count() > 0 && !($hideTeamTags ?? false))
                <div class="position-absolute top-0 end-0 mt-0 me-2 d-flex flex-wrap justify-content-end gap-1" style="max-width: 250px;">
                    @foreach($employee->teams as $team)
                        @if($team->group)
                        <a href="{{ route('groups.locate_member', ['group' => $team->group->id, 'employee' => $employee->id]) }}"
                           class="badge text-decoration-none"
                           style="background-color: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; font-weight: normal; font-size: 0.75rem;"
                           title="{{ __('Group') }}: {{ $team->group->name }} | {{ __('Team') }}: {{ $team->name }}"
                           onclick="event.preventDefault(); Swal.fire({
                               title: '{{ __('Go to group') }}',
                               text: '{{ __('Do you want to go to group') }}: {{ $team->group->name }}?',
                               icon: 'question',
                               showCancelButton: true,
                               confirmButtonText: '{{ __('Go') }}',
                               cancelButtonText: '{{ __('Cancel') }}'
                           }).then((result) => { if(result.isConfirmed) window.location.href = this.href; })">
                            <i class="bi bi-tag-fill me-1"></i>{{ $team->group->name }}
                        </a>
                        @endif
                    @endforeach
                </div>
            @endif

            <span class="employee-name-en">
                {{-- Running number: plain "1." in the row layout, a badge in the card's top-left corner in tiles (partials/_employee_tiles). --}}
                <span class="emp-card-no">@if(isset($pagination) && $pagination instanceof \Illuminate\Pagination\LengthAwarePaginator){{ ($pagination->currentPage() - 1) * $pagination->perPage() + $loop->iteration }}@else{{ $loop->iteration }}@endif<span class="emp-card-no-dot">.</span></span>
                {{ $employee->employeeTitleEn ?? '' }} {{ $employee->employeeNameEn ?? __('No English Name') }}
            </span>

            {{-- Only ever appears here when searching (the default browse
                 view excludes these), so staff can visually tell which
                 record is the inactive one when comparing two identity-field
                 duplicates. --}}
            @if(isset($historyEmployerId))
                {{-- Completed Work History popup (partials/_history_employee_tiles): this person has
                     since been notified out, or now works for another employer than the finished
                     job's — so the user can leave them out of a summary / download. --}}
                @php $historyNote = __('No longer with this employer — check before including them in a summary or download.'); @endphp
                @if($employee->terminated_at)
                    <span class="badge bg-danger ms-1 history-status-badge" title="{{ $historyNote }}"><i class="bi bi-box-arrow-right me-1"></i>{{ __('Notified out :date', ['date' => $employee->terminated_at->format('d/m/Y')]) }}</span>
                @endif
                @if($employee->employer_id && $employee->employer_id != $historyEmployerId)
                    <span class="badge bg-warning text-dark ms-1 history-status-badge" title="{{ $historyNote }}"><i class="bi bi-arrow-left-right me-1"></i>{{ $employee->employer ? __('Now with another employer: :name', ['name' => $employerName]) : __('Now with another employer') }}</span>
                @endif
            @elseif($employee->terminated_at)
                <span class="badge bg-secondary ms-1">{{ __('Terminated') }}</span>
            @elseif($employee->status === 'registration_cancelled')
                <span class="badge bg-secondary ms-1">{{ __('Registration Cancelled') }}</span>
            @endif

            <button type="button" class="btn btn-sm btn-outline-info btn-preview p-0 border-0 bg-transparent ms-2" data-model-type="employee" data-model-id="{{ $employee->id }}" title="{{ __('Preview Data') }}">
                <i class="bi bi-search"></i>
            </button>

            @if($employee->employeeNationality)
                @php
                    $countryCode = \App\Helpers\CountryHelper::getCountryCode($employee->employeeNationality);
                @endphp
                {{-- Name in the user's language (NationalityList); flag only where an image exists. --}}
                <span class="badge bg-light text-dark ms-2 d-inline-flex align-items-center emp-card-nat">
                    @if($countryCode)
                        <img src="{{ asset('images/flags/' . strtolower($countryCode) . '.png') }}" alt="{{ $countryCode }}" style="width: 16px; height: 12px; margin-right: 5px;">
                    @endif
                    <span>{{ \App\Helpers\NationalityList::label($employee->employeeNationality) }}</span>
                </span>
            @endif

            {{-- Incomplete Data menu: how many mandatory fields are still empty. --}}
            @if(!empty($is_incomplete_view))
                @php $missingCount = count(\App\Helpers\CompletenessHelper::getMissingFields($employee, $mandatoryFields ?? null)); @endphp
                @if($missingCount > 0)
                    <span class="badge bg-warning text-dark ms-1 emp-card-missing"><i class="bi bi-exclamation-triangle-fill me-1"></i>{{ __('Missing :n fields', ['n' => $missingCount]) }}</span>
                @endif
            @endif

            <span class="employee-name-th d-block" title="{{ $employee->employeeTitleTh ?? '' }} {{ $employee->employeeNameTh ?? 'N/A' }} ({{ $employee->job_title ?? 'N/A' }})">
                {{ $employee->employeeTitleTh ?? '' }} {{ $employee->employeeNameTh ?? 'N/A' }} ({{ $employee->job_title ?? 'N/A' }})
            </span>

            <span class="employer-name d-block text-muted">
                {{-- Text part shortens with "…" in tiles; the preview button after it always stays visible. --}}
                <span class="emp-employer-text" title="{{ __('Employer:') }} {{ $employerName }}">{{ __('Employer:') }} {{ $employerName }}
                @if(request('addrProvince') && $employee->employer)
                    @foreach($employee->employer->getMatchedAddressLabels(request('addrProvince'), request('addrDistrict'), request('addrSubDistrict')) as $label)
                        <span class="text-primary small fw-bold">{{ $label }}</span>
                    @endforeach
                @endif
                </span>
                @if($employee->employer)
                <button type="button" class="btn btn-sm btn-outline-info btn-preview p-0 border-0 bg-transparent ms-2" data-model-type="employer" data-model-id="{{ $employee->employer->id }}" title="{{ __('Preview Data') }}">
                    <i class="bi bi-search"></i>
                </button>
                @endif
            </span>

            {{-- Detail lines chosen by Super Admin → Settings → Employee Card Details (EmployeeCardFieldsService). --}}
            @php $cardFields = \App\Services\EmployeeCardFieldsService::selected(); @endphp
            @if(count($cardFields))
            <div class="document-details small mt-2">
                @foreach($cardFields as $fieldIndex => $field)
                    @php
                        $cardFieldValue = \App\Services\EmployeeCardFieldsService::value($employee, $field);
                        $cardFieldText = \App\Services\EmployeeCardFieldsService::label($field) . ': ' . $cardFieldValue;
                    @endphp
                    <span class="emp-card-field" title="{{ $cardFieldText }}">{{ $cardFieldText }}@if($cardFieldValue !== '-') <button type="button" class="pv-copy" data-copy="{{ $cardFieldValue }}" title="{{ __('Copy') }}" aria-label="{{ __('Copy') }} {{ \App\Services\EmployeeCardFieldsService::label($field) }}"><i class="bi bi-copy"></i></button>@endif</span>@if($fieldIndex < count($cardFields) - 1)<span class="emp-card-field-sep"> | </span>@endif
                @endforeach
            </div>
            @include('partials._card_copy_btn_style')
            @endif
        </div>

        {{-- Single unified actions section: right on ≥576px, below on <576px --}}
        <div class="employee-actions-unified">
            {{-- Mobile-only status badges (below 576px) --}}
            @if(isset($employee->active_workflows) && $employee->active_workflows->isNotEmpty())
                <div class="d-flex flex-wrap gap-2 mb-2 d-sm-none">
                    @foreach($employee->active_workflows as $wf)
                        @php
                            $url = $wf->url;
                            if (isset($wf->is_registration) && $wf->is_registration) {
                                $mStyle = 'background-color: #8B5CF6; color: white;';
                                $mIcon = 'bi-person-badge';
                            } elseif (isset($wf->is_renewal) && $wf->is_renewal) {
                                $mStyle = 'background-color: #EC4899; color: white;';
                                $mIcon = 'bi-arrow-repeat';
                            } elseif (isset($wf->is_pre_production) && $wf->is_pre_production) {
                                $mStyle = 'background-color: #0dcaf0; color: white;';
                                $mIcon = 'bi-hourglass-split';
                            } else {
                                $mStyle = 'background-color: #ffc107; color: #212529;';
                                $mIcon = 'bi-gear-fill';
                            }
                        @endphp
                        <a href="{{ $url }}"
                           class="badge text-decoration-none shadow-sm resolution-badge"
                           title="@if(!empty($wf->status_label)){{ $wf->status_label }}: @endif{{ $wf->name }}"
                           style="{{ $mStyle }} touch-action: auto;">
                           <i class="bi {{ $mIcon }}"></i><span class="rb-text">@if(!empty($wf->status_label)){{ $wf->status_label }}: @endif{{ $wf->name }}</span>
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="d-flex flex-wrap align-items-center gap-2">
                @if(isset($isTrashView) && $isTrashView)
                    @include('admin.trash._action_buttons', ['modelName' => 'employees', 'item' => $employee])
                @else
                    <x-employee-action-buttons :employee="$employee" :show-locate-button="($showLocateButton ?? false)" />
                    @if(isset($currentTeamId))
                        <form action="{{ route('groups.teams.members.remove', ['team' => $currentTeamId, 'employee' => $employee->id]) }}" method="POST" class="d-inline delete-member-form">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('Remove from Team') }}">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </form>
                    @endif
                @endif
                <span class="btn btn-sm btn-light border cursor-grab"
                      draggable="true"
                      data-drag-payload="{{ json_encode($dragPayload) }}"
                      data-share-menu data-share-type="employee" data-share-id="{{ $employee->id }}"
                      ondragstart="window.startDragGlobal(event, 'employee', JSON.parse(this.dataset.dragPayload))"
                     title="{{ __('Drag') }}">
                    <i class="bi bi-grid-3x2-gap-fill text-muted"></i>
                </span>
            </div>
        </div>
    </div>
</div>
