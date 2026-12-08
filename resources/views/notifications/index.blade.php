@extends('layouts.app')
@section('title', __('Notification List'))

@section('content')
<x-help-button manual="notifications" title="{{ __('Notifications') }}" />
<div class="content-section">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0">{{ __('Notification List') }}</h2>
        <div class="d-flex gap-2">
            {{-- Manual Re-check Button --}}
            <form action="{{ route('notifications.check-expiries') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-primary" title="{{ __('Manually check for expiring documents immediately') }}">
                    <i class="bi bi-arrow-clockwise"></i> {{ __('Re-check Expiries') }}
                </button>
            </form>

            @can('manage-users')
                <a href="{{ route('admin.notification_settings.index') }}" class="btn btn-outline-primary">
                    <i class="bi bi-gear-fill"></i> {{ __('Notification Settings') }}
                </a>
            @endcan
        </div>
    </div>

    <x-address-filter :provinces="$addressOptions['provinces']" :districts="$addressOptions['districts']" :subDistricts="$addressOptions['subDistricts']" />

    <div class="card mb-4">
        <div class="card-body">
            <form action="{{ route('notifications.index') }}" method="GET" class="d-flex flex-column gap-3">
                <input type="hidden" name="active_tab" id="active_tab_input" value="{{ request('active_tab', 'ninety_day_report') }}">

                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-3">
                        <x-live-search-filter
                            pick-field="employee_pick_id,job_owner_pick_id"
                            endpoint="{{ route('notifications.preview_search_combined') }}"
                            name="employer_filter_name"
                            id-target="employer_filter_id"
                            id-value="{{ request('employer_filter_id') }}"
                            placeholder="{{ __('Search employee, employer or job owner (name, ID, passport...)') }}"
                            value="{{ request('employer_filter_name') }}"
                            class="form-control form-control-sm"
                        />
                    </div>
                    <div class="col-12 col-md-3">
                        <x-live-search-filter
                            endpoint="{{ route('notifications.preview_search') }}"
                            name="search"
                            placeholder="{{ request('employer_filter_id') ? __('Search within this employer...') : (request('employer_filter_name') ? __('Narrow these results (employee, employer, job owner...)') : __('Pick an employer above to narrow further')) }}"
                            value="{{ request('search') }}"
                            class="form-control form-control-sm"
                            :disabled="!request('employer_filter_id') && !request('employer_filter_name')"
                        />
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        {{-- Month + year of the actual expiry date: on date-based tabs this also lists employees not inside the alert window yet. --}}
                        <div class="input-group input-group-sm" title="{{ __('Shows everyone whose date falls in this month, including those not alerted yet') }}">
                            <select name="month" class="form-select form-select-sm">
                                <option value="">-- {{ __('Filter') }} {{ __('Month') }} --</option>
                                @foreach(range(1, 12) as $m)
                                    <option value="{{ $m }}" @selected(request('month') == $m)>{{ \Carbon\Carbon::create(2000, $m, 1)->locale(app()->getLocale())->translatedFormat('F') }}</option>
                                @endforeach
                            </select>
                            <select name="year" class="form-select form-select-sm" style="flex: 0 0 6.25rem; max-width: 6.25rem;">
                                @foreach(range(now()->year - 2, now()->year + 3) as $y)
                                    <option value="{{ $y }}" @selected((int) request('year', now()->year) === $y)>{{ $y }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6 col-md-2">
                        <x-nationality-select name="nationality" class="form-select form-select-sm" :selected="request('nationality')" :empty="'-- ' . __('All Nationalities') . ' --'" />
                    </div>
                    <div class="col-12 col-md-2">
                        <select name="mou_type" class="form-select form-select-sm">
                            <option value="">-- {{ __('All MOU Types') }} --</option>
                            @foreach(\App\Models\WorkPermitType::ordered()->get() as $wpType)
                                <option value="{{ $wpType->name }}" @selected(request('mou_type') == $wpType->name)>{{ $wpType->name }}</option>
                            @endforeach
                            <option value="อื่นๆ" @selected(request('mou_type') == 'อื่นๆ')>{{ __('Others') }}</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2">
                        <select name="insurance_type" class="form-select form-select-sm">
                            <option value="">-- {{ __('Insurance Type') }} --</option>
                            <option value="none" {{ request('insurance_type') == 'none' ? 'selected' : '' }}>{{ __('No Insurance') }}</option>
                            <option value="ประกันสังคม" {{ request('insurance_type') == 'ประกันสังคม' ? 'selected' : '' }}>{{ __('Social Security') }}</option>
                            <option value="ประกันโรงพยาบาล" {{ request('insurance_type') == 'ประกันโรงพยาบาล' ? 'selected' : '' }}>{{ __('Hospital Insurance') }}</option>
                            <option value="ประกันเอกชน" {{ request('insurance_type') == 'ประกันเอกชน' ? 'selected' : '' }}>{{ __('Private Insurance') }}</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-auto">
                        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-search"></i> {{ __('Filter') }}</button>
                    </div>
                    <div class="col-6 col-md-auto">
                        <a href="{{ route('notifications.index') }}" class="btn btn-secondary btn-sm w-100">{{ __('Clear') }}</a>
                    </div>
                </div>

                <div class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-2 border-top pt-3">
                    {{-- VIEW CONTROLS --}}
                    <div class="btn-group btn-group-sm">
                        <input type="radio" class="btn-check" name="view" id="view-card" value="card" onchange="this.form.submit()" @checked(request('view', 'card') === 'card')>
                        <label class="btn btn-outline-primary" for="view-card"><i class="bi bi-grid-3x3-gap-fill"></i></label>

                        <input type="radio" class="btn-check" name="view" id="view-table" value="table" onchange="this.form.submit()" @checked(request('view') === 'table')>
                        <label class="btn btn-outline-primary" for="view-table"><i class="bi bi-table"></i></label>
                    </div>
                    {{-- Items per page — same 25 / 50 / 100 buttons as the Employees menu; the last pick is remembered (RemembersPerPage). --}}
                    @php $perPageQuery = collect(request()->query())->reject(fn ($v, $k) => $k === 'page' || str_ends_with($k, '_page'))->all(); @endphp
                    <div class="btn-group btn-group-sm" title="{{ __('Items per page:') }}">
                        @foreach($perPageOptions as $option)
                            <a href="{{ route('notifications.index', array_merge($perPageQuery, ['per_page' => $option])) }}" class="btn {{ $currentPerPage == $option ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $option }}</a>
                        @endforeach
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Bulk Action Bar (matching standard design from other menus) --}}
    <div id="bulk-action-bar-notifications" class="bulk-action-bar align-items-center gap-2 p-2 bg-light border rounded shadow-lg"
         style="display: none; position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%); z-index: 1060; width: auto; min-width: 400px;">
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" id="select-all-checkbox-notifications">
            <label class="form-check-label fw-bold" for="select-all-checkbox-notifications">
                {{ __('Select All') }} (<span id="selected-count-notifications">0</span>)
            </label>
        </div>

        <div class="vr mx-2"></div>

        <div class="dropdown">
            <button class="btn btn-sm btn-secondary dropdown-toggle" type="button" id="notificationBulkActionBtn" data-bs-toggle="dropdown" aria-expanded="false" disabled>
                {{ __('Actions') }}
            </button>
            <ul class="dropdown-menu" aria-labelledby="notificationBulkActionBtn">
                <li><a class="dropdown-item" href="#" id="notification-bulk-advanced-edit-btn"><i class="bi bi-pencil-square me-2 text-primary"></i>{{ __('Advanced Edit') }}</a></li>
                <li><a class="dropdown-item" href="#" id="notification-bulk-advanced-export-btn"><i class="bi bi-file-earmark-spreadsheet me-2 text-success"></i>{{ __('Advanced Export') }}</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="#" id="notification-bulk-download-btn"><i class="bi bi-download me-2 text-info"></i>{{ __('Download Files') }}</a></li>
                <li><a class="dropdown-item" href="#" id="notification-bulk-send-data-btn"><i class="bi bi-send me-2"></i>{{ __('Send Data') }}</a></li>
                <li><a class="dropdown-item" href="#" id="notification-bulk-send-production-btn"><i class="bi bi-clipboard-data me-2"></i>{{ __('Send to P Production') }}</a></li>
                @can('manage-tickets')
                <li><a class="dropdown-item" href="#" id="notification-bulk-generate-pdf-btn"><i class="bi bi-file-earmark-pdf me-2 text-danger"></i>{{ __('Automated PDF') }}</a></li>
                @endcan
                <li><hr class="dropdown-divider"></li>
                @can('view-finance')
                <li><a class="dropdown-item text-primary" href="#" id="notification-bulk-finance-btn"><i class="bi bi-cash-stack me-2"></i>{{ __('การเงิน (Finance)') }}</a></li>
                @endcan
                {{-- Cancel the ticked employees' alerts in the open tab (not shown on Cancelled Items / employer documents). --}}
                <li class="notification-bulk-cancel-item"><hr class="dropdown-divider"></li>
                <li class="notification-bulk-cancel-item"><a class="dropdown-item text-danger" href="#" id="notification-bulk-cancel-btn"><i class="bi bi-x-circle me-2"></i>{{ __('Cancel notifications of the selected') }}</a></li>
            </ul>
        </div>
        <button class="btn btn-sm btn-outline-danger" id="notification-clear-selection-btn">{{ __('Clear Selection') }}</button>
        <button class="btn btn-sm btn-info text-white" id="notification-view-selected-btn">
            <i class="bi bi-eye me-1"></i> {{ __('View Selected') }}
            <span class="badge bg-white text-info ms-1" id="notification-view-selected-count">0</span>
        </button>
        <div class="ms-auto text-muted small d-none d-md-block">
            <i class="bi bi-arrows-move me-1"></i> {{ __('Drag to Chat') }}
        </div>
    </div>

    <style>
        /* Custom Styles for Notification Tabs */
        #notificationTab {
            gap: 12px; /* Increased spacing between items */
            border-bottom: none; /* Remove standard tab underline */
            padding-bottom: 5px;
        }

        #notificationTab .nav-link {
            transition: all 0.2s ease-in-out;
            border: 3px solid transparent; /* Reserve space for border to prevent layout shift */
            opacity: 0.9;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        #notificationTab .nav-link:hover {
            transform: translateY(-2px);
            opacity: 1;
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
            z-index: 5;
        }

        #notificationTab .nav-link.active {
            transform: scale(1.05); /* Slight expansion */
            border: 3px solid #FFD700 !important; /* Gold highlight border */
            box-shadow: 0 6px 12px rgba(0,0,0,0.25);
            z-index: 10;
            opacity: 1;
            font-weight: bold;
        }
    </style>

    <div class="mb-3">
        <ul class="nav nav-pills flex-wrap" id="notificationTab" role="tablist">
            @foreach($tabs as $type => $title)
                @php
                    $count = $counts[$type]['total'] ?? 0;
                    $hasNotifications = $count > 0;
                    $bgColor = $hasNotifications ? '#dc3545' : '#198754'; // Danger Red or Success Green
                @endphp
                <li class="nav-item" role="presentation">
                    {{-- Note: $title here typically comes from Controller/Config. I should translate it if possible or check if it's a key --}}
                    {{-- Assuming $title might be a key or raw string. Let's try to translate it if it matches a key, or output as is --}}
                    <button class="nav-link {{ $loop->first ? 'active' : '' }} text-white"
                            style="background-color: {{ $bgColor }} !important;"
                            id="{{ $type }}-tab" data-bs-toggle="tab" data-bs-target="#{{ $type }}-pane" type="button">
                         {{ __($title) }}
                         @if($hasNotifications)
                            <span class="badge bg-white text-danger rounded-pill ms-1">{{ $count }}</span>
                         @endif
                    </button>
                </li>
            @endforeach
            <li class="nav-item" role="presentation">
                @php
                    $cancelledCount = $counts['cancelled'] ?? 0;
                    $hasCancelled = $cancelledCount > 0;
                    $cancelledBgColor = $hasCancelled ? '#dc3545' : '#198754';
                @endphp
                <button class="nav-link text-white"
                        style="background-color: {{ $cancelledBgColor }} !important;"
                        id="cancelled-tab" data-bs-toggle="tab" data-bs-target="#cancelled-pane" type="button">
                    {{ __('Cancelled Items') }}
                    @if($hasCancelled)
                        <span class="badge bg-white text-danger rounded-pill ms-1">{{ $cancelledCount }}</span>
                    @endif
                </button>
            </li>
        </ul>
    </div>

    <div class="tab-content pt-4" id="notificationTabContent">
        @foreach($notificationsData as $type => $notifications)
            <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="{{ $type }}-pane" role="tabpanel">

                {{-- NEW: Gender Count Display & Export Button --}}
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-3 gap-2">
                    @if(isset($counts[$type]['total']))
                    <div class="text-muted">
                        <strong>{{ __('Total') }}:</strong> <span class="notif-count-total">{{ $counts[$type]['total'] }}</span> {{ __('persons') }}
                        ({{ __('Male') }}: <span class="notif-count-male">{{ $counts[$type]['male'] }}</span> {{ __('persons') }}, {{ __('Female') }}: <span class="notif-count-female">{{ $counts[$type]['female'] }}</span> {{ __('persons') }})
                    </div>
                    @else
                    <div></div>
                    @endif

                    <div>
                        <a href="{{ route('notifications.export', array_merge(request()->query(), ['export_type' => $type])) }}" class="btn btn-success btn-sm">
                            <i class="bi bi-download"></i> {{ __('Export Data') }} ({{ __($tabs[$type] ?? 'Cancelled Items') }})
                        </a>
                    </div>
                </div>

                @if($type === 'work_permit_mou')
                    @if($currentView == 'table')
                        @include('notifications._work_permit_mou_table', ['notifications' => $notifications])
                    @else
                        @include('notifications._work_permit_mou_pane', ['notifications' => $notifications])
                    @endif
                @elseif($type === 'employer_document_expiry')
                     {{-- Custom View for Employer Document Expiry --}}
                     @if($currentView == 'table')
                         <div class="table-responsive">
                            <table class="table table-hover table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th style="width: 1%;"><input class="form-check-input" type="checkbox" id="select-all-checkbox-notifications-employer"></th>
                                        <th style="width: 1%;">#</th>
                                        <th style="width: 1%;"></th>
                                        <th>{{ __('Employee Name') }} / {{ __('Document') }}</th>
                                        <th>{{ __('Nationality') }}</th>
                                        <th>{{ __('Employer') }}</th>
                                        <th>{{ __('Expiry Date') }}</th>
                                        <th>{{ __('Status / Days Remaining') }}</th>
                                        <th class="text-center">{{ __('Manage') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($notifications as $notification)
                                        @php
                                            $itemNumber = $loop->iteration + ($notifications->perPage() * ($notifications->currentPage() - 1));
                                        @endphp
                                        @include('notifications._notification_table_row', ['notification' => $notification, 'itemNumber' => $itemNumber])
                                    @empty
                                        <tr><td colspan="9" class="text-center text-muted py-4">{{ __('No data found') }}</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                         </div>
                     @else
                        {{-- Reusing Card View logic but might need tweaking if it expects Employee data --}}
                        <div class="emp-tile-grid">
                        @forelse($notifications as $notification)
                            @php
                                $itemNumber = $loop->iteration + ($notifications->perPage() * ($notifications->currentPage() - 1));
                            @endphp
                            @include('notifications._notification_item', ['notification' => $notification, 'itemNumber' => $itemNumber])
                        @empty
                            <p class="text-center text-muted py-4">{{ __('No data found') }}</p>
                        @endforelse
                        </div>
                     @endif
                     <div class="mt-4">
                        @if($notifications->hasPages())
                            {{ $notifications->links() }}
                        @endif
                    </div>

                @else
                    {{-- Standard rendering for all other tabs --}}
                    @if($currentView == 'table')
                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th style="width: 1%;"><input class="form-check-input" type="checkbox" id="select-all-checkbox-notifications-std"></th>
                                        <th style="width: 1%;">#</th>
                                        <th style="width: 1%;"></th>
                                        <th>{{ __('Employee Name') }}</th>
                                        <th>{{ __('Nationality') }}</th>
                                        <th>{{ __('Employer') }}</th>
                                        <th>{{ __('Expiry Date') }}</th>
                                        <th>{{ __('Status / Days Remaining') }}</th>
                                        <th class="text-center">{{ __('Manage') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($notifications as $notification)
                                        @php
                                            $itemNumber = $loop->iteration + ($notifications->perPage() * ($notifications->currentPage() - 1));
                                        @endphp
                                        @include('notifications._notification_table_row', ['notification' => $notification, 'itemNumber' => $itemNumber])
                                    @empty
                                        <tr><td colspan="9" class="text-center text-muted py-4">{{ __('No data found') }}</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else {{-- Card View: tiles like the Employees menu (partials/_employee_tiles) --}}
                        <div class="emp-tile-grid">
                        @forelse($notifications as $notification)
                            @php
                                $itemNumber = $loop->iteration + ($notifications->perPage() * ($notifications->currentPage() - 1));
                            @endphp
                            @include('notifications._notification_item', ['notification' => $notification, 'itemNumber' => $itemNumber])
                        @empty
                            <p class="text-center text-muted py-4">{{ __('No data found') }}</p>
                        @endforelse
                        </div>
                    @endif

                    <div class="mt-4">
                        @if($notifications->hasPages())
                            {{ $notifications->links() }}
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
{{-- Already on every page for users who can edit employees (layouts/app.blade.php) —
     only include our own copy when that's not the case, so the IDs are never duplicated. --}}
@unless(auth()->user()->can('edit-employees'))
    @include('employees.modals.advanced_export')
@endunless
@include('employees.modals.select_target_employer_modal')
@if(\App\Facades\SuperAdmin::isVisible('employees'))
    <x-edit-employee-modal />
    <x-cropper-modal />
    @include('employees.partials._edit_scripts')
@endif
@endsection

@push('scripts')
<script>
    // Cancel without reloading the page (2026-11-27): the item slides out of its
    // tab and appears at the top of "Cancelled Items" (newest cancelled first, as
    // that tab is sorted), and the counts follow. The confirm popup and its form
    // live in the layout (#cancelNotificationModal / #cancel-form).
    (function () {
        const modalEl = document.getElementById('cancelNotificationModal');
        const form = document.getElementById('cancel-form');
        const cancelledPane = document.getElementById('cancelled-pane');
        if (!modalEl || !form || !cancelledPane) return;
        const VIEW = @json($currentView ?? 'card');
        let opener = null;
        modalEl.addEventListener('show.bs.modal', e => { opener = e.relatedTarget || null; });

        const num = el => parseInt((el && el.textContent || '0').replace(/[^\d-]/g, ''), 10) || 0;
        function setTabCount(tabBtn, n) {
            if (!tabBtn) return;
            let badge = tabBtn.querySelector('.badge');
            if (n > 0 && !badge) {
                badge = document.createElement('span');
                badge.className = 'badge bg-white text-danger rounded-pill ms-1';
                tabBtn.appendChild(badge);
            }
            if (badge) { if (n > 0) badge.textContent = n; else badge.remove(); }
            // red while something is listed, green when the tab is empty (as on load)
            tabBtn.style.setProperty('background-color', n > 0 ? '#dc3545' : '#198754', 'important');
        }
        function addOne(el, delta) { if (el) el.textContent = Math.max(0, num(el) + delta); }

        form.addEventListener('submit', function (e) {
            const item = opener && opener.closest('[id^="notification-item-"], tr[id^="notification-row-"]');
            if (!item) return; // not opened from an item on this page — normal submit
            e.preventDefault();
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;

            fetch(form.action + (form.action.includes('?') ? '&' : '?') + 'view=' + encodeURIComponent(VIEW), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
                credentials: 'same-origin',
            })
            .then(r => r.json().catch(() => ({})).then(d => { if (!r.ok || !d.success) throw new Error(d.message || ('HTTP ' + r.status)); return d; }))
            .then(data => {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                const pane = item.closest('.tab-pane');
                const type = pane ? pane.id.replace(/-pane$/, '') : null;

                // counts of the tab it leaves
                if (pane && type !== 'cancelled') {
                    const tabBtn = document.getElementById(type + '-tab');
                    const badge = tabBtn && tabBtn.querySelector('.badge');
                    setTabCount(tabBtn, Math.max(0, num(badge) - 1));
                    addOne(pane.querySelector('.notif-count-total'), -1);
                    if (data.gender) addOne(pane.querySelector('.notif-count-' + data.gender), -1);
                    const section = item.tagName === 'TR'
                        ? item.closest('tbody') && item.closest('tbody').previousElementSibling
                        : item.closest('.col-lg-6');
                    addOne(section && section.querySelector('.notif-sub-count'), -1);
                }

                // slide it out
                item.style.transition = 'opacity .25s ease, transform .25s ease';
                item.style.opacity = '0';
                item.style.transform = 'translateX(40px)';
                setTimeout(() => item.remove(), 260);

                // …and into "Cancelled Items", at the top
                const tmp = document.createElement(VIEW === 'table' ? 'tbody' : 'div');
                tmp.innerHTML = data.html.trim();
                const moved = tmp.firstElementChild;
                if (moved) {
                    const list = VIEW === 'table' ? cancelledPane.querySelector('tbody') : cancelledPane.querySelector('.emp-tile-grid');
                    if (list) {
                        list.querySelectorAll(':scope > p.text-muted, :scope > tr > td[colspan]').forEach(n => (n.closest('tr') || n).remove()); // "No data found"
                        list.prepend(moved);
                        moved.style.transition = 'background-color 1.5s ease';
                        moved.style.backgroundColor = 'rgba(255, 193, 7, .25)';
                        setTimeout(() => { moved.style.backgroundColor = ''; }, 1600);
                    }
                }
                const cTab = document.getElementById('cancelled-tab');
                setTabCount(cTab, num(cTab && cTab.querySelector('.badge')) + 1);

                if (typeof window.appToast === 'function') window.appToast(data.message, 'success');
                else if (typeof showToast === 'function') showToast(data.message, 'success');
            })
            .catch(err => {
                if (typeof window.appAlert === 'function') window.appAlert(err.message, { icon: 'error' });
                else if (typeof showToast === 'function') showToast(err.message, 'danger');
            })
            .finally(() => { if (submitBtn) submitBtn.disabled = false; });
        });
    })();

    // Cancel several at once (2026-12-08): the ticked employees' alerts in the open
    // tab. The selection is program-wide (employee ids), so the server only cancels
    // this tab's alerts and skips anyone without one here; then the page reloads
    // on the same tab with the counts recalculated.
    (function () {
        const btn = document.getElementById('notification-bulk-cancel-btn');
        if (!btn) return;
        const NOT_HERE = ['cancelled', 'employer_document_expiry'];
        const activeType = () => {
            const pane = document.querySelector('.tab-content .tab-pane.active');
            return pane ? pane.id.replace(/-pane$/, '') : null;
        };
        function syncVisibility() {
            const hide = NOT_HERE.includes(activeType());
            document.querySelectorAll('.notification-bulk-cancel-item').forEach(li => li.classList.toggle('d-none', hide));
        }
        document.querySelectorAll('#notificationTab [data-bs-toggle="tab"]').forEach(t => t.addEventListener('shown.bs.tab', syncVisibility));
        document.addEventListener('DOMContentLoaded', syncVisibility);
        syncVisibility();

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const type = activeType();
            const ids = window.getGlobalSelectedIds ? window.getGlobalSelectedIds()
                : Array.from(document.querySelectorAll('.tab-pane.active .bulk-action-checkbox:checked')).map(cb => cb.value);
            if (!type || NOT_HERE.includes(type) || ids.length === 0) return;
            const tabBtn = document.getElementById(type + '-tab');
            let tabName = type;
            if (tabBtn) { const c = tabBtn.cloneNode(true); c.querySelectorAll('.badge').forEach(b => b.remove()); tabName = c.textContent.trim(); }
            const msg = @json(__('Cancel the ":tab" notifications of the :count selected employee(s)? Employees without a notification in this tab are skipped.'))
                .replace(':tab', tabName).replace(':count', ids.length);
            window.appConfirm(msg, { danger: true, title: @json(__('Confirm Cancel')), confirmText: @json(__('Cancel notifications of the selected')), cancelText: @json(__('Close')) }).then(function (ok) {
                if (!ok) return;
                const body = new FormData();
                body.append('_token', document.querySelector('meta[name="csrf-token"]').content);
                body.append('type', type);
                ids.forEach(id => body.append('employee_ids[]', id));
                fetch(@json(route('notifications.bulk-cancel')), {
                    method: 'POST', body, credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                })
                .then(r => r.json().catch(() => ({})).then(d => { if (!r.ok || !d.success) throw new Error(d.message || ('HTTP ' + r.status)); return d; }))
                .then(function (data) {
                    if (window.clearGlobalSelection) window.clearGlobalSelection();
                    try { sessionStorage.setItem('notifBulkCancelMsg', data.message); } catch (err) {}
                    const url = new URL(window.location.href);
                    url.searchParams.set('active_tab', type);
                    window.location.href = url.toString();
                })
                .catch(err => window.appAlert(err.message, { icon: 'error' }));
            });
        });

        // message after the reload
        document.addEventListener('DOMContentLoaded', function () {
            let m = null;
            try { m = sessionStorage.getItem('notifBulkCancelMsg'); sessionStorage.removeItem('notifBulkCancelMsg'); } catch (err) {}
            if (m && window.appToast) window.appToast(m, 'success');
        });
    })();

    // Edit Employee button on notification cards/rows: open the shared edit
    // modal, then reload so the card shows the saved dates/status.
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-notification-edit-employee');
        if (!btn || typeof window.openEditEmployeeModal !== 'function') return;
        e.preventDefault();
        window.openEditEmployeeModal(btn.dataset.editEmployeeId);
    });
    window.addEventListener('employee-saved', function () {
        // Edited from the combined appointment calendar: keep it open and
        // reload once it is closed, so the cards here still show the saved data.
        const cal = document.getElementById('appointmentReminderModal');
        if (window.__apptEditFromCalendar && cal) {
            cal.addEventListener('hidden.bs.modal', function () { window.location.reload(); }, { once: true });
            return;
        }
        setTimeout(function () { window.location.reload(); }, 800);
    });

    document.addEventListener('DOMContentLoaded', function () {
        // Advanced Edit
        const bulkEditBtn = document.getElementById('notification-bulk-advanced-edit-btn');
        if (bulkEditBtn) {
            bulkEditBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;
                const selected = window.getGlobalSelectedIds();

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

        // Send Data
        const bulkSendDataBtn = document.getElementById('notification-bulk-send-data-btn');
        if (bulkSendDataBtn) {
            bulkSendDataBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;

                const checkboxes = window.getSelectedEmployeeCheckboxes();
                const selected = Array.from(checkboxes).map(cb => cb.value);

                if (selected.length === 0) {
                    showToast('{{ __('Please select employees first.') }}', 'danger');
                    return;
                }

                // Check for multiple employers not implemented here as data attributes might vary
                // For simplicity assuming notification lists usually have mixed employers, so we just pass IDs.
                // However, the original code checked for single employer.
                // We'll skip strict employer check here for now or assume user knows, or the modal handles it.
                // But let's try to be consistent if possible. Notification items might not have employer-id attr on checkbox easily.

                window.pendingTicketEmployeeIds = selected;
                const modalEl = document.getElementById('selectTargetEmployerModal');
                const modal = new bootstrap.Modal(modalEl);
                modal.show();
            });
        }

        const bulkFinanceBtn = document.getElementById('notification-bulk-finance-btn');
        if (bulkFinanceBtn) {
            bulkFinanceBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;

                const checkboxes = window.getSelectedEmployeeCheckboxes();
                const selected = Array.from(checkboxes).map(cb => cb.value);

                if (selected.length === 0) {
                    showToast('{{ __('Please select employees first.') }}', 'danger');
                    return;
                }

                if (typeof window.FinancialSecurity !== 'undefined') {
                    window.FinancialSecurity.checkAndRun(function() {
                        const form = document.createElement('form');
                        form.method = 'GET';
                        form.action = '{{ route("finance.create") }}';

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

        const bulkSendProductionBtn = document.getElementById('notification-bulk-send-production-btn');
        if (bulkSendProductionBtn) {
            bulkSendProductionBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;

                const checkboxes = window.getSelectedEmployeeCheckboxes();
                const selected = Array.from(checkboxes).map(cb => cb.value);

                if (selected.length === 0) {
                    showToast('{{ __('Please select employees first.') }}', 'danger');
                    return;
                }

                // Production requires a single employer logic usually, but here we might just pass IDs and let the Create page handle it.
                // Or warn if mixed. Assuming standard flow:

                const idsJson = encodeURIComponent(JSON.stringify(selected));
                // We don't easily have employer ID here unless we query DOM.
                // Production Create auto-detects from first employee if employer_id is missing.

                let url = '{{ route("production.create") }}?employee_ids_json=' + idsJson;
                window.location.href = url;
            });
        }

        // Handle Automated PDF
        const bulkGeneratePdfBtn = document.getElementById('notification-bulk-generate-pdf-btn');
        if (bulkGeneratePdfBtn) {
            bulkGeneratePdfBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;

                const selected = window.getGlobalSelectedIds();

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

        const notificationExportBtn = document.getElementById('notification-bulk-advanced-export-btn');
        const container = document.querySelector('.tab-content'); // Defined once here at top level scope if needed, but safer in specific functions

        if (notificationExportBtn) {
            notificationExportBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;

                const selected = window.getGlobalSelectedIds();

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

        const tabs = document.querySelectorAll('#notificationTab .nav-link');
        const activeTabInput = document.getElementById('active_tab_input');

        tabs.forEach(tab => {
            tab.addEventListener('show.bs.tab', function (event) {
                // Get the pane ID from the tab's data-bs-target and remove '-pane'
                const paneId = event.target.getAttribute('data-bs-target').replace('#', '').replace('-pane', '');
                if (activeTabInput) {
                    activeTabInput.value = paneId;
                }
            });
        });

        // On page load, if an active_tab is in the URL, click it.
        const currentActiveTab = '{{ request('active_tab', 'ninety_day_report') }}';
        const tabToActivate = document.getElementById(currentActiveTab + '-tab');
        if (tabToActivate) {
            new bootstrap.Tab(tabToActivate).show();
        }

        // --- Bulk Action Script ---
        const actionBar = document.getElementById('bulk-action-bar-notifications');
        const selectAllCheckbox = document.getElementById('select-all-checkbox-notifications');
        const selectAllCheckboxStd = document.getElementById('select-all-checkbox-notifications-std');
        const selectAllCheckboxEmployer = document.getElementById('select-all-checkbox-notifications-employer');
        const selectAllCheckboxMOU1 = document.getElementById('select-all-checkbox-notifications-mou1');
        const selectAllCheckboxMOU2 = document.getElementById('select-all-checkbox-notifications-mou2');
        const selectedCountSpan = document.getElementById('selected-count-notifications');
        const viewSelectedCountBadge = document.getElementById('notification-view-selected-count');
        const actionButton = document.getElementById('notificationBulkActionBtn');
        const downloadBtn = document.getElementById('notification-bulk-download-btn');
        const clearSelectionBtn = document.getElementById('notification-clear-selection-btn');
        const viewSelectedBtn = document.getElementById('notification-view-selected-btn');

        // Clear Selection button
        if (clearSelectionBtn) {
            clearSelectionBtn.addEventListener('click', function() {
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;
                if (window.clearGlobalSelection) window.clearGlobalSelection();
                else activePane.querySelectorAll('.bulk-action-checkbox:checked').forEach(cb => cb.checked = false);
                updateActionBar();
            });
        }

        // View Selected button
        if (viewSelectedBtn) {
            viewSelectedBtn.addEventListener('click', function() {
                if (window.openViewSelectedModal) window.openViewSelectedModal();
            });
        }

        function updateActionBar() {
            const activePane = document.querySelector('.tab-content .tab-pane.active');
            if (!activePane) return;

            const itemCheckboxes = activePane.querySelectorAll('.bulk-action-checkbox');
            const visibleChecked = activePane.querySelectorAll('.bulk-action-checkbox:checked').length;
            // The selection is remembered across pages, refreshes and tabs until
            // "Clear Selection" (layouts/_app_scripts, sessionStorage) — count it all.
            const count = window.getGlobalSelectedIds ? window.getGlobalSelectedIds().length : visibleChecked;

            if (count > 0) {
                actionBar.style.display = 'flex';
                selectedCountSpan.textContent = count;
                if (viewSelectedCountBadge) viewSelectedCountBadge.textContent = count;
                actionButton.disabled = false;
            } else {
                actionBar.style.display = 'none';
                selectedCountSpan.textContent = 0;
                if (viewSelectedCountBadge) viewSelectedCountBadge.textContent = 0;
                actionButton.disabled = true;
            }

            // Select All checkbox state
            const allChecked = itemCheckboxes.length > 0 && visibleChecked === itemCheckboxes.length;
            const someChecked = visibleChecked > 0 && !allChecked;
            if (selectAllCheckbox) {
                selectAllCheckbox.checked = allChecked;
                selectAllCheckbox.indeterminate = someChecked;
            }
            if (selectAllCheckboxStd) {
                selectAllCheckboxStd.checked = allChecked;
                selectAllCheckboxStd.indeterminate = someChecked;
            }
            if (selectAllCheckboxEmployer) {
                selectAllCheckboxEmployer.checked = allChecked;
                selectAllCheckboxEmployer.indeterminate = someChecked;
            }
        }

        // Tick / untick boxes the way a click would (change event), so the
        // program-wide selection (layouts/_app_scripts) records them.
        function setBoxes(boxes, checked) {
            boxes.forEach(cb => {
                if (cb.disabled || cb.checked === checked) return;
                cb.checked = checked;
                cb.dispatchEvent(new Event('change', { bubbles: true }));
            });
            updateActionBar();
        }

        // Use the previously defined 'container' if available or query it
        const tabContentContainer = document.querySelector('.tab-content');
        if (tabContentContainer) {
            tabContentContainer.addEventListener('change', function(e) {
                if (e.target.classList.contains('bulk-action-checkbox')) {
                    setTimeout(updateActionBar, 0);
                }
            });
        }

        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;
                const itemCheckboxes = activePane.querySelectorAll('.bulk-action-checkbox');
                setBoxes(itemCheckboxes, this.checked);
            });
        }

        // Function to handle section-specific select all (for MOU table)
        function handleSectionSelectAll(triggerCheckbox) {
             const thead = triggerCheckbox.closest('thead');
             if(!thead) return;
             const tbody = thead.nextElementSibling;
             if(tbody && tbody.tagName === 'TBODY') {
                 const checkboxes = tbody.querySelectorAll('.bulk-action-checkbox');
                 setBoxes(checkboxes, triggerCheckbox.checked);
             }
        }

        if (selectAllCheckboxMOU1) {
            selectAllCheckboxMOU1.addEventListener('change', function() {
                handleSectionSelectAll(this);
            });
        }

        if (selectAllCheckboxMOU2) {
            selectAllCheckboxMOU2.addEventListener('change', function() {
                handleSectionSelectAll(this);
            });
        }

        if (selectAllCheckboxStd) {
            selectAllCheckboxStd.addEventListener('change', function() {
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;
                const itemCheckboxes = activePane.querySelectorAll('.bulk-action-checkbox');
                setBoxes(itemCheckboxes, this.checked);
            });
        }

        if (selectAllCheckboxEmployer) {
            selectAllCheckboxEmployer.addEventListener('change', function() {
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;
                const itemCheckboxes = activePane.querySelectorAll('.bulk-action-checkbox');
                setBoxes(itemCheckboxes, this.checked);
            });
        }

        // Download Handler
        if (downloadBtn) {
             downloadBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const activePane = document.querySelector('.tab-content .tab-pane.active');
                if (!activePane) return;

                const selected = window.getGlobalSelectedIds();
                if (selected.length === 0) return;

                if (window.openBulkDownloadModal) {
                    window.openBulkDownloadModal(selected);
                } else {
                    alert('{{ __('Download function not ready.') }}');
                }
            });
        }

        // Listen for tab changes to reset the selection
        document.querySelectorAll('button[data-bs-toggle="tab"]').forEach(tab => {
            tab.addEventListener('shown.bs.tab', function() {
                if(selectAllCheckbox) selectAllCheckbox.checked = false;
                if(selectAllCheckboxStd) selectAllCheckboxStd.checked = false;
                if(selectAllCheckboxEmployer) selectAllCheckboxEmployer.checked = false;
                if(selectAllCheckboxMOU1) selectAllCheckboxMOU1.checked = false;
                if(selectAllCheckboxMOU2) selectAllCheckboxMOU2.checked = false;
                updateActionBar();
            });
        });

        // Initial check in case of page reload with an active tab
        // Use a small timeout to ensure tab activation script has run
        setTimeout(updateActionBar, 100);

        // Highlight Notification
        const highlightId = "{{ request('highlight') }}";
        if (highlightId) {
            // Check for card view item
            let target = document.getElementById(`notification-item-${highlightId}`);
            // If not found, check for table row
            if (!target) {
                target = document.getElementById(`notification-row-${highlightId}`);
            }

            if (target) {
                setTimeout(() => {
                    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    target.classList.add('highlight-pulse');
                    // Define keyframes if not exists or rely on class
                    // We'll add inline style for the pulse or use standard class if available.
                    // Let's add a temporary style block for this page if global style is missing
                    target.style.transition = 'box-shadow 0.5s ease-in-out';
                    target.style.boxShadow = '0 0 15px rgba(249, 115, 22, 0.8)';
                    target.style.border = '2px solid #F97316';

                    setTimeout(() => {
                        target.style.boxShadow = '';
                        // Keep border to show selection? Or remove it?
                        // User usually likes persistent highlight until clicked elsewhere
                    }, 5000);
                }, 500);
            }
        }
    });
</script>
@endpush
