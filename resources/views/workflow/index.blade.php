@extends('layouts.app')

@section('title', 'Workflow Dashboard')

@section('content')
@include('partials._job_cards_style')
<x-help-button manual="workflow" title="{{ __('Workflow') }}" />
@php
    $user = auth()->user();
    $isEmployer = $user->hasRole('employer');
    $canManage = $user->can('manage-own-workflow');
    // Read Only if Employer AND cannot manage
    $isReadOnly = $isEmployer && !$canManage;
@endphp
<style>
    .cursor-pointer { cursor: pointer; }
    .grayscale-mode { filter: grayscale(100%); opacity: 0.8; }
    /* Replicate Registration Stats Styling */
    .stat-badge { width: 24px; height: 24px; font-size: 0.75rem; }
    .custom-scrollbar::-webkit-scrollbar { height: 6px; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background-color: #cbd5e1; border-radius: 3px; }

    /* CSS Counters for persistent slot numbering */
    #workflowAccordion {
        counter-reset: employer-counter;
    }
    .production-order-card-container:not(.d-none) {
        counter-increment: employer-counter;
    }
    .employer-sequence-number::before {
        content: counter(employer-counter);
    }
    .employer-sequence-number {
        position: absolute;
        top: 8px;
        right: 12px;
        font-size: 1.1rem;
        font-weight: bold;
        color: #adb5bd;
        z-index: 1;
    }

    /* CSS Counters for Employees (Per Employer) */
    .order-content-wrapper {
        counter-reset: employee-counter;
    }
    .item-card-wrapper:not(.d-none):not(.hide-cancelled) {
        counter-increment: employee-counter;
    }
    .employee-card-wrapper:not(.d-none):not(.hide-cancelled) {
        counter-increment: employee-counter;
    }
    .item-sequence-number::before,
    .employee-sequence-number::before {
        content: counter(employee-counter);
    }
    .item-sequence-number,
    .employee-sequence-number {
        position: absolute;
        top: 4px;
        right: 8px;
        font-size: 0.8rem;
        font-weight: bold;
        color: #adb5bd;
        z-index: 1;
    }
    /* Mobile/Tablet optimizations */
    @media (max-width: 1024px) {
        .item-card-wrapper .card-body { padding: 0.5rem !important; padding-top: 0.75rem !important; }
        .item-card-wrapper .card-body > .d-flex { flex-direction: column !important; }
        .item-card-wrapper .item-info-section { flex-direction: column !important; align-items: center !important; text-align: center; width: 100% !important; }
        .item-card-wrapper .item-info-section > .d-flex.align-items-center.gap-3,
        .item-card-wrapper .item-info-section [id^="info-container-"] { flex-direction: column !important; align-items: center !important; text-align: center; width: 100% !important; }
        .item-card-wrapper .item-info-section > .form-check:has(.employee-checkbox) { position: absolute; top: 28px; left: 8px; z-index: 2; }
        .item-card-wrapper .position-absolute.bottom-0.end-0 { position: absolute !important; bottom: 8px !important; right: 8px !important; top: auto !important; left: auto !important; margin: 0 !important; }
        .item-card-wrapper [style*="min-width: 250px"],
        .item-card-wrapper [style*="min-width: 220px"] { min-width: unset !important; width: 100% !important; }
    }
    @media (max-width: 576px) {
        .item-card-wrapper .card-body { padding: 0.4rem !important; padding-top: 0.6rem !important; }
        .item-card-wrapper .fw-bold.text-dark { font-size: 0.85rem; }
        .item-card-wrapper .small { font-size: 0.7rem !important; }
    }

    .filter-active {
        transform: scale(1.05);
        border: 2px solid #3b82f6 !important;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        z-index: 10;
        transition: all 0.2s ease-in-out;
    }

    /* Visibility Toggle */
    .hide-cancelled .status-cancelled {
        display: none !important;
    }
    /* a cancelled / long-finished employee found by a person search stays visible, labelled */
    .hide-cancelled .status-cancelled.search-reveal { display: block !important; }
    .search-reveal-note { display: inline-flex; align-items: center; flex-wrap: wrap; gap: .25rem; margin: 0 0 .4rem .25rem; padding: .2rem .7rem; border-radius: 999px; font-size: .78rem; font-weight: 700; }
    .search-reveal-note.is-done { color: var(--bs-success-text-emphasis); background: var(--bs-success-bg-subtle); border: 1px solid var(--bs-success-border-subtle); }
    .search-reveal-note.is-other-card { color: var(--bs-primary-text-emphasis); background: var(--bs-primary-bg-subtle); border: 1px solid var(--bs-primary-border-subtle); }
    .search-reveal-note.is-cancelled { color: var(--bs-secondary-text-emphasis); background: var(--bs-secondary-bg-subtle); border: 1px solid var(--bs-secondary-border-subtle); }
</style>

<div class="container-fluid py-4">
    {{-- Scoreboard (Detailed Registration Style) --}}
    <div class="row row-cols-1 row-cols-md-3 row-cols-xl-6 g-3 mb-4">
        {{-- Total Employees --}}
        <div class="col">
            <div class="card text-white h-100 shadow-sm border-0 cursor-pointer" onclick="window.location.href = window.location.pathname + '?tab={{ $activeTab->slug ?? '' }}';" style="background-color: #FBBF24;">
                <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                    <h1 class="display-4 fw-bold mb-0" id="stats-total-employees">{{ $stats['total_employees'] ?? 0 }}</h1>
                    <p class="fs-5 fw-light mb-0">{{ __('Total Employees') }}</p>
                </div>
            </div>
        </div>

        {{-- Not Started --}}
        <div class="col">
            <div class="card text-white h-100 shadow-sm border-0 cursor-pointer filter-card" id="filter-not-started" onclick="toggleFilter('not_started')" style="background-color: #EF4444;">
                <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                    <h1 class="display-4 fw-bold mb-0">{{ $stats['not_started'] ?? 0 }}</h1>
                    <p class="fs-5 fw-light mb-0">{{ __('Not Started') }}</p>
                </div>
            </div>
        </div>

        {{-- Cancelled --}}
        <div class="col">
            <div class="card text-white h-100 shadow-sm border-0 cursor-pointer filter-card" id="filter-cancelled" onclick="toggleFilter('cancelled')" style="background-color: #6B7280;">
                <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                    <h1 class="display-4 fw-bold mb-0">{{ $stats['cancelled'] ?? 0 }}</h1>
                    <p class="fs-5 fw-light mb-0">{{ __('Cancelled') }}</p>
                </div>
            </div>
        </div>

        {{-- Completed --}}
        <div class="col">
            <div class="card text-white h-100 shadow-sm border-0 cursor-pointer filter-card" id="filter-completed" onclick="toggleFilter('completed')" style="background-color: #10B981;">
                <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                    <h1 class="display-4 fw-bold mb-0">{{ $stats['completed'] ?? 0 }}</h1>
                    <p class="fs-5 fw-light mb-0">{{ __('Completed') }}</p>
                </div>
            </div>
        </div>

        {{-- Total Projects --}}
        <div class="col">
            <div class="card text-white h-100 shadow-sm border-0 bg-primary bg-gradient">
                <div class="card-body text-center d-flex flex-column justify-content-center py-4">
                    <h1 class="display-4 fw-bold mb-0" id="stats-total-projects">{{ $stats['total_projects'] ?? 0 }}</h1>
                    <p class="fs-5 fw-light mb-0">{{ __('Active Projects') }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Global Workflow Progress --}}
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="card-title fw-bold text-secondary mb-0">
                    <i class="bi bi-bar-chart-fill me-2"></i>{{ __('Workflow Progress (Global)') }} - {{ $activeTab->name ?? 'Overview' }}
                </h5>
                @if(isset($activeTab) && !$isReadOnly)
                    <div class="d-flex gap-2">
                        @if(request('hide_cancelled', '1') === '0')
                            <button class="btn btn-secondary btn-sm" id="btn-global-toggle-cancelled" onclick="toggleGlobalCancelled()">
                                <i class="bi bi-eye-fill me-1"></i> {{ __('Hide Cancelled') }}
                            </button>
                        @else
                            <button class="btn btn-outline-secondary btn-sm" id="btn-global-toggle-cancelled" onclick="toggleGlobalCancelled()">
                                <i class="bi bi-eye-slash-fill me-1"></i> {{ __('Hide Cancelled') }}
                            </button>
                        @endif
                        <button class="btn btn-outline-warning btn-sm" data-bs-toggle="modal" data-bs-target="#notificationSettingsModal">
                            <i class="bi bi-bell-fill me-1"></i> {{ __('Notify Settings') }}
                        </button>
                        <button class="btn btn-outline-info btn-sm" data-bs-toggle="modal" data-bs-target="#workflowAutoSettingsModal">
                            <i class="bi bi-robot me-1"></i> {{ __('Auto MOU Settings') }}
                        </button>
                        <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#manageStepsModal">
                            <i class="bi bi-gear-fill me-1"></i> {{ __('Steps') }}
                        </button>
                    </div>
                @endif
            </div>

            <div class="d-flex gap-2 flex-wrap justify-content-start align-items-center">
                @foreach($steps as $step)
                    @php
                        $count = $stats['step_stats'][$step->id] ?? 0;
                        $bgClass = $count > 0 ? "bg-success" : "bg-secondary bg-opacity-50 text-white";
                    @endphp
                    <div class="d-inline-flex align-items-center bg-white border rounded-pill py-2 px-3 shadow-sm gap-2 cursor-pointer filter-pill"
                         id="filter-step-{{ $step->id }}"
                         onclick="toggleFilter('{{ $step->id }}')">
                        <span class="badge rounded-circle {{ $bgClass }} shadow-sm d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                            {{ $count }}
                        </span>
                        <span class="fw-bold text-dark fs-6">{{ $step->name }}</span>
                    </div>
                @endforeach
                @if($steps->isEmpty())
                    <p class="text-muted small mb-0">{{ __('No steps configured.') }}</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Search & Actions (Moved Above Filter) --}}
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-center gap-3 mb-4">
        {{-- Search Bar --}}
        <form action="{{ route('workflow.index') }}" method="GET" class="d-flex flex-grow-1 justify-content-center w-100 gap-2 flex-wrap">
            @if(isset($activeTab))
                <input type="hidden" name="tab" value="{{ $activeTab->slug }}">
            @endif
            <x-live-search-filter
                pick-field="employee_pick_id,job_owner_pick_id"
                endpoint="{{ route('workflow.preview_search', ['tab' => $activeTab->slug ?? null]) }}"
                name="employer_filter_name"
                id-target="employer_filter_id"
                id-value="{{ request('employer_filter_id') }}"
                placeholder="{{ __('Search employee, employer or job owner (name, ID, passport...)') }}"
                value="{{ request('employer_filter_name') }}"
                class="form-control form-control-lg bg-white shadow-sm"
                style="max-width: 340px;"
            />
            <div class="input-group input-group-lg" style="max-width: 500px;">
                <span class="input-group-text bg-white border-end-0 shadow-sm"><i class="bi bi-search text-muted"></i></span>
                <x-live-search-filter
                    endpoint="{{ route('workflow.preview_search', ['tab' => $activeTab->slug ?? null]) }}"
                    name="search"
                    placeholder="{{ request('employer_filter_id') ? __('Search within this employer...') : (request('employer_filter_name') ? __('Narrow these results (employee, employer, job owner...)') : __('Pick an employer above to narrow further')) }}"
                    value="{{ request('search') }}"
                    class="form-control bg-white border-start-0 shadow-sm"
                    :disabled="!request('employer_filter_id') && !request('employer_filter_name')"
                />
                <button class="btn btn-primary shadow-sm" type="submit">{{ __('Search') }}</button>
                @if(request('search') || request('employer_filter_id'))
                    <a href="{{ route('workflow.index', ['tab' => $activeTab->slug ?? null]) }}" class="btn btn-outline-secondary shadow-sm bg-white">{{ __('Clear') }}</a>
                @endif
            </div>
        </form>

        {{-- Operator Filter --}}
        <div class="dropdown">
            <button class="btn btn-outline-secondary dropdown-toggle shadow-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-fill me-1"></i>
                {{ request('operator_filter') ? ($users->firstWhere('id', request('operator_filter'))->name ?? __('Operator')) : __('Operator') }}
            </button>
            <ul class="dropdown-menu" style="max-height: 300px; overflow-y: auto;">
                <li><a class="dropdown-item" href="{{ route('workflow.index', array_merge(request()->query(), ['operator_filter' => null])) }}">{{ __('All Operators') }}</a></li>
                <li><hr class="dropdown-divider"></li>
                @foreach($users as $user)
                    <li><a class="dropdown-item {{ request('operator_filter') == $user->id ? 'active' : '' }}" href="{{ route('workflow.index', array_merge(request()->query(), ['operator_filter' => $user->id])) }}">{{ $user->name }}</a></li>
                @endforeach
            </ul>
        </div>

        {{-- Actions --}}
        @if(!$isReadOnly)
        <div class="d-flex gap-2">
            <button class="btn btn-secondary shadow-sm" onclick="openTrashModal()">
                <i class="bi bi-trash-fill me-1"></i> {{ __('Trash') }}
            </button>
            {{-- Whole-card "finish" (see WorkflowController::finalizeOrder()) hides a
                 completed job from the normal view — this is the only way back to it,
                 same idea as Trash but for finished jobs instead of deleted ones. --}}
            @if(isset($activeTab) && $activeTab->allow_multiple_orders)
                @php
                    $completedToggleQuery = request()->except('view_completed');
                    if (!$showCompletedJobs) {
                        $completedToggleQuery['view_completed'] = 1;
                    }
                @endphp
                <a href="{{ route('workflow.index', array_merge($completedToggleQuery, ['tab' => $activeTab->slug])) }}"
                   class="btn {{ $showCompletedJobs ? 'btn-success' : 'btn-outline-success' }} shadow-sm fw-bold">
                    <i class="bi bi-check-circle me-1"></i>
                    {{ $showCompletedJobs ? __('Showing Completed Jobs') : __('Completed Jobs') }}
                </a>
            @endif
            @if(isset($activeTab) && $activeTab->isNotifyInReport())
                {{-- Tab 5: employees finished in the change-employer tab → one new card per employer --}}
                <button class="btn btn-primary fw-bold shadow-sm" onclick="window.openNotifyInReportModal()">
                    <i class="bi bi-person-plus-fill me-1"></i> {{ __('Add Employees') }}
                </button>
            @elseif(isset($activeTab) && $activeTab->allow_multiple_orders)
                <button class="btn btn-primary fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#createJobModal">
                    <i class="bi bi-plus-lg me-1"></i> {{ __('Create Job') }}
                </button>
            @else
                <button class="btn btn-primary fw-bold shadow-sm" onclick="openAddEmployeeModal(null, null, {{ $activeTab->id ?? 'null' }}, '{{ $activeTab->slug ?? '' }}', 'workflow')">
                    <i class="bi bi-plus-lg me-1"></i> {{ __('Add Employee') }}
                </button>
            @endif
        </div>
        @endif
    </div>

    <x-address-filter :provinces="$addressOptions['provinces']" :districts="$addressOptions['districts']" :subDistricts="$addressOptions['subDistricts']" />

    {{-- Tabs Navigation --}}
    <div class="card shadow-sm border-0 mb-4 bg-white">
        <div class="card-body p-3">
             <ul class="nav nav-pills gap-2 overflow-auto flex-nowrap pb-2 w-100" style="scrollbar-width: thin;">
                <li class="nav-item">
                    <a class="nav-link bg-white border text-secondary"
                       href="{{ route('workflow.index') }}"
                       style="white-space: nowrap;">
                        <i class="bi bi-speedometer2 me-1"></i> {{ __('Dashboard') }}
                    </a>
                </li>
                <x-work-type-tab-bar :tabs="$tabs" :activeTab="$activeTab ?? null" routeName="workflow.index" :handoffCounts="$handoffCounts ?? []" />
            </ul>
        </div>
    </div>

    {{-- Employees sent to this tab from another tab (WorkflowHandoff) --}}
    @if($canManage && isset($activeTab) && !empty($handoffCounts[$activeTab->id]))
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 shadow-sm mb-4" role="alert">
            <i class="bi bi-inbox-fill fs-5"></i>
            <div class="flex-grow-1">
                <strong>{{ __(':count employees were sent to this tab', ['count' => $handoffCounts[$activeTab->id]]) }}</strong>
                <span class="small d-block d-sm-inline ms-sm-1">{{ __('— waiting to be added to an employer card') }}</span>
            </div>
            <button type="button" class="btn btn-warning btn-sm fw-bold" onclick="window.openHandoffInbox({{ $activeTab->id }})">
                <i class="bi bi-box-arrow-in-down me-1"></i>{{ __('Open') }}
            </button>
        </div>
    @endif

    {{-- Bulk Action Bar --}}
    <div class="bulk-action-bar mt-3 align-items-center gap-2 p-2 bg-light border rounded shadow-lg"
         style="display: none; position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%); z-index: 1060; width: auto; min-width: 400px;"
         id="bulkActionBar"
         draggable="true"
         ondragstart="window.startDragBulk(event)">
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" id="select-all-checkbox">
            <label class="form-check-label fw-bold" for="select-all-checkbox">
                {{ __('Select All') }} (<span id="selected-count">0</span>)
            </label>
        </div>

        <div class="vr mx-2"></div>

        <div class="dropdown">
            <button class="btn btn-sm btn-secondary dropdown-toggle" type="button" id="bulkActionDropdown" data-bs-toggle="dropdown" aria-expanded="false" disabled>
                {{ __('Actions') }}
            </button>
            <ul class="dropdown-menu" aria-labelledby="bulkActionDropdown">
                <li><a class="dropdown-item" href="#" id="bulk-advanced-edit-btn"><i class="bi bi-pencil-square me-2"></i>{{ __('Advanced Edit') }}</a></li>
                <li><a class="dropdown-item" href="#" id="bulk-advanced-export-btn"><i class="bi bi-file-earmark-spreadsheet me-2"></i>{{ __('Advanced Export') }}</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="#" id="bulk-download-btn"><i class="bi bi-download me-2"></i>{{ __('Download Files') }}</a></li>
                @can('manage-tickets')
                <li><a class="dropdown-item" href="#" id="bulk-generate-pdf-btn"><i class="bi bi-file-earmark-pdf me-2"></i>{{ __('Automated PDF') }}</a></li>
                @endcan
                @include('employee_expenses._selection_items', ['menu' => 'workflow', 'tab' => $activeTab->slug ?? ''])
                @if($canManage)
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); window.openHandoffSendModal();"><i class="bi bi-send me-2"></i>{{ __('Send to another tab') }}</a></li>
                @endif
            </ul>
        </div>
        <button class="btn btn-sm btn-outline-danger ms-2" onclick="window.clearGlobalSelection();">{{ __('Clear Selection') }}</button>
        <button class="btn btn-sm btn-info text-white" id="btn-view-selected" onclick="window.openViewSelectedModal()">
            <i class="bi bi-eye me-1"></i> {{ __('View Selected') }}
            <span class="badge bg-white text-info ms-1" id="view-selected-count">0</span>
        </button>
        <div class="ms-auto text-muted small d-none d-md-block">
            <i class="bi bi-arrows-move me-1"></i> {{ __('Drag to Chat') }}
        </div>
    </div>

    {{-- Accordion List --}}
    @include('employee_expenses._filter')
    <div class="accordion" id="workflowAccordion">
        @forelse($orders as $order)
            @php
                 // Computed stats from controller
                 $computed = $order->computedStats ?? ['total'=>0, 'not_started'=>0, 'cancelled'=>0, 'completed'=>0, 'step_stats'=>[]];
                 $stepStats = $computed['step_stats'];
                 $isActive = ($computed['active_items_count'] ?? 0) > 0;

                 // MOU import type → border color (Return=green, New=blue, Unspecified=orange)
                 $isMouCard = isset($activeTab) && $activeTab->show_mou_fields;
                 $mouBorderColor = null;
                 if ($isMouCard) {
                     if ($order->mou_import_type === 'return') {
                         $mouBorderColor = '#10b981'; // green
                     } elseif ($order->mou_import_type === 'new') {
                         $mouBorderColor = '#3b82f6'; // blue
                     } else {
                         $mouBorderColor = '#f59e0b'; // orange = pending classification
                     }
                 }

                 // Card-level "finish whole job" Undo window — mirrors
                 // _item_card.blade.php's own $canRestore/$expiresAtTimestamp,
                 // just anchored on the ORDER's own completed_at instead of an
                 // item's. Only ever relevant for allow_multiple_orders tabs
                 // (see WorkflowController::finalizeOrder()).
                 $orderCanRestore = false;
                 $orderExpiresAtTimestamp = 0;
                 // Flat green, matching _item_card.blade.php's own $cardClass for a
                 // completed item — makes a finished job visually obvious at a
                 // glance the same way a finished employee card already is.
                 $isOrderCompleted = $order->status === 'completed';
                 if ($order->status === 'completed' && $order->completed_at) {
                     $orderExpiresAt = $order->completed_at->copy()->addHours(24);
                     if ($orderExpiresAt->isFuture()) {
                         $orderCanRestore = true;
                         $orderExpiresAtTimestamp = $orderExpiresAt->timestamp * 1000;
                     }
                 }
            @endphp
            <div class="production-order-card-container w-100 mb-4">
                <div class="card border-0 shadow-sm production-order-card position-relative {{ !$isActive ? 'grayscale-mode' : '' }} {{ $isOrderCompleted ? 'bg-success bg-opacity-10 text-muted' : '' }}"
                     @if($mouBorderColor) style="border-left: 5px solid {{ $mouBorderColor }} !important;" @endif>
                <div class="employer-sequence-number"></div>
                    <div class="card-header {{ $isOrderCompleted ? 'bg-success bg-opacity-10' : 'bg-white' }} border-bottom py-3 px-4" id="heading-{{ $order->id }}">

                    {{-- Inline Note Editor (Top Center) --}}
                    <div class="d-flex justify-content-center mb-2">
                        <div class="position-relative w-50" x-data="{
                            editing: false,
                            note: {{ json_encode($order->remarks ?? '') }},
                            tempNote: '',
                            saving: false,
                            startEditing() {
                                this.tempNote = this.note;
                                this.editing = true;
                                this.$nextTick(() => { this.$refs.noteInput.focus(); });
                            },
                            saveNote() {
                                this.saving = true;
                                fetch(`{{ url('workflow/order') }}/{{ $order->id }}/remarks`, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'X-Requested-With': 'XMLHttpRequest'
                                    },
                                    body: JSON.stringify({ remarks: this.tempNote })
                                })
                                .then(res => res.json())
                                .then(data => {
                                    this.saving = false;
                                    if(data.success) {
                                        this.note = data.remarks ?? this.tempNote;
                                        this.editing = false;
                                    } else {
                                        Swal.fire('Error', 'Failed to save note', 'error');
                                    }
                                })
                                .catch(err => {
                                    this.saving = false;
                                    Swal.fire('Error', 'Network error', 'error');
                                });
                            }
                        }">
                            <div x-cloak :style="{ display: !editing ? 'flex' : 'none' }" class="align-items-start gap-1 w-100">
                                <div class="text-dark small border rounded px-2 py-1 bg-light flex-grow-1 text-wrap overflow-hidden" style="min-height: 31px; word-break: break-word;">
                                    <span x-text="note || '-'"></span>
                                </div>
                                <button @click="startEditing()" class="btn btn-sm btn-outline-secondary rounded-circle flex-shrink-0" style="padding: 2px 6px;" title="{{ __('Edit Note') }}">
                                    <i class="bi bi-pencil-fill" style="font-size: 0.75rem;"></i>
                                </button>
                            </div>

                            <div x-cloak :style="{ display: editing ? 'block' : 'none' }" class="w-100">
                                <textarea x-ref="noteInput" x-model="tempNote" class="form-control form-control-sm mb-1" rows="3" placeholder="{{ __('Note...') }}"></textarea>
                                <div class="d-flex gap-1 justify-content-end">
                                    <button @click="saveNote()" :disabled="saving" class="btn btn-sm btn-success flex-grow-1" style="max-width: 80px;">
                                        <i class="bi bi-check-lg" x-show="!saving"></i>
                                        <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true" x-show="saving" style="display: none;"></span>
                                    </button>
                                    <button @click="editing = false" :disabled="saving" class="btn btn-sm btn-outline-secondary flex-shrink-0">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                        {{-- Top Row: Identity + Stats + Actions --}}
                    <div class="row align-items-xl-center g-3 mb-3">
                        {{-- Identity --}}
                        <div class="col-12 col-xl-auto d-flex align-items-center flex-wrap gap-3">
                            @if(!$isReadOnly)
                            <div class="form-check mb-0">
                                <input class="form-check-input employer-select-all" type="checkbox" data-employer-id="{{ $order->id }}" title="{{ __('Select All for this Employer/Project') }}">
                            </div>
                            @endif

                            <button class="btn btn-link text-decoration-none text-dark p-0 text-start d-flex align-items-center gap-2" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-{{ $order->id }}">
                                <div class="rounded-circle bg-light d-flex align-items-center justify-content-center text-primary" style="width: 40px; height: 40px;">
                                    @if($order->type === 'independent')
                                        <i class="bi bi-person-workspace fs-5"></i>
                                    @else
                                        <i class="bi bi-building fs-5"></i>
                                    @endif
                                </div>
                                <div>
                                    <h5 class="fw-bold mb-0 text-primary">
                                        {{ $order->employer->employerNameTh ?? $order->project_name }}
                                        @if(request('addrProvince') && $order->employer)
                                            @foreach($order->employer->getMatchedAddressLabels(request('addrProvince'), request('addrDistrict'), request('addrSubDistrict')) as $label)
                                                <span class="badge bg-info text-white small ms-1" style="font-size: 0.7rem;">{{ $label }}</span>
                                            @endforeach
                                        @endif
                                    </h5>
                                    @if($order->employer && $order->employer->employerNameEn)
                                        <div class="text-muted small fw-bold">{{ $order->employer->employerNameEn }}</div>
                                    @endif

                                    {{-- MOU Import demand card info: subtype + สัญชาติ + เป้าหมายจำนวนคน --}}
                                    @if($isMouCard)
                                        <div class="d-flex flex-wrap gap-1 mt-1 align-items-center"
                                             x-data="mouImportTypePicker({
                                                 orderId: {{ $order->id }},
                                                 initial: {{ json_encode($order->mou_import_type) }}
                                             })">
                                            {{-- Subtype Badge + click to edit --}}
                                            <template x-if="value === 'return'">
                                                <button type="button" class="badge bg-success border-0 d-inline-flex align-items-center gap-1" @click="openPicker()" style="cursor: pointer;" :title="'{{ __('Click to change') }}'">
                                                    <i class="bi bi-arrow-counterclockwise"></i> {{ __('Return') }}
                                                </button>
                                            </template>
                                            <template x-if="value === 'new'">
                                                <button type="button" class="badge bg-primary border-0 d-inline-flex align-items-center gap-1" @click="openPicker()" style="cursor: pointer;" :title="'{{ __('Click to change') }}'">
                                                    <i class="bi bi-airplane"></i> {{ __('New from Origin') }}
                                                </button>
                                            </template>
                                            <template x-if="!value">
                                                <button type="button" class="badge bg-warning text-dark border-0 d-inline-flex align-items-center gap-1" @click="openPicker()" style="cursor: pointer;" :title="'{{ __('Click to classify') }}'">
                                                    <i class="bi bi-exclamation-triangle-fill"></i> {{ __('Pending Classification') }}
                                                </button>
                                            </template>

                                            @if($order->mou_nationality)
                                                @php
                                                    $natFlags = ['myanmar' => '🇲🇲', 'laos' => '🇱🇦', 'cambodia' => '🇰🇭', 'vietnam' => '🇻🇳'];
                                                    $natLabels = ['myanmar' => __('Myanmar'), 'laos' => __('Laos'), 'cambodia' => __('Cambodia'), 'vietnam' => __('Vietnam')];
                                                    $male = (int) ($order->mou_male_count ?? 0);
                                                    $female = (int) ($order->mou_female_count ?? 0);
                                                    $total = $male + $female;
                                                @endphp
                                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">
                                                    {{ $natFlags[$order->mou_nationality] ?? '' }} {{ $natLabels[$order->mou_nationality] ?? $order->mou_nationality }}
                                                </span>
                                                <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">
                                                    <i class="bi bi-people-fill me-1"></i>{{ __('Total') }}: {{ $total }}
                                                </span>
                                                @if($male > 0)
                                                    <span class="badge bg-light text-dark border">{{ __('Male') }}: {{ $male }}</span>
                                                @endif
                                                @if($female > 0)
                                                    <span class="badge bg-light text-dark border">{{ __('Female') }}: {{ $female }}</span>
                                                @endif
                                            @endif
                                        </div>
                                    @endif

                                    @if($order->employer && $order->employer->jobOwner)
                                        <div class="text-muted small border-start ps-2 mt-1 ms-1">
                                            <i class="bi bi-person-badge me-1"></i>
                                            <a href="{{ route('workflow.index', ['tab' => $activeTab->slug ?? null, 'search' => $order->employer->jobOwner->name]) }}" class="text-decoration-none text-secondary">
                                                {{ $order->employer->jobOwner->name }}
                                            </a>
                                        </div>
                                    @endif

                                    <div class="text-muted small mt-1">
                                        @if($order->updater)
                                            <i class="bi bi-clock-history me-1"></i>
                                            <a href="{{ route('workflow.index', ['tab' => $activeTab->slug ?? null, 'search' => $order->updater->name]) }}" class="text-decoration-none text-secondary" title="{{ __('Last Modified By') }}">
                                                {{ $order->updater->name }}
                                            </a>
                                        @elseif($order->creator)
                                            <i class="bi bi-person-circle me-1"></i>
                                            <a href="{{ route('workflow.index', ['tab' => $activeTab->slug ?? null, 'search' => $order->creator->name]) }}" class="text-decoration-none text-secondary" title="{{ __('Created By') }}">
                                                {{ $order->creator->name }}
                                            </a>
                                        @else
                                            <i class="bi bi-person-circle me-1"></i> System
                                        @endif
                                        &bull; {{ $order->updated_at->diffForHumans() }}
                                    </div>
                                </div>
                            </button>

                            @if($order->employer_id)
                                <button class="btn btn-sm btn-outline-info btn-preview rounded-circle"
                                    data-model-type="employer"
                                    data-model-id="{{ $order->employer_id }}"
                                    title="{{ __('Preview Employer Data') }}">
                                    <i class="bi bi-search"></i>
                                </button>
                            @endif
                        </div>

                        {{-- Stats & Actions --}}
                        <div class="col-12 col-xl text-xl-end">
                            <div class="d-flex align-items-center justify-content-xl-end gap-2 flex-wrap">
                                 {{-- Stats Badges --}}
                                 <div class="d-flex align-items-center gap-2 me-xl-3">
                                    {{-- Total --}}
                                    <span class="badge bg-light text-dark border d-flex align-items-center justify-content-center gap-2 px-2 py-1" style="min-width: 80px;">
                                        <span class="fw-bold" id="order-{{ $order->id }}-total">{{ $computed['total'] }}</span>
                                        <span class="text-muted small" style="font-size: 0.65rem;">TOTAL</span>
                                    </span>
                                    {{-- Not Started --}}
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger d-flex align-items-center justify-content-center gap-2 px-2 py-1" style="min-width: 90px;">
                                         <span class="fw-bold" id="order-{{ $order->id }}-pending">{{ $computed['not_started'] }}</span>
                                         <span class="small ms-1 opacity-75" style="font-size: 0.65rem;">PENDING</span>
                                    </span>
                                    {{-- Completed --}}
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success d-flex align-items-center justify-content-center gap-2 px-2 py-1" style="min-width: 80px;">
                                         <span class="fw-bold" id="order-{{ $order->id }}-completed">{{ $computed['completed'] }}</span>
                                         <span class="small ms-1 opacity-75" style="font-size: 0.65rem;">DONE</span>
                                    </span>
                                    {{-- Cancelled --}}
                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary d-flex align-items-center justify-content-center gap-2 px-2 py-1" style="min-width: 80px;">
                                        <span class="fw-bold" id="order-{{ $order->id }}-cancelled">{{ $computed['cancelled'] }}</span>
                                        <span class="small ms-1 opacity-75" style="font-size: 0.65rem;">CANCEL</span>
                                    </span>
                                 </div>

                                 <div class="vr d-none d-xl-block me-2"></div>

                                 {{-- Actions --}}
                                 @if(!$isReadOnly)
                                 {{-- History Button --}}
                                 <button class="btn btn-outline-secondary btn-sm rounded-circle me-1 history-btn-{{ $order->id }}"
                                    onclick="openHistoryModal({{ $order->id }})"
                                    title="{{ __('View History') }}">
                                     <i class="bi bi-clock-history"></i>
                                 </button>

                                 {{-- Finance Button --}}
                                 @can('view-finance')
                                 <button class="btn btn-outline-primary btn-sm rounded-circle me-1"
                                    onclick="event.stopPropagation(); FinancialSecurity.checkAndRun(() => openFinanceModal({{ $order->id }}))"
                                    title="{{ __('Finance') }}">
                                    <i class="bi bi-currency-dollar"></i>
                                </button>
                                @endcan

                                 {{-- Toggle Cancelled --}}
                                 <button class="btn btn-outline-secondary btn-sm rounded-circle me-1"
                                    onclick="toggleCancelled({{ $order->id }}, this)"
                                    title="{{ __('Toggle Cancelled Items') }}"
                                    data-hidden="true">
                                     <i class="bi bi-eye"></i>
                                 </button>

                                 {{-- Add Employee + Import — แสดงทุก tab รวม MOU (ยกเว้นแท็บ 5: ลูกจ้างมาจากแท็บเปลี่ยนนายจ้างเท่านั้น) --}}
                                 @unless($order->workType?->isNotifyInReport())
                                 <button class="btn btn-outline-warning btn-sm fw-bold" onclick="openAddEmployeeModal({{ $order->id }}, {{ $order->employer_id }}, {{ $order->workType->id ?? 'null' }}, '{{ $order->workType->slug ?? '' }}', 'workflow')">
                                    <i class="bi bi-plus-lg"></i> {{ __('Add') }}
                                 </button>

                                 <a href="{{ route('employees.import_view', ['production_id' => $order->id, 'employer_id' => $order->employer_id, 'return_to' => 'workflow']) }}" class="btn btn-outline-success btn-sm fw-bold">
                                    <i class="bi bi-file-earmark-spreadsheet"></i> {{ __('Import') }}
                                 </a>
                                 @else
                                 {{-- Tab 5: add more finished change-employer employees of this
                                      employer to THIS card (instead of a new card) --}}
                                 @if($order->status === 'active')
                                 <button class="btn btn-outline-warning btn-sm fw-bold" onclick="window.openNotifyInReportModal({{ $order->id }}, {{ $order->employer_id }})"
                                         title="{{ __('Add more employees of this employer to this card') }}">
                                    <i class="bi bi-plus-lg"></i> {{ __('Add') }}
                                 </button>
                                 @endif
                                 @endunless
                                 @endif

                                @if(isset($activeTab) && $activeTab->allow_multiple_orders)
                                {{-- Custom Fields Button (Order/Job) --}}
                                <button class="btn btn-outline-secondary btn-sm ms-2 fw-bold" onclick="toggleOrderInlineDrawer({{ $order->id }}, {{ json_encode($order->customFields ?? []) }}); event.stopPropagation();">
                                    <i class="bi bi-list-task"></i> {{ __('Fields') }}
                                </button>

                                {{-- SEND ENTIRE ORDER BACK TO PRE-PRODUCTION (not for tab 5 — it has no pre-production) --}}
                                @unless($order->workType?->isNotifyInReport())
                                <button class="btn btn-info btn-sm ms-2 fw-bold px-3 text-white shadow-sm"
                                        onclick="sendOrderBackToPreProduction({{ $order->id }})"
                                        title="{{ __('Return Job to Pre-production') }}">
                                    <i class="bi bi-arrow-counterclockwise"></i> <span class="d-none d-lg-inline">{{ __('Back to Prep') }}</span>
                                </button>
                                @endunless
                                @endif

                                {{-- Whole-card finish/cancel/delete — allow_multiple_orders tabs only,
                                     each card here is its own one-off job (see
                                     WorkflowController::finalizeOrder()'s docblock), finished all at
                                     once instead of employee-by-employee (per-item Finish is hidden for
                                     these tabs, see _item_card.blade.php). --}}
                                @if(isset($activeTab) && $activeTab->allow_multiple_orders)
                                    @if($order->status === 'active')
                                        <button class="btn btn-success btn-sm ms-2 fw-bold px-3 shadow-sm"
                                                onclick="finalizeOrder({{ $order->id }})"
                                                title="{{ __('Finish this whole job') }}">
                                            <i class="bi bi-check-lg"></i> <span class="d-none d-lg-inline">{{ __('Finish Job') }}</span>
                                        </button>
                                        <button class="btn btn-outline-secondary btn-sm ms-2 fw-bold px-3"
                                                onclick="cancelOrder({{ $order->id }})"
                                                title="{{ __('Cancel this job') }}">
                                            <i class="bi bi-x-circle"></i> <span class="d-none d-lg-inline">{{ __('Cancel') }}</span>
                                        </button>
                                        <button class="btn btn-outline-danger btn-sm ms-2 fw-bold px-3"
                                                onclick="destroyOrder({{ $order->id }})"
                                                title="{{ __('Delete this job card') }}">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    @elseif($order->status === 'completed')
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success ms-2 px-3 py-2">
                                            <i class="bi bi-patch-check-fill me-1"></i>{{ __('Completed') }}
                                        </span>
                                        @if($orderCanRestore)
                                        <div x-data="{
                                            expires: {{ $orderExpiresAtTimestamp }},
                                            text: '',
                                            init() { this.tick(); setInterval(() => this.tick(), 60000); },
                                            tick() {
                                                 const now = new Date().getTime();
                                                 const diff = this.expires - now;
                                                 if (diff <= 0) { this.text = 'Expired'; }
                                                 else {
                                                     const hours = Math.floor(diff / (1000 * 60 * 60));
                                                     const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
                                                     this.text = hours + 'h ' + minutes + 'm';
                                                 }
                                            }
                                        }" class="d-inline-block ms-2">
                                            <button class="btn btn-sm btn-outline-warning rounded-pill px-3" onclick="restoreOrder({{ $order->id }})">
                                                <i class="bi bi-arrow-counterclockwise"></i> {{ __('Undo') }}
                                                <span class="badge bg-warning text-dark ms-1" x-text="text"></span>
                                            </button>
                                        </div>
                                        @endif
                                    @endif
                                @endif

                                <button class="btn btn-light btn-sm rounded-circle ms-2" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-{{ $order->id }}">
                                    <i class="bi bi-chevron-down"></i>
                                </button>
                            </div>
                        </div>

                        {{-- COUNTDOWN TIMER (whole-card finish, within 24h) — same prominent
                             badge as _item_card.blade.php's own "X Hours/Minutes remaining"
                             block, just anchored on the ORDER's own completed_at. --}}
                        @if($orderCanRestore)
                        <div class="mt-3 w-100 d-flex justify-content-center" x-data="{
                            expires: {{ $orderExpiresAtTimestamp }},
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
                    </div>

                    {{-- Order Custom Fields Drawer --}}
                    @if(isset($activeTab) && $activeTab->allow_multiple_orders)
                    <div class="collapse mt-3 mx-4" id="drawer-order-{{ $order->id }}">
                        <div class="card card-body bg-light border-0 rounded-3 shadow-sm">
                            <div id="drawer-content-order-{{ $order->id }}" class="position-relative" style="min-height: 100px;">
                                <div class="d-flex justify-content-center align-items-center h-100 py-3">
                                     <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                                     <span class="ms-2 small text-muted">{{ __('Loading fields...') }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif

                    {{-- Bottom Row: Workflow Steps (Horizontal Scroll) --}}
                    <div class="w-100 overflow-auto custom-scrollbar pb-1 mt-2" style="scrollbar-width: thin;">
                         <div class="d-flex flex-nowrap align-items-center gap-2">
                             @if($order->workType?->isNotifyInReport())
                                @php
                                    // A step is "done" for the card when every in-progress employee has it.
                                    $cardPendingIds = $order->items()->where('status', 'pending')->pluck('id');
                                    $cardStepDone = \Illuminate\Support\Facades\DB::table('production_item_step')
                                        ->whereIn('production_item_id', $cardPendingIds)
                                        ->selectRaw('work_type_step_id, COUNT(*) AS c')->groupBy('work_type_step_id')
                                        ->pluck('c', 'work_type_step_id');
                                    $cardCanTick = $order->status === 'active' && !$isReadOnly && auth()->user()->can('update-progress-steps') && $cardPendingIds->isNotEmpty();
                                @endphp
                                <span class="d-inline-flex align-items-center text-muted flex-shrink-0" style="font-size: 0.78rem;" title="{{ __('Ticking a step here applies it to every employee on this card') }}">
                                    <i class="bi bi-diagram-3 me-1"></i>{{ __('Card steps') }}:
                                </span>
                                @forelse($steps as $step)
                                    @php $isCardDone = $cardPendingIds->isNotEmpty() && (int) ($cardStepDone[$step->id] ?? 0) >= $cardPendingIds->count(); @endphp
                                    <button type="button"
                                        class="btn btn-sm rounded-pill px-3 flex-shrink-0 fw-bold card-step-btn {{ $isCardDone ? 'btn-success text-white' : 'btn-light border text-secondary' }}"
                                        id="card-step-{{ $order->id }}-{{ $step->id }}"
                                        data-done="{{ $isCardDone ? 1 : 0 }}"
                                        style="font-size: 0.85rem;"
                                        @if($cardCanTick) onclick="window.toggleCardStep({{ $order->id }}, {{ $step->id }}, this)" @else disabled @endif>
                                        {{ $step->name }}@if($isCardDone) <i class="bi bi-check-circle-fill ms-1"></i>@endif
                                    </button>
                                @empty
                                    <span class="text-muted small">{{ __('No steps yet — add them with the steps settings button.') }}</span>
                                @endforelse
                             @else
                             @foreach($steps as $step)
                                @php
                                    $count = $stepStats[$step->id] ?? 0;
                                    $bgClass = $count > 0 ? "bg-success text-white" : "bg-secondary bg-opacity-25 text-muted";
                                @endphp
                                <div class="d-inline-flex align-items-center bg-light border rounded-pill px-3 py-1 gap-2 flex-shrink-0">
                                    <span class="badge rounded-circle d-flex align-items-center justify-content-center stat-badge {{ $bgClass }}" id="order-{{ $order->id }}-step-{{ $step->id }}">
                                        {{ $count }}
                                    </span>
                                    <span class="text-dark fw-bold" style="font-size: 0.85rem;">{{ $step->name }}</span>
                                </div>
                             @endforeach
                             @endif
                         </div>
                    </div>

                    {{-- Team filter row — directly under the step row (not
                         hanging off the whole card's bottom edge, which
                         could be far below once the item list is
                         expanded). One pill per team (group_name) this
                         order has, plus a gear button to manage the team
                         list. Hidden entirely when the order has no teams
                         yet. --}}
                    <div class="w-100 overflow-auto custom-scrollbar pb-1 mt-2" id="team-filter-flaps-{{ $order->id }}" style="scrollbar-width: thin; {{ empty($order->teamNames) ? 'display:none;' : '' }}">
                         <div class="d-flex flex-nowrap align-items-center gap-2">
                             <span class="d-inline-flex align-items-center text-muted flex-shrink-0" style="font-size: 0.78rem;"><i class="bi bi-people-fill me-1"></i>{{ __('Team') }}:</span>
                             @foreach($order->teamNames ?? [] as $teamName)
                                 <button type="button"
                                     class="btn d-inline-flex align-items-center rounded-pill px-3 py-1 gap-1 flex-shrink-0 team-filter-flap"
                                     style="min-width: max-content; font-size: 0.85rem; font-weight: 600; background:#f3e8ff; border:1px solid #c084fc; color:#6b21a8;"
                                     data-team-name="{{ $teamName }}"
                                     onclick="window.toggleOrderTeamFilter({{ $order->id }}, {{ json_encode($teamName) }}, this)">
                                     <i class="bi bi-people-fill"></i>{{ $teamName }}
                                 </button>
                             @endforeach
                             <button type="button"
                                 class="btn btn-sm btn-outline-secondary rounded-pill px-2 py-1 flex-shrink-0"
                                 title="{{ __('Manage Teams') }}"
                                 onclick="window.openManageTeamsForOrder({{ $order->id }})"><i class="bi bi-gear-fill"></i></button>
                         </div>
                    </div>

                </div>

                    <div id="collapse-{{ $order->id }}" class="accordion-collapse collapse" data-employer-id="{{ $order->employer_id }}" aria-labelledby="heading-{{ $order->id }}" data-bs-parent="#workflowAccordion">
                        <div class="card-body bg-light p-4">
                            {{-- Default: hide-cancelled class added.
                                 Wrapped in a scroll frame so the order header
                                 stays visible while the workflow item list
                                 scrolls independently. --}}
                            <x-card-scroll-frame maxHeight="60vh" variant="inner">
                            <div id="order-content-{{ $order->id }}" class="order-content-wrapper hide-cancelled">
                                <div class="d-flex justify-content-center py-5">
                                    <div class="spinner-border text-primary" role="status"></div>
                                </div>
                            </div>
                            </x-card-scroll-frame>
                        </div>
                    </div>

                </div>

            {{-- Finance Modal for this Order (lazy load — fetched on first open, not rendered for every order on page load) --}}
            <div class="modal fade" id="financeModal-{{ $order->id }}" tabindex="-1" aria-hidden="true" onclick="event.stopPropagation()">
                <div class="modal-dialog modal-dialog-near-fullscreen modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">{{ __('Finance') }}: {{ $order->project_name }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body bg-light" id="finance-modal-body-{{ $order->id }}">
                            <div class="d-flex justify-content-center align-items-center py-5">
                                <div class="spinner-border text-primary" role="status"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            </div>
        @empty
            <div class="text-center py-5">
                <img src="https://cdn-icons-png.flaticon.com/512/7486/7486744.png" width="120" class="mb-3 opacity-50" alt="No Data">
                <h4 class="text-muted">{{ __('No jobs found in this tab.') }}</h4>
                @if(!$isReadOnly)
                <button class="btn btn-primary mt-3" data-bs-toggle="modal" data-bs-target="#createJobModal">
                    {{ __('Create New Job') }}
                </button>
                @endif
            </div>
        @endforelse
    </div>

    <div class="mt-4 d-flex justify-content-between align-items-center">
        @include('partials.per_page_selector')
        <div>
            {{ $orders->links() }}
        </div>
    </div>
</div>

{{-- Create Job Modal --}}
@if(!$isReadOnly)
@include('workflow.partials.create_modal')
@endif

{{-- Add Employee Modal --}}
@if(!$isReadOnly)
@include('workflow.partials.add_employee_modal')
@endif

{{-- Send to another tab / employees sent here --}}
@if($canManage)
@include('workflow.partials.handoff_modals')
@endif

{{-- Auto MOU Settings Modal — admin sets a default workPermitMOUGroup
     (and optional expiry) per WorkType. After a user clicks "Finish" on
     an item under that WorkType, the hourly app:apply-workflow-settings
     cron waits 24 hours and then writes those values onto the employee.
     The 24-hour delay is the safety window so users can `restoreItem`
     to undo the finalize. --}}
<div class="modal fade" id="workflowAutoSettingsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-robot me-2"></i> {{ __('Auto MOU Settings (24h delay)') }}
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" x-data="workflowAutoSettings({
                tabs: {{ Js::from($tabs->map->only(['id', 'name', 'slug'])) }},
                mouOptions: {{ Js::from($mouGroupOptions) }},
                settings: {{ Js::from($workflowAutoSettings) }},
                saveUrl: '{{ route('workflow.settings.auto') }}',
                csrf: '{{ csrf_token() }}',
            })">
                <p class="text-muted small mb-3">
                    {{ __('Pick a Workflow tab, then choose the MOU group employees should land on after finishing that flow. After the 24h safety window, the cron applies it automatically — admins do not have to remember to update each worker.') }}
                </p>

                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label fw-bold">{{ __('Workflow Tab') }} *</label>
                        <select class="form-select" x-model="selectedTabId" @change="loadFromSettings">
                            <option value="">— {{ __('Select tab') }} —</option>
                            <template x-for="tab in tabs" :key="tab.id">
                                <option :value="tab.id" x-text="tab.name"></option>
                            </template>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">{{ __('Auto MOU Group') }}</label>
                        <select class="form-select" x-model="mouGroup">
                            <option value="">— {{ __('Do not change') }} —</option>
                            <template x-for="opt in mouOptions" :key="opt">
                                <option :value="opt" x-text="opt"></option>
                            </template>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">{{ __('Auto Expiry (optional)') }}</label>
                        <input type="date" class="form-control" x-model="wpExpiry">
                        <div class="form-text small">{{ __('Leave blank — MOU dates vary per worker.') }}</div>
                    </div>
                </div>

                <div class="alert alert-info mt-3 small mb-0">
                    <i class="bi bi-info-circle"></i>
                    {{ __('After 24h the system overrides whatever value the employee had — make sure the MOU group above is correct for this tab.') }}
                </div>

                <div class="d-flex justify-content-end gap-2 mt-3">
                    <button type="button" class="btn btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">{{ __('Close') }}</button>
                    <button type="button" class="btn btn-info text-white px-4" :disabled="!selectedTabId || saving" @click="save">
                        <span x-show="!saving"><i class="bi bi-save-fill me-1"></i> {{ __('Save Settings') }}</span>
                        <span x-show="saving"><span class="spinner-border spinner-border-sm me-1"></span> {{ __('Saving...') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('alpine:init', () => {
    // notify_out inline editor — date + reason fields per employee item
    Alpine.data('notifyOutFields', ({ itemId, initialDate, initialReason }) => ({
        itemId,
        data: {
            notify_out_date: initialDate || '',
            notify_out_reason: initialReason || '',
        },
        saving: false,
        lastSaved: '',
        _debounce: null,
        get hasDate() { return !!(this.data.notify_out_date && this.data.notify_out_date.trim()); },
        save() {
            clearTimeout(this._debounce);
            this._debounce = setTimeout(() => this._doSave(), 250);
        },
        _doSave() {
            if (this.saving) return;
            this.saving = true;
            const fd = new FormData();
            fd.append('_token', '{{ csrf_token() }}');
            fd.append('notify_out_date', this.data.notify_out_date || '');
            fd.append('notify_out_reason', this.data.notify_out_reason || '');
            fetch('/workflow/item/' + this.itemId + '/notify-out-fields', {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: fd
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    this.lastSaved = '✓ บันทึกแล้ว ' + new Date().toLocaleTimeString();
                } else {
                    Swal.fire('Error', data.message || 'Failed', 'error');
                }
            })
            .catch(err => console.error('notify_out save failed', err))
            .finally(() => { this.saving = false; });
        }
    }));

    // MOU import type inline picker — click badge to change classification
    Alpine.data('mouImportTypePicker', ({ orderId, initial }) => ({
        value: initial || null,
        saving: false,
        openPicker() {
            if (this.saving) return;
            const labels = {
                'return': '🔄 Return (ลูกจ้างอยู่ในไทยแล้ว)',
                'new': '✈️ New from Origin (คนใหม่จากต้นทาง)',
                '': '⚠️ ยังไม่ระบุ'
            };
            const current = this.value || '';
            Swal.fire({
                title: '{{ __("ประเภท MOU นำเข้า") }}',
                input: 'radio',
                inputValue: current,
                inputOptions: {
                    'return': labels.return,
                    'new': labels.new,
                    '': labels['']
                },
                showCancelButton: true,
                confirmButtonText: '{{ __("Save") }}',
                cancelButtonText: '{{ __("Cancel") }}',
                confirmButtonColor: '#3b82f6',
            }).then((result) => {
                if (!result.isConfirmed) return;
                const newVal = result.value === '' ? null : result.value;
                if (newVal === this.value) return;
                this.saving = true;
                fetch('{{ url("workflow/order") }}/' + orderId + '/mou-import-type', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ mou_import_type: newVal || '' })
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        this.value = data.mou_import_type;
                        Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: '{{ __("Updated") }}', showConfirmButton: false, timer: 1500 });
                        // Reload to update the card border color
                        setTimeout(() => window.location.reload(), 600);
                    } else {
                        Swal.fire('Error', data.message || 'Failed', 'error');
                    }
                })
                .catch(err => Swal.fire('Error', err.message, 'error'))
                .finally(() => { this.saving = false; });
            });
        }
    }));

    Alpine.data('workflowAutoSettings', ({ tabs, mouOptions, settings, saveUrl, csrf }) => ({
        tabs, mouOptions, settings, saveUrl, csrf,
        selectedTabId: '',
        mouGroup: '',
        wpExpiry: '',
        saving: false,
        loadFromSettings() {
            const s = this.settings[this.selectedTabId] || {};
            this.mouGroup = s.mou_group || '';
            this.wpExpiry = s.wp_expiry || '';
        },
        async save() {
            this.saving = true;
            try {
                const form = new FormData();
                form.append('_token', this.csrf);
                form.append('work_type_id', this.selectedTabId);
                form.append('auto_mou_group', this.mouGroup || '');
                form.append('auto_work_permit_expiry', this.wpExpiry || '');
                const resp = await fetch(this.saveUrl, {
                    method: 'POST', body: form,
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                });
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                // Refresh local cache so the dropdown stays in sync.
                this.settings[this.selectedTabId] = { mou_group: this.mouGroup, wp_expiry: this.wpExpiry };
                if (window.Swal) {
                    Swal.fire({ icon: 'success', title: '{{ __('Saved') }}', timer: 1200, showConfirmButton: false });
                } else {
                    alert('{{ __('Saved') }}');
                }
            } catch (e) {
                if (window.Swal) Swal.fire({ icon: 'error', title: 'Error', text: e.message });
                else alert('Save failed: ' + e.message);
            } finally {
                this.saving = false;
            }
        },
    }));
});
</script>

{{-- Notification Settings Modal --}}
<div class="modal fade" id="notificationSettingsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title fw-bold"><i class="bi bi-bell-fill me-2"></i>{{ __('Notification Settings') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-3">{{ __('Set how many days in advance to show appointments on the Dashboard.') }}</p>
                <div class="mb-3">
                    <label class="form-label fw-bold">{{ __('Notify Days in Advance') }}</label>
                    <input type="number" class="form-control" id="notifyDaysInput" value="{{ $activeTab->notify_days_advance ?? 3 }}" min="0" max="365">
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">{{ __('Close') }}</button>
                <button type="button" class="btn btn-warning px-4" onclick="saveNotificationSettings()">
                    <i class="bi bi-save-fill me-1"></i> {{ __('Save Settings') }}
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Manage Steps Modal --}}
<x-manage-steps-modal
    :steps="$steps"
    :title="__('Manage Workflow Steps') . ' - ' . ($activeTab->name ?? '')"
    :store-url="route('workflow.steps.store')"
    :update-url-base="url('workflow/steps')"
    :destroy-url-base="url('workflow/steps')"
    :reorder-url="route('workflow.steps.reorder')"
    :extra-payload="['work_type_id' => $activeTab->id ?? null]"
/>

{{-- Manage Team Modal --}}
<div class="modal fade" id="manageTeamModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-people-fill me-2"></i>{{ __('Manage Workflow Team') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" id="team_item_id">

                <div class="mb-4" id="team-assign-section">
                    <label for="workflow_team_name" class="form-label fw-bold text-dark">{{ __('Team Name / Batch') }}</label>
                    <input type="text" class="form-control form-control-lg" id="workflow_team_name" placeholder="{{ __('e.g., Batch 1, Arrived 25/10') }}">
                    <div class="form-text text-muted">{{ __('Assign a group name to organize employees in this job.') }}</div>
                </div>

                <div id="existing-teams-wrapper" class="d-none">
                    <h6 class="fw-bold text-secondary mb-3 small text-uppercase">{{ __('Existing Teams in this Job') }}</h6>
                    <div class="d-flex flex-wrap gap-2" id="existing-teams-list">
                        <!-- Chips loaded via JS -->
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">{{ __('Close') }}</button>
                <div id="team-assign-footer-buttons" class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary" onclick="clearItemTeam()" title="{{ __('Remove this employee from their team') }}">
                        <i class="bi bi-x-circle me-1"></i> {{ __('No Team') }}
                    </button>
                    <button type="button" class="btn btn-primary px-4" onclick="saveItemTeam()">
                        <i class="bi bi-check-lg me-1"></i> {{ __('Save') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Edit Employee Modal (Full Form) --}}
<div class="modal fade" id="editEmployeeModal" tabindex="-1" aria-labelledby="editEmployeeModalLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="editEmployeeModalLabel"><i class="bi bi-pencil-square me-2"></i>{{ __('Edit Employee') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body bg-light" id="editEmployeeModalBody">
                <div class="d-flex justify-content-center align-items-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">{{ __('Loading...') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Cropper Modal (Required for Employee Edit) --}}
<x-cropper-modal />

{{-- Modals for the employee card buttons in the Completed Work History popup (partials/_history_employee_tiles) --}}
@include('partials._employee_action_modals')

{{-- History Modal --}}
<div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable history-modal-wide">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-clock-history me-2"></i>{{ __('Completed Work History') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body bg-light" id="historyModalBody">
                 <div class="d-flex justify-content-center py-5">
                     <div class="spinner-border text-secondary" role="status"></div>
                 </div>
            </div>
        </div>
    </div>
</div>

{{-- Trash Modal --}}
<div class="modal fade" id="trashModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-trash-fill me-2"></i>{{ __('Trash Bin') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body bg-light" id="trashModalBody">
                 <div class="d-flex justify-content-center py-5">
                     <div class="spinner-border text-danger" role="status"></div>
                 </div>
            </div>
        </div>
    </div>
</div>

@endsection

@include('employees.partials._edit_scripts')
@include('production.registration.partials.edit_modal_script')
{{-- Already on every page for users who can edit employees (layouts/app.blade.php) —
     only include our own copy when that's not the case, so the IDs are never duplicated. --}}
@unless(auth()->user()->can('edit-employees'))
    @include('employees.modals.advanced_export')
@endunless
@if(isset($activeTab) && $activeTab->isNotifyInReport())
    @include('workflow.partials.notify_in_report_modal', ['reportTab' => $activeTab])
@endif
@include('production.registration.partials.offcanvas_drawer')
@include('production.registration.partials.modals.add_custom_field')
@include('production.partials.order_fields_drawer')

@push('scripts')
<script>
    @include('production.partials._finance_modal_lazy_js')
</script>
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    const activeTabId = @json($activeTab->id ?? null);

    // ส่ง ProductionOrder ทั้งใบกลับไป Pre-Production (MOU demand card)
    window.sendOrderBackToPreProduction = function(orderId) {
        Swal.fire({
            title: @json(__('Send back to Pre-Production?')),
            text: @json(__('This will move the entire demand card back to Pre-Production.')),
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#17a2b8',
            confirmButtonText: @json(__('Yes, send back')),
            cancelButtonText: @json(__('Cancel'))
        }).then((result) => {
            if (!result.isConfirmed) return;
            fetch(`/workflow/order/${orderId}/send-back`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            })
            .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
            .then(data => {
                if (data.success) {
                    Swal.fire({ icon: 'success', title: data.message, timer: 1800, showConfirmButton: false })
                        .then(() => window.location.reload());
                } else {
                    Swal.fire('Error', data.message || 'Failed', 'error');
                }
            })
            .catch(err => Swal.fire('Error', err.message, 'error'));
        });
    };

    // Whole-card finish/undo/cancel/delete — allow_multiple_orders tabs only
    // (e.g. MOU Import), see WorkflowController::finalizeOrder() & friends.
    window.finalizeOrder = function(orderId) {
        Swal.fire({
            title: @json(__('Finish this whole job?')),
            text: @json(__('Every employee still pending in this card will be marked completed too. You can undo this within 24 hours.')),
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#198754',
            confirmButtonText: @json(__('Yes, finish it')),
            cancelButtonText: @json(__('Cancel'))
        }).then((result) => {
            if (!result.isConfirmed) return;
            fetch(`/workflow/order/${orderId}/finalize`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({ icon: 'success', title: @json(__('Job finished')), timer: 1800, showConfirmButton: false })
                        .then(() => window.location.reload());
                } else {
                    Swal.fire('Error', data.message || 'Failed', 'error');
                }
            })
            .catch(err => Swal.fire('Error', err.message, 'error'));
        });
    };

    window.restoreOrder = function(orderId) {
        fetch(`/workflow/order/${orderId}/restore`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                Swal.fire({ icon: 'success', title: @json(__('Job restored')), timer: 1500, showConfirmButton: false })
                    .then(() => window.location.reload());
            } else {
                Swal.fire('Error', data.message || 'Failed', 'error');
            }
        })
        .catch(err => Swal.fire('Error', err.message, 'error'));
    };

    window.cancelOrder = function(orderId) {
        Swal.fire({
            title: @json(__('Cancel this job?')),
            text: @json(__('The card stays, marked as cancelled — nothing inside it is deleted.')),
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#6c757d',
            confirmButtonText: @json(__('Yes, cancel it')),
            cancelButtonText: @json(__('No'))
        }).then((result) => {
            if (!result.isConfirmed) return;
            fetch(`/workflow/order/${orderId}/cancel`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({ icon: 'success', title: @json(__('Job cancelled')), timer: 1500, showConfirmButton: false })
                        .then(() => window.location.reload());
                } else {
                    Swal.fire('Error', data.message || 'Failed', 'error');
                }
            })
            .catch(err => Swal.fire('Error', err.message, 'error'));
        });
    };

    window.destroyOrder = function(orderId) {
        Swal.fire({
            title: @json(__('Delete this job card?')),
            text: @json(__('This moves the card and everyone in it to Trash — it is not destroyed, and can be restored from there.')),
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: @json(__('Yes, delete it')),
            cancelButtonText: @json(__('Cancel'))
        }).then((result) => {
            if (!result.isConfirmed) return;
            fetch(`/workflow/order/${orderId}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({ icon: 'success', title: @json(__('Job card deleted')), timer: 1500, showConfirmButton: false })
                        .then(() => window.location.reload());
                } else {
                    Swal.fire('Error', data.message || 'Failed', 'error');
                }
            })
            .catch(err => Swal.fire('Error', err.message, 'error'));
        });
    };

    // Order custom fields drawer — implementation อยู่ใน production/partials/order_fields_drawer.blade.php

    // --- Global Toggle Cancelled ---
    window.toggleGlobalCancelled = function() {
        const urlParams = new URLSearchParams(window.location.search);
        const currentHide = urlParams.has('hide_cancelled') ? urlParams.get('hide_cancelled') : '1';
        if (currentHide === '1') {
            urlParams.set('hide_cancelled', '0');
        } else {
            urlParams.set('hide_cancelled', '1');
        }
        window.location.search = urlParams.toString();
    }

    // --- Step Management JS now lives in components/manage-steps-scripts.blade.php
    //     (shared by Pre-Production/Workflow/Registration/Renewal), included via
    //     the manage-steps-modal component above. ---

    // --- Dynamic Numbering ---
    // DEPRECATED: CSS Counters are now used for robust numbering.
    // function updateSequenceNumbers() { ... }

    // --- Lazy Load Accordion ---
    const loadedOrders = {};

    // Extracted from the show.bs.collapse listener below so the team-filter
    // flaps can also trigger a (re)load without waiting for the accordion's
    // own event — same URL-building logic either way.
    window.loadOrderEmployees = function(orderId, teamFilter) {
        const container = document.getElementById(`order-content-${orderId}`);
        if (!container) return;

        const baseUrl = `{{ route('workflow.index') }}/${orderId}/items`;
        const url = new URL(baseUrl, window.location.origin);
        const currentParams = new URLSearchParams(window.location.search);
        currentParams.forEach((value, key) => url.searchParams.append(key, value));

        const teams = teamFilter !== undefined ? teamFilter : ((window.orderTeamFilters && window.orderTeamFilters[orderId]) || []);
        teams.forEach(name => url.searchParams.append('team_filter[]', name));

        fetch(url)
        .then(res => res.text())
        .then(html => {
            container.innerHTML = html;
            loadedOrders[orderId] = true;
            if(window.refreshGlobalSelectionUI) window.refreshGlobalSelectionUI();
        })
        .catch(err => {
            container.innerHTML = '<div class="text-danger text-center py-3">Failed to load items.</div>';
        });
    };

    document.getElementById('workflowAccordion').addEventListener('show.bs.collapse', function (e) {
        if (e.target.classList.contains('accordion-collapse')) {
            const orderId = e.target.id.replace('collapse-', '');

            if (!loadedOrders[orderId]) {
                window.loadOrderEmployees(orderId);
            } else {
                 if(window.refreshGlobalSelectionUI) setTimeout(window.refreshGlobalSelectionUI, 100);
            }
        }
    });

    // --- Team filter "flaps" (per-order, multi-select OR) ---
    window.orderTeamFilters = window.orderTeamFilters || {};

    const TEAM_PILL_BASE = 'min-width:max-content;font-size:0.85rem;font-weight:600;';
    const TEAM_PILL_INACTIVE = TEAM_PILL_BASE + 'background:#f3e8ff;border:1px solid #c084fc;color:#6b21a8;';
    const TEAM_PILL_ACTIVE = TEAM_PILL_BASE + 'background:#9333ea;border:1px solid #7e22ce;color:#fff;';

    window.toggleOrderTeamFilter = function(orderId, teamName, btn) {
        const list = window.orderTeamFilters[orderId] = window.orderTeamFilters[orderId] || [];
        const idx = list.indexOf(teamName);
        if (idx === -1) {
            list.push(teamName);
            btn.style.cssText = TEAM_PILL_ACTIVE;
        } else {
            list.splice(idx, 1);
            btn.style.cssText = TEAM_PILL_INACTIVE;
        }

        window.loadOrderEmployees(orderId, list);

        const collapseEl = document.getElementById(`collapse-${orderId}`);
        if (collapseEl && !collapseEl.classList.contains('show')) {
            bootstrap.Collapse.getOrCreateInstance(collapseEl).show();
        }
    };

    // Rebuilds one order's flap row from a fresh team-name list — called
    // after the "manage teams" modal renames/deletes a team, so the flaps
    // never go stale without a full page reload.
    window.renderOrderTeamFlaps = function(orderId, names) {
        const container = document.getElementById(`team-filter-flaps-${orderId}`);
        if (!container) return;

        if (window.orderTeamFilters[orderId]) {
            window.orderTeamFilters[orderId] = window.orderTeamFilters[orderId].filter(n => names.includes(n));
        }
        const activeNames = window.orderTeamFilters[orderId] || [];

        container.innerHTML = '';
        container.style.display = names.length ? '' : 'none';

        const row = document.createElement('div');
        row.className = 'd-flex flex-nowrap align-items-center gap-2';

        const label = document.createElement('span');
        label.className = 'd-inline-flex align-items-center text-muted flex-shrink-0';
        label.style.fontSize = '0.78rem';
        label.innerHTML = '<i class="bi bi-people-fill me-1"></i>{{ __('Team') }}:';
        row.appendChild(label);

        names.forEach(name => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn d-inline-flex align-items-center rounded-pill px-3 py-1 gap-1 flex-shrink-0 team-filter-flap';
            btn.style.cssText = activeNames.includes(name) ? TEAM_PILL_ACTIVE : TEAM_PILL_INACTIVE;
            btn.dataset.teamName = name;
            btn.innerHTML = '<i class="bi bi-people-fill"></i>' + name;
            btn.onclick = () => window.toggleOrderTeamFilter(orderId, name, btn);
            row.appendChild(btn);
        });
        const gearBtn = document.createElement('button');
        gearBtn.type = 'button';
        gearBtn.className = 'btn btn-sm btn-outline-secondary rounded-pill px-2 py-1 flex-shrink-0';
        gearBtn.title = '{{ __('Manage Teams') }}';
        gearBtn.innerHTML = '<i class="bi bi-gear-fill"></i>';
        gearBtn.onclick = () => window.openManageTeamsForOrder(orderId);
        row.appendChild(gearBtn);

        container.appendChild(row);

        if (loadedOrders[orderId]) {
            window.loadOrderEmployees(orderId);
        }
    };

    // After expansion completes (and the previous card has fully collapsed,
    // shifting the layout), focus the heading of the just-opened card so
    // the user doesn't need to scroll up to find it.
    document.getElementById('workflowAccordion')?.addEventListener('shown.bs.collapse', function (e) {
        if (!e.target.classList.contains('accordion-collapse')) return;
        const headingId = e.target.getAttribute('aria-labelledby');
        const heading = headingId ? document.getElementById(headingId) : null;
        if (heading) {
            heading.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });

    // --- Filter Logic ---
    const currentStepFilter = @json(request('filter'));

    document.addEventListener('DOMContentLoaded', function() {
        if (currentStepFilter) {
            if (currentStepFilter === 'not_started') document.getElementById('filter-not-started')?.classList.add('filter-active');
            else if (currentStepFilter === 'cancelled') document.getElementById('filter-cancelled')?.classList.add('filter-active');
            else if (currentStepFilter === 'completed') document.getElementById('filter-completed')?.classList.add('filter-active');
            else {
                const pill = document.getElementById(`filter-step-${currentStepFilter}`);
                if (pill) pill.classList.add('filter-active');
            }
        }

    // Initial Batch Stats Load
    setTimeout(loadBatchStats, 500);
});

window.loadBatchStats = function() {
    const orderIds = Array.from(document.querySelectorAll('.production-order-card-container'))
        .map(container => {
            const btn = container.querySelector('[data-bs-target^="#collapse-"]');
            if (btn) {
                const target = btn.getAttribute('data-bs-target');
                if (target) {
                    return target.replace('#collapse-', '');
                }
            }
            return null;
        })
        .filter(id => id !== null);

    if (orderIds.length === 0) return;

    fetch('{{ route("workflow.stats.batch") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify({
            order_ids: orderIds,
            tab: '{{ $activeTab->slug ?? "" }}'
        })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success && data.stats) {
            for (const [orderId, stats] of Object.entries(data.stats)) {
                updateOrderHeaderStats(orderId, stats);
                // Also update the active state (grayscale or not)
                const card = document.getElementById(`heading-${orderId}`).closest('.production-order-card');
                if (card) {
                    if (stats.active_items_count > 0) {
                        card.classList.remove('grayscale-mode');
                    } else {
                        card.classList.add('grayscale-mode');
                    }
                }
            }
        }
    })
    .catch(err => console.error('Failed to load batch stats:', err));
};

    window.toggleFilter = function(filterKey) {
        const url = new URL(window.location.href);
        const currentFilter = url.searchParams.get('filter');

        if (currentFilter == filterKey) {
            url.searchParams.delete('filter');
        } else {
            url.searchParams.set('filter', filterKey);
        }
        window.location.href = url.toString();
    }

    // --- Employer-level Select All ---
    // Fetches the full eligible employee list straight from the server (see
    // window.smartEmployerSelectAll) so every eligible employee under this
    // order is selected even if its card was never expanded.
    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('employer-select-all')) {
            if (!e.isTrusted) return;
            const orderId = e.target.dataset.employerId;
            const endpoint = `/workflow/order/${orderId}/select-all-ids`;
            window.smartEmployerSelectAll(e.target, endpoint, { supportsLockedCompleted: false, teams: (window.orderTeamFilters && window.orderTeamFilters[orderId]) || [] });
        }
    });

    // --- Sync Employer Select All state when individual employees change ---
    function updateEmployerCheckboxesState() {
        document.querySelectorAll('.employer-select-all').forEach(masterCb => {
            const orderId = masterCb.dataset.employerId;
            const container = document.getElementById(`order-content-${orderId}`);
            if (!container) return;
            // This order's card was never expanded — nothing rendered here to
            // sync from, so don't touch a state that smartEmployerSelectAll()
            // (see _app_scripts.blade.php) may have just set from the server.
            if (!loadedOrders[orderId]) return;

            const allCheckboxes = container.querySelectorAll('.employee-checkbox');
            // Filter only relevant ones (pending & visible) to check against
            const relevantCheckboxes = Array.from(allCheckboxes).filter(cb => {
                const cw = cb.closest('.item-card-wrapper') || cb.closest('.employee-card-wrapper');
                const isHidden = cw && (cw.classList.contains('d-none') || cw.classList.contains('hide-cancelled'));
                const status = cw ? cw.dataset.status : '';
                const isTerminated = cw && cw.dataset.terminated === 'true';
                const isSelectable = !['completed', 'cancelled', 'registration_cancelled', 'renewal_cancelled'].includes(status) && !isTerminated;
                return !isHidden && isSelectable;
            });

            if (relevantCheckboxes.length > 0) {
                const allChecked = relevantCheckboxes.every(cb => cb.checked);
                masterCb.checked = allChecked;
                masterCb.indeterminate = !allChecked && relevantCheckboxes.some(cb => cb.checked);
            } else {
                masterCb.checked = false;
                masterCb.indeterminate = false;
            }
        });
    }

    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('employee-checkbox')) {
            updateEmployerCheckboxesState();
        }
    });

    document.addEventListener('global-selection-updated', function() {
        updateEmployerCheckboxesState();
    });

    // --- Bulk Actions ---
    document.getElementById('bulk-advanced-export-btn')?.addEventListener('click', function(e) {
        e.preventDefault();
        const selected = window.getGlobalSelectedIds();
        if (selected.length === 0) {
            showToast('{{ __('Please select employees first.') }}', 'danger');
            return;
        }
        document.getElementById('export_employee_ids').value = JSON.stringify(selected);
        if (document.getElementById('export_source_menu')) {
            document.getElementById('export_source_menu').value = 'workflow';
        }
        new bootstrap.Modal(document.getElementById('advancedExportModal')).show();
    });

    document.getElementById('bulk-download-btn')?.addEventListener('click', function(e) {
        e.preventDefault();
        const selected = window.getGlobalSelectedIds();
        if (selected.length === 0) {
            showToast('{{ __('Please select employees first.') }}', 'danger');
            return;
        }
        if (window.openBulkDownloadModal) window.openBulkDownloadModal(selected);
    });

    document.getElementById('bulk-generate-pdf-btn')?.addEventListener('click', function(e) {
        e.preventDefault();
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

    document.getElementById('bulk-advanced-edit-btn')?.addEventListener('click', function(e) {
        e.preventDefault();
        const selected = window.getGlobalSelectedIds();
        if (selected.length === 0) {
            showToast('{{ __('Please select employees first.') }}', 'danger');
            return;
        }
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '{{ route('employees.bulk_edit.select_fields') }}';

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

    // --- Toggle Step API (Updated for Button) ---
    // Tab 5: tick / untick a step on the employer card → every in-progress
    // employee on it gets the same step (WorkflowController::toggleCardStep()).
    window.toggleCardStep = function(orderId, stepId, btn) {
        const completed = btn.dataset.done !== '1';
        btn.disabled = true;
        fetch(`/workflow/order/${orderId}/card-step-toggle`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ step_id: stepId, completed: completed })
        })
        .then(res => res.json().then(data => ({ ok: res.ok, data })))
        .then(({ ok, data }) => {
            btn.disabled = false;
            if (!ok || !data.success) { appToast(data.message || 'Error', 'error'); return; }
            btn.dataset.done = completed ? '1' : '0';
            btn.classList.toggle('btn-success', completed);
            btn.classList.toggle('text-white', completed);
            btn.classList.toggle('btn-light', !completed);
            btn.classList.toggle('border', !completed);
            btn.classList.toggle('text-secondary', !completed);
            const icon = btn.querySelector('i');
            if (completed && !icon) btn.insertAdjacentHTML('beforeend', ' <i class="bi bi-check-circle-fill ms-1"></i>');
            if (!completed && icon) icon.remove();
            // mirror the step on every employee card already shown
            (data.item_ids || []).forEach(itemId => {
                const b = document.querySelector(`.step-btn-${itemId}-${stepId}`);
                if (!b) return;
                b.classList.toggle('btn-success', completed);
                b.classList.toggle('text-white', completed);
                b.classList.toggle('btn-light', !completed);
                b.classList.toggle('border', !completed);
                b.classList.toggle('text-secondary', !completed);
                const i = b.querySelector('i');
                if (completed && !i) b.insertAdjacentHTML('beforeend', ' <i class="bi bi-check-circle-fill ms-1"></i>');
                if (!completed && i) i.remove();
            });
            if (data.order_stats) updateOrderHeaderStats(orderId, data.order_stats);
            if (data.tab_stats) updateGlobalStats(data.tab_stats);
        })
        .catch(() => { btn.disabled = false; appToast('Error', 'error'); });
    };

    window.toggleWorkStep = function(itemId, stepId, completed) {
        // Toggle UI immediately (Optimistic)
        const btn = document.querySelector(`.step-btn-${itemId}-${stepId}`);
        if(btn) {
            // Simple toggle visual
            if(completed) {
                btn.classList.remove('btn-light', 'text-secondary', 'border');
                btn.classList.add('btn-success', 'text-white');
                 if(!btn.innerHTML.includes('bi-check')) btn.innerHTML += ' <i class="bi bi-check-circle-fill ms-1"></i>';
                btn.setAttribute('onclick', `toggleWorkStep(${itemId}, ${stepId}, false)`);
            } else {
                btn.classList.add('btn-light', 'text-secondary', 'border');
                btn.classList.remove('btn-success', 'text-white');
                 const icon = btn.querySelector('i');
                if(icon) icon.remove();
                btn.setAttribute('onclick', `toggleWorkStep(${itemId}, ${stepId}, true)`);
            }
        }

        fetch(`/workflow/item/${itemId}/step-toggle`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ step_id: stepId, completed: completed })
        })
        .then(res => res.json())
        .then(data => {
            if(!data.success) {
                // Revert
                location.reload();
            } else {
                if (data.order_stats) {
                    // Find order ID
                    const card = document.getElementById(`item-card-${itemId}`);
                    if (card) {
                        const wrapper = card.closest('.order-content-wrapper');
                        if (wrapper) {
                            const orderId = wrapper.id.replace('order-content-', '');
                            updateOrderHeaderStats(orderId, data.order_stats);
                        }
                    }
                }
                if (data.tab_stats) {
                    updateGlobalStats(data.tab_stats);
                }
            }
        })
        .catch(err => {
            console.error(err);
        });
    }

    window.updateGlobalStats = function(stats) {
        if (!stats) return;

        const setHtml = (id, html) => {
            const el = document.getElementById(id);
            if(el) el.innerHTML = html;
        };

        const setText = (selector, text) => {
            const el = document.querySelector(selector);
            if(el) el.innerText = text;
        };

        setHtml('stats-total-employees', stats.total_employees);
        setHtml('stats-total-projects', stats.total_projects);
        setText('#filter-not-started h1', stats.not_started);
        setText('#filter-cancelled h1', stats.cancelled);
        setText('#filter-completed h1', stats.completed);

        // Global Progress
        if (stats.step_stats) {
            for (const [stepId, count] of Object.entries(stats.step_stats)) {
                const badge = document.querySelector(`#filter-step-${stepId} .stat-badge`);
                if (badge) {
                    badge.innerText = count;
                    if (count > 0) {
                        badge.classList.remove('bg-secondary', 'bg-opacity-50', 'text-white');
                        badge.classList.add('bg-success');
                    } else {
                        badge.classList.add('bg-secondary', 'bg-opacity-50', 'text-white');
                        badge.classList.remove('bg-success');
                    }
                }
            }
        }
    }

    function updateOrderHeaderStats(orderId, stats) {
        if (!stats) return;

        const setText = (id, text) => {
            const el = document.getElementById(id);
            if(el) el.innerText = text;
        };

        setText(`order-${orderId}-total`, stats.total);
        setText(`order-${orderId}-pending`, stats.not_started);
        setText(`order-${orderId}-completed`, stats.completed);
        setText(`order-${orderId}-cancelled`, stats.cancelled);

        // Steps
        if (stats.step_stats) {
            for (const [stepId, count] of Object.entries(stats.step_stats)) {
                const badge = document.getElementById(`order-${orderId}-step-${stepId}`);
                if (badge) {
                    badge.innerText = count;
                    if (count > 0) {
                        badge.classList.remove('bg-secondary', 'bg-opacity-25', 'text-muted');
                        badge.classList.add('bg-success', 'text-white');
                    } else {
                        badge.classList.add('bg-secondary', 'bg-opacity-25', 'text-muted');
                        badge.classList.remove('bg-success', 'text-white');
                    }
                }
            }
        }
    }

    // --- Helper to Refresh Order Content (List) ---
    window.refreshOrderContent = function(orderId) {
        const container = document.getElementById(`order-content-${orderId}`);
        if (container) {
            // Keep min-height to prevent jitter
            container.style.minHeight = container.offsetHeight + 'px';
            container.style.opacity = '0.5';

            const baseUrl = `{{ route('workflow.index') }}/${orderId}/items`;
            const url = new URL(baseUrl, window.location.origin);
            const currentParams = new URLSearchParams(window.location.search);
            currentParams.forEach((value, key) => url.searchParams.append(key, value));

            // Returned so callers that need to re-scan this container's DOM
            // afterward (e.g. the "Manage Team" modal reopening to rescan
            // group headers post-rename/-delete) can wait for it instead of
            // racing ahead and reading the pre-refresh content.
            return fetch(url)
            .then(res => res.text())
            .then(html => {
                container.innerHTML = html;
                container.style.opacity = '1';
                container.style.minHeight = '';
                if(window.refreshGlobalSelectionUI) window.refreshGlobalSelectionUI();
            });
        }
        return Promise.resolve();
    };

    // --- Helper to Refresh Card ---
    window.refreshItemCard = function(itemId) {
        fetch(`/workflow/item/${itemId}/card`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => res.json())
        .then(data => {
            if(data.html) {
                const card = document.getElementById(`item-card-${itemId}`);
                if(card) {
                    card.outerHTML = data.html;
                }
            }
        });
    }

    // --- Helper to Remove Card ---
    window.removeItemCard = function(itemId) {
        const card = document.getElementById(`item-card-${itemId}`);
        if(card) {
            card.style.transition = 'all 0.3s ease';
            card.style.opacity = '0';
            card.style.transform = 'scale(0.95)';
            setTimeout(() => {
                card.remove();
            }, 300);
        }
    }

    // --- New Features JS ---
    window.toggleCancelled = function(orderId, btn) {
        const container = document.getElementById(`order-content-${orderId}`);
        const icon = btn.querySelector('i');
        const isHidden = btn.dataset.hidden === "true";

        if (isHidden) {
            // Show them
            container.classList.remove('hide-cancelled');
            btn.dataset.hidden = "false";
            icon.classList.remove('bi-eye');
            icon.classList.add('bi-eye-slash');
        } else {
            // Hide them
            container.classList.add('hide-cancelled');
            btn.dataset.hidden = "true";
            icon.classList.remove('bi-eye-slash');
            icon.classList.add('bi-eye');
        }
    }

    window.openHistoryModal = function(orderId) {
        const modal = new bootstrap.Modal(document.getElementById('historyModal'));
        modal.show();

        // month / date / search filters: public/js/history-filter.js
        HistoryPanel.open(document.getElementById('historyModalBody'), `/workflow/${orderId}/history`);
    }

    // --- Item Actions ---
    window.sendBackToPreProduction = function(itemId) {
        Swal.fire({
            title: '{{ __("Send Back to Preparation?") }}',
            text: '{{ __("Employee will be moved back to Pre-Production list.") }}',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '{{ __("Yes, Send Back") }}',
            confirmButtonColor: '#0dcaf0'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch(`/workflow/item/${itemId}/send-back`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        // Remove card from UI
                        const card = document.getElementById(`item-card-${itemId}`);
                        const wrapper = card.closest('.order-content-wrapper');
                        card.remove();

                        // Check if wrapper is empty
                        if(wrapper && wrapper.querySelectorAll('.item-card-wrapper').length === 0) {
                            const orderCard = wrapper.closest('.production-order-card');
                            if(orderCard) {
                                orderCard.classList.add('grayscale-mode');
                            }
                        }

                        Swal.fire('{{ __("Sent Back!") }}', '{{ __("Employee moved to Pre-Production.") }}', 'success');

                        if(data.order_stats) {
                             if(wrapper) {
                                 const orderId = wrapper.id.replace('order-content-', '');
                                 updateOrderHeaderStats(orderId, data.order_stats);
                             }
                        }
                    } else {
                        Swal.fire('{{ __("Error") }}', data.message || '{{ __("Failed to send back.") }}', 'error');
                    }
                });
            }
        });
    }

    window.finalizeItem = function(itemId) {
        Swal.fire({
            title: '{{ __("Complete Item?") }}',
            text: '{{ __("Mark as completed?") }}',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: '{{ __("Yes") }}'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch(`/workflow/item/${itemId}/finalize`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                })
                .then(res => res.json().then(data => ({status: res.status, data})))
                .then(({status, data}) => {
                    // Handle validation error specifically — notify_out date required
                    if (status === 422 && data.code === 'NOTIFY_OUT_DATE_REQUIRED') {
                        Swal.fire({
                            icon: 'warning',
                            title: '{{ __("ต้องระบุวันแจ้งออกก่อน") }}',
                            html: data.message + '<br><small class="text-muted">{{ __("คลิกที่ช่อง วันแจ้งออก ในการ์ดลูกจ้าง เพื่อกรอกข้อมูล") }}</small>',
                            confirmButtonText: 'ตกลง'
                        });
                        return;
                    }
                    if(data.success) {
                        // Refresh card to show "Saved/Completed" state (Green/Flat)
                        refreshItemCard(itemId);

                        Swal.fire({
                            icon: 'success',
                            title: '{{ __("Finished") }}',
                            text: '{{ __("Item marked as completed.") }}',
                            timer: 1500,
                            showConfirmButton: false
                        });

                        if(data.order_stats) {
                             const card = document.getElementById(`item-card-${itemId}`);
                             if(card) {
                                 const wrapper = card.closest('.order-content-wrapper');
                                 if(wrapper) {
                                     const orderId = wrapper.id.replace('order-content-', '');
                                     updateOrderHeaderStats(orderId, data.order_stats);
                                 }
                             }
                        }
                    } else {
                         Swal.fire('Error', data.message || '{{ __("Something went wrong") }}', 'error');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire('Error', '{{ __("Failed to save data.") }}', 'error');
                });
            }
        });
    }

    window.cancelItem = function(itemId) {
        Swal.fire({
            title: '{{ __("Cancel Item?") }}',
            text: '{{ __("Mark as cancelled?") }}',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: '{{ __("Yes") }}'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch(`/workflow/item/${itemId}/cancel`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        // Refresh card to show "Cancelled" state (Gray/Flat)
                        refreshItemCard(itemId);

                        Swal.fire({
                            icon: 'success',
                            title: '{{ __("Cancelled") }}',
                            text: '{{ __("Item cancelled.") }}',
                            timer: 1500,
                            showConfirmButton: false
                        });

                        if(data.order_stats) {
                             const card = document.getElementById(`item-card-${itemId}`);
                             if(card) {
                                 const wrapper = card.closest('.order-content-wrapper');
                                 if(wrapper) {
                                     const orderId = wrapper.id.replace('order-content-', '');
                                     updateOrderHeaderStats(orderId, data.order_stats);
                                 }
                             }
                        }
                    }
                });
            }
        });
    }

    window.restoreItem = function(itemId) {
        Swal.fire({
            title: '{{ __("Restore Item?") }}',
            text: '{{ __("Restore to pending state?") }}',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '{{ __("Yes") }}'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch(`/workflow/item/${itemId}/restore`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                         refreshItemCard(itemId);
                         Swal.fire({
                            icon: 'success',
                            title: '{{ __("Restored") }}',
                            text: '{{ __("Item restored.") }}',
                            timer: 1500,
                            showConfirmButton: false
                        });

                        if(data.order_stats) {
                             const card = document.getElementById(`item-card-${itemId}`);
                             if(card) {
                                 const wrapper = card.closest('.order-content-wrapper');
                                 if(wrapper) {
                                     const orderId = wrapper.id.replace('order-content-', '');
                                     updateOrderHeaderStats(orderId, data.order_stats);
                                 }
                             }
                        }
                    }
                });
            }
        });
    }

    // Tab 5: take the employee off the card → back to the "Add Employees" list
    // (WorkflowController::notifyInReportReturnItem()). The page reloads so the
    // card's shared step buttons are worked out again (keep-position.js puts it back in place).
    window.returnNotifyInReportItem = function(itemId) {
        appConfirm(@json(__('This employee leaves this card and goes back to the list of finished change-employer employees — they can be added again to this card or a new one. Nothing is cancelled.')), {
            title: @json(__('Return to list?')),
            confirmText: @json(__('Return to list')),
        }).then((ok) => {
            if (!ok) return;
            fetch(@json(url('workflow/notify-in-report/item')) + '/' + itemId + '/return', {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            })
            .then(r => r.json().then(d => ({ ok: r.ok, d })))
            .then(({ ok, d }) => {
                if (!ok || !d.success) { appToast(d.message || 'Error', 'error'); return; }
                removeItemCard(itemId);
                appToast(d.message, 'success');
                setTimeout(() => location.reload(), 800);
            })
            .catch(() => appToast('Error', 'error'));
        });
    }

    window.deleteItem = function(itemId) {
        Swal.fire({
            title: '{{ __("Delete Item?") }}',
            text: '{{ __("This cannot be undone.") }}',
            icon: 'error',
            showCancelButton: true,
            confirmButtonText: '{{ __("Delete") }}',
            confirmButtonColor: '#d33'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch(`/workflow/item/${itemId}`, {
                    method: 'DELETE',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        removeItemCard(itemId);
                    }
                });
            }
        });
    }

    // --- Notification Settings JS ---
    window.saveNotificationSettings = function() {
        if(!activeTabId) return;
        const days = document.getElementById('notifyDaysInput').value;

        fetch(`/workflow/settings/${activeTabId}/notification`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ notify_days_advance: days })
        })
        .then(res => res.json())
        .then(data => {
            if(data.success) {
                bootstrap.Modal.getInstance(document.getElementById('notificationSettingsModal')).hide();
                Swal.fire('{{ __('Saved') }}', '{{ __('Settings updated.') }}', 'success');
            }
        });
    }

    // --- Manage Team JS (Workflow Batch) ---
    // Builds one rename/delete chip for the "Existing Teams" list — shared
    // by openManageTeamModal() (per-item assign flow) and
    // openManageTeamsForOrder() (the flap row's gear button, manage-only).
    function buildWorkflowTeamChip(orderId, name, nameInput) {
        const group = document.createElement('div');
        group.className = 'btn-group';

        const badge = document.createElement('button');
        badge.className = 'btn btn-sm btn-outline-secondary rounded-start-pill px-3';
        badge.type = 'button';
        badge.innerText = name;
        badge.title = '{{ __('Click to select this team') }}';
        badge.onclick = () => { if (nameInput) nameInput.value = name; };
        group.appendChild(badge);

        const renameBtn = document.createElement('button');
        renameBtn.className = 'btn btn-sm btn-outline-secondary px-2';
        renameBtn.type = 'button';
        renameBtn.title = '{{ __('Rename team') }}';
        renameBtn.innerHTML = '<i class="bi bi-pencil-fill"></i>';
        renameBtn.onclick = () => window.renameTeamPill(orderId, name);
        group.appendChild(renameBtn);

        const deleteBtn = document.createElement('button');
        deleteBtn.className = 'btn btn-sm btn-outline-danger rounded-end-pill px-2';
        deleteBtn.type = 'button';
        deleteBtn.title = '{{ __('Delete team') }}';
        deleteBtn.innerHTML = '<i class="bi bi-trash-fill"></i>';
        deleteBtn.onclick = () => window.deleteTeamPill(orderId, name);
        group.appendChild(deleteBtn);

        return group;
    }

    window.openManageTeamModal = function(itemId, btn) {
        const groupName = btn.dataset.groupName || '';
        const orderId = btn.dataset.orderId;

        document.getElementById('team_item_id').value = itemId;
        const nameInput = document.getElementById('workflow_team_name');
        nameInput.value = groupName;
        document.getElementById('team-assign-section').classList.remove('d-none');
        document.getElementById('team-assign-footer-buttons').classList.remove('d-none');

        // Existing Teams (Scan DOM)
        const wrapper = document.getElementById('existing-teams-wrapper');
        const list = document.getElementById('existing-teams-list');
        list.innerHTML = '';
        wrapper.classList.add('d-none');

        if(orderId) {
            const container = document.getElementById(`order-content-${orderId}`);
            if(container) {
                // Find group headers (h6.fw-bold.text-dark.mb-0)
                const headers = container.querySelectorAll('h6.fw-bold.text-dark.mb-0');
                const uniqueGroups = new Set();
                headers.forEach(h => uniqueGroups.add(h.innerText.trim()));

                if(uniqueGroups.size > 0) {
                    wrapper.classList.remove('d-none');
                    uniqueGroups.forEach(name => list.appendChild(buildWorkflowTeamChip(orderId, name, nameInput)));
                }
            }
        }

        const modal = new bootstrap.Modal(document.getElementById('manageTeamModal'));
        modal.show();
    }

    // Rebuilds the "Existing Teams" chip list from an already-known names
    // array — used instead of DOM-scanning order-content-{orderId} (which
    // needs a slow network refetch to reflect a just-made change) whenever
    // the names are already available from elsewhere (the flap row).
    function rebuildTeamChipsFromNames(orderId, names, nameInput) {
        const wrapper = document.getElementById('existing-teams-wrapper');
        const list = document.getElementById('existing-teams-list');
        list.innerHTML = '';
        if (names.length > 0) {
            wrapper.classList.remove('d-none');
            names.forEach(name => list.appendChild(buildWorkflowTeamChip(orderId, name, nameInput)));
        } else {
            wrapper.classList.add('d-none');
        }
    }

    // Opened from the team-filter "flaps" row's gear button — manages the
    // order's team list (rename/delete) without assigning any specific
    // item, so the assign section is hidden. Uses the flap row's own
    // already-known team names rather than the DOM-scan openManageTeamModal()
    // relies on, since the order's content may not be loaded into the DOM
    // yet if its accordion panel is collapsed.
    window.openManageTeamsForOrder = function(orderId) {
        document.getElementById('team_item_id').value = '';
        document.getElementById('workflow_team_name').value = '';
        document.getElementById('team-assign-section').classList.add('d-none');
        document.getElementById('team-assign-footer-buttons').classList.add('d-none');

        const flapContainer = document.getElementById(`team-filter-flaps-${orderId}`);
        const names = flapContainer
            ? Array.from(flapContainer.querySelectorAll('.team-filter-flap')).map(b => b.dataset.teamName)
            : [];
        rebuildTeamChipsFromNames(orderId, names, null);

        const modal = new bootstrap.Modal(document.getElementById('manageTeamModal'));
        modal.show();
    }

    // Rename a team/batch across every item that shares it in this order —
    // see WorkflowController::renameGroup(). Refreshes both the pill list
    // (by re-opening the modal for the same item) and the on-screen group
    // headers via refreshOrderContent().
    window.renameTeamPill = function(orderId, oldName) {
        Swal.fire({
            title: '{{ __('Rename team') }}',
            input: 'text',
            inputValue: oldName,
            showCancelButton: true,
            confirmButtonText: '{{ __('Save') }}',
            cancelButtonText: '{{ __('Cancel') }}',
            inputValidator: (value) => {
                if (!value || !value.trim()) return '{{ __('Please enter a team name') }}';
            }
        }).then((result) => {
            if (!result.isConfirmed) return;
            fetch(`/workflow/order/${orderId}/team/rename`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ old_name: oldName, new_name: result.value.trim() })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const newName = result.value.trim();
                    const flapContainer = document.getElementById(`team-filter-flaps-${orderId}`);
                    const updatedNames = flapContainer
                        ? Array.from(flapContainer.querySelectorAll('.team-filter-flap')).map(b => b.dataset.teamName).map(n => n === oldName ? newName : n)
                        : [];
                    if (flapContainer) {
                        window.renderOrderTeamFlaps(orderId, updatedNames);
                    }

                    // Rebuilt from the names we already know (same source
                    // as the flap row) instead of DOM-scanning
                    // order-content-{orderId} — that scan only reflects
                    // the rename once the background refresh below
                    // finishes, which on a slow connection can take far
                    // longer than this modal should ever wait.
                    const nameInput = document.getElementById('workflow_team_name');
                    if (nameInput.value === oldName) nameInput.value = newName;
                    rebuildTeamChipsFromNames(orderId, updatedNames, nameInput);

                    // Keeps the item list's own group headers in sync —
                    // not awaited, nothing here depends on it finishing.
                    refreshOrderContent(orderId);

                    Swal.fire({ icon: 'success', title: '{{ __('Saved') }}', timer: 1200, showConfirmButton: false });
                } else {
                    Swal.fire('{{ __('Error') }}', data.message || '{{ __('Failed to rename team.') }}', 'error');
                }
            });
        });
    }

    // Delete a team/batch label across every item that shares it in this
    // order — see WorkflowController::deleteGroup(). Only clears the
    // group_name label; employees/items themselves are never touched.
    window.deleteTeamPill = function(orderId, groupName) {
        Swal.fire({
            icon: 'warning',
            title: '{{ __('Delete this team?') }}',
            text: '{{ __('This only removes the team label. Employees will NOT be deleted.') }}',
            showCancelButton: true,
            confirmButtonText: '{{ __('Delete') }}',
            confirmButtonColor: '#dc3545',
            cancelButtonText: '{{ __('Cancel') }}'
        }).then((result) => {
            if (!result.isConfirmed) return;
            fetch(`/workflow/order/${orderId}/team/delete`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ name: groupName })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const flapContainer = document.getElementById(`team-filter-flaps-${orderId}`);
                    const updatedNames = flapContainer
                        ? Array.from(flapContainer.querySelectorAll('.team-filter-flap')).map(b => b.dataset.teamName).filter(n => n !== groupName)
                        : [];
                    if (flapContainer) {
                        window.renderOrderTeamFlaps(orderId, updatedNames);
                    }

                    const nameInput = document.getElementById('workflow_team_name');
                    if (nameInput.value === groupName) nameInput.value = '';
                    rebuildTeamChipsFromNames(orderId, updatedNames, nameInput);

                    refreshOrderContent(orderId);

                    Swal.fire({ icon: 'success', title: '{{ __('Deleted') }}', timer: 1200, showConfirmButton: false });
                } else {
                    Swal.fire('{{ __('Error') }}', data.message || '{{ __('Failed to delete team.') }}', 'error');
                }
            });
        });
    }

    // Clear the currently-open item's team back to "no team" — just
    // blanks the name field and reuses saveItemTeam()'s existing save/
    // refresh flow, same endpoint (empty group_name is treated as no
    // team everywhere: grouping, headers, the "existing teams" pill scan).
    window.clearItemTeam = function() {
        document.getElementById('workflow_team_name').value = '';
        saveItemTeam();
    }

    window.saveItemTeam = function() {
        const itemId = document.getElementById('team_item_id').value;
        const groupName = document.getElementById('workflow_team_name').value;

        fetch(`/workflow/item/${itemId}/group`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ group_name: groupName })
        })
        .then(res => res.json())
        .then(data => {
            if(data.success) {
                bootstrap.Modal.getInstance(document.getElementById('manageTeamModal')).hide();
                Swal.fire({
                    icon: 'success',
                    title: '{{ __('Saved') }}',
                    text: '{{ __('Team assigned successfully.') }}',
                    timer: 1500,
                    showConfirmButton: false
                });

                // Update UI: Reload the order items to reflect new grouping
                // Find Order ID
                const card = document.getElementById(`item-card-${itemId}`);
                if (card) {
                    const wrapper = card.closest('.order-content-wrapper');
                    if (wrapper) {
                        const orderId = wrapper.id.replace('order-content-', '');
                        refreshOrderContent(orderId);

                        // A brand-new team name changes which flaps this
                        // order should show — append it if not already there.
                        if (groupName) {
                            const flapContainer = document.getElementById(`team-filter-flaps-${orderId}`);
                            if (flapContainer) {
                                const currentNames = Array.from(flapContainer.querySelectorAll('.team-filter-flap')).map(b => b.dataset.teamName);
                                if (!currentNames.includes(groupName)) {
                                    window.renderOrderTeamFlaps(orderId, [...currentNames, groupName].sort());
                                }
                            }
                        }
                    }
                }
            } else {
                 Swal.fire('{{ __('Error') }}', data.message || '{{ __('Failed to assign team.') }}', 'error');
            }
        });
    }

    // --- Operator Toggle ---
    window.toggleOperator = function(itemId, btn, currentOperatorId, customOperatorName, url) {
        // Shared operator picker — partials/_operator_picker.blade.php (same in every menu).
        // Workflow item cards pass the item id; the shared employee card used
        // in order listings passes its own item's URL (first arg = employee id).
        window.assignOperator({
            url: url || `/workflow/item/${itemId}/toggle-operator`,
            currentId: currentOperatorId || '',
            currentCustom: customOperatorName || '',
            button: btn,
            onSaved: () => { if (!url && document.getElementById(`item-card-${itemId}`)) refreshItemCard(itemId); },
        });
    }

    // --- Trash Feature ---
    window.loadTrashContent = function(url) {
        const body = document.getElementById('trashModalBody');
        body.innerHTML = '<div class="d-flex justify-content-center py-5"><div class="spinner-border text-danger" role="status"></div></div>';

        fetch(url || '{{ route("workflow.trash") }}')
            .then(res => res.text())
            .then(html => {
                body.innerHTML = html;
            })
            .catch(err => {
                body.innerHTML = '<div class="text-danger text-center p-4">Failed to load trash.</div>';
            });
    }

    window.openTrashModal = function() {
        const el = document.getElementById('trashModal');
        const modal = new bootstrap.Modal(el);
        modal.show();
        loadTrashContent();
    }

    window.restoreTrashItem = function(id) {
        Swal.fire({
            title: '{{ __("Restore Item?") }}',
            text: '{{ __("Restore this item from trash?") }}',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: '{{ __("Yes, Restore") }}'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch(`/workflow/trash/${id}/restore`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken }
                })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        // Refresh modal content
                        loadTrashContent();

                        Swal.fire({
                            icon: 'success',
                            title: '{{ __("Restored") }}',
                            text: '{{ __("Item restored successfully.") }}',
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            location.reload();
                        });
                    }
                });
            }
        });
    }

    // Intercept Pagination Clicks inside Trash Modal
    const trashBody = document.getElementById('trashModalBody');
    if (trashBody) {
        trashBody.addEventListener('click', function(e) {
            // Check if clicked element is pagination link or inside one
            const link = e.target.closest('.pagination a, .page-link');
            if (link && link.href) {
                e.preventDefault();
                loadTrashContent(link.href);
            }
        });
    }

    // --- GPS / Deep Linking ---
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        const targetOrderId = urlParams.get('order');
        const targetItemId = urlParams.get('item');
        const highlightEmployeeId = urlParams.get('highlight_employee_id');
        const highlightEmployerId = urlParams.get('highlight_employer_id');

        // Note: Workflow index uses order_id to expand accordions.
        // We will fallback to highlighting by employer id if passed and order is missing.
        let actualOrderId = targetOrderId;
        if (!actualOrderId && highlightEmployerId) {
             const collapseEls = document.querySelectorAll('.accordion-collapse');
             collapseEls.forEach(el => {
                  if (el.getAttribute('data-employer-id') === highlightEmployerId) {
                      actualOrderId = el.id.replace('collapse-', '');
                  }
             });
        }

        if (actualOrderId && (targetItemId || highlightEmployeeId)) {
            const orderHeading = document.getElementById('heading-' + actualOrderId);
            const collapseElement = document.getElementById('collapse-' + actualOrderId);

            if (orderHeading && collapseElement) {
                // Scroll to Order
                setTimeout(() => {
                    orderHeading.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 100);

                // Check if collapsed
                if (!collapseElement.classList.contains('show')) {
                    // Trigger click on the button
                    const btn = orderHeading.querySelector('button[data-bs-toggle="collapse"]');
                    if(btn) btn.click();
                }

                const highlightTarget = (card) => {
                    setTimeout(() => {
                         card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                         const innerCard = card.querySelector('.card') || card;
                         innerCard.classList.add('border-warning', 'border-3', 'shadow-lg');
                         // For Employee cards specifically
                         if (highlightEmployeeId) {
                             innerCard.classList.add('filter-active');
                         }
                         setTimeout(() => {
                             innerCard.classList.remove('border-warning', 'border-3', 'shadow-lg', 'filter-active');
                             innerCard.classList.add('shadow-sm');
                         }, 5000);
                    }, 500);
                };

                // Wait for Item to Load
                const observer = new MutationObserver(function(mutations, obs) {
                    let targetCard = document.getElementById('item-card-' + targetItemId);
                    // If highlighting an employee, look for the employee card inside the item card or on its own depending on the view
                    if (highlightEmployeeId) {
                        const empCard = document.getElementById('employee-card-' + highlightEmployeeId) ||
                                        document.querySelector(`[data-employee-id="${highlightEmployeeId}"]`)?.closest('.employee-card-wrapper') ||
                                        document.querySelector(`[data-employee-id="${highlightEmployeeId}"]`)?.closest('.list-group-item');
                        if (empCard) targetCard = empCard;
                    }

                    if (targetCard) {
                        highlightTarget(targetCard);
                        obs.disconnect();
                    }
                });

                // Start observing the content wrapper
                const contentWrapper = document.getElementById('order-content-' + actualOrderId);
                if (contentWrapper) {
                    observer.observe(contentWrapper, { childList: true, subtree: true });

                    // Fallback check
                    setTimeout(() => {
                         let targetCard = document.getElementById('item-card-' + targetItemId);
                         if (highlightEmployeeId) {
                            const empCard = document.getElementById('employee-card-' + highlightEmployeeId) ||
                                            document.querySelector(`[data-employee-id="${highlightEmployeeId}"]`)?.closest('.employee-card-wrapper') ||
                                            document.querySelector(`[data-employee-id="${highlightEmployeeId}"]`)?.closest('.list-group-item');
                            if (empCard) targetCard = empCard;
                         }

                         if(targetCard) {
                             highlightTarget(targetCard);
                             observer.disconnect();
                         }
                    }, 1500);
                }
            }
        }
    });
</script>
@endpush
