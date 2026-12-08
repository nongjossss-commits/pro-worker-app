@extends('layouts.app')

@section('title', __('Employees cancelled in Registration Resolution'))

@section('content')
@php
    use App\Http\Controllers\Admin\RegistrationCancelledController as RC;
    $originLabels = [
        RC::ORIGIN_ELSEWHERE => [__('Came from elsewhere'), 'bg-warning text-dark', __('Added in another menu (Employees, notify-in / change employer, import) and pulled into Registration Resolution automatically')],
        RC::ORIGIN_REGISTRATION => [__('Added in Registration Resolution'), 'bg-secondary', __('Created with the "Add employee" form of the Registration Resolution menu')],
        RC::ORIGIN_UNKNOWN => [__('Origin unknown'), 'bg-light text-dark border', __('Older than the activity log — check by hand')],
    ];
    $currentOrigin = request('origin');
@endphp
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">{{ __('Employees cancelled in Registration Resolution') }}</h1>
            <p class="text-muted mb-0 small">{{ __('An employee cancelled in Registration Resolution is hidden from the Employees menu and the employer page. Tick the ones who should not be hidden and press "Return to the Employees menu" — they become ordinary employees again (nothing else changes; a Renewal Resolution listing stays).') }}</p>
        </div>
        <span class="badge bg-danger fs-6">{{ $total }}</span>
    </div>

    <form method="GET" class="card card-body mb-3 d-flex flex-row flex-wrap align-items-center gap-2">
        <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" style="max-width: 320px;" placeholder="{{ __('Search employee, employer (name, passport, ID...)') }}">
        <select name="tab" class="form-select form-select-sm" style="max-width: 240px;">
            <option value="">{{ __('All tabs') }}</option>
            @foreach($tabs as $tab)
                <option value="{{ $tab->id }}" @selected((string) request('tab') === (string) $tab->id)>{{ $tab->name }}</option>
            @endforeach
        </select>
        @if($currentOrigin)<input type="hidden" name="origin" value="{{ $currentOrigin }}">@endif
        <button class="btn btn-sm btn-primary"><i class="bi bi-search"></i> {{ __('Search') }}</button>
        @if(request()->hasAny(['q', 'tab', 'origin']))
            <a href="{{ route('admin.registration-cancelled.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Clear') }}</a>
        @endif
        <div class="ms-auto d-flex flex-wrap gap-1">
            @foreach($originLabels as $key => [$label, $class, $hint])
                <a href="{{ request()->fullUrlWithQuery(['origin' => $currentOrigin === $key ? null : $key]) }}"
                   class="btn btn-sm {{ $currentOrigin === $key ? 'btn-dark' : 'btn-outline-secondary' }}" title="{{ $hint }}">
                    {{ $label }} <span class="badge {{ $class }}">{{ $originCounts[$key] }}</span>
                </a>
            @endforeach
        </div>
    </form>

    @if($groups->isEmpty())
        <div class="card"><div class="card-body text-center py-5 text-muted">
            <i class="bi bi-check-circle-fill text-success" style="font-size: 2.5rem;"></i>
            <p class="mt-3 mb-0">{{ __('No cancelled employees found.') }}</p>
        </div></div>
    @else
        {{-- The cards contain their own forms (delete), so they sit outside this form;
             the tick boxes join it with form="rcBulkForm". --}}
        <form method="POST" action="{{ route('admin.registration-cancelled.release') }}" id="rcBulkForm"
              class="d-flex align-items-center gap-2 mb-2 sticky-top bg-body py-2" style="top: 0; z-index: 5;">
            @csrf
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" id="rcAll">
                <label class="form-check-label fw-bold small" for="rcAll">{{ __('Select All') }} (<span id="rcCount">0</span>)</label>
            </div>
            <button type="submit" class="btn btn-sm btn-success" id="rcBulkBtn" disabled
                    data-confirm="{{ __('Return the ticked employees to the Employees menu? They will no longer be hidden.') }}">
                <i class="bi bi-arrow-counterclockwise"></i> {{ __('Return to the Employees menu') }}
            </button>
        </form>

        @foreach($groups as $employerId => $rows)
            @php $er = $rows->first()->employer; @endphp
            <div class="card mb-3">
                <div class="card-header bg-body-tertiary d-flex flex-wrap align-items-center gap-2">
                    <input class="form-check-input rc-group" type="checkbox" data-group="{{ $employerId }}" title="{{ __('Tick the whole employer') }}">
                    <i class="bi bi-building"></i>
                    <span class="fw-bold">{{ $er?->employerNameTh ?: ($er?->employerNameEn ?: '-') }}</span>
                    @if($er?->employerId)<span class="text-muted small">{{ $er->employerId }}</span>@endif
                    <span class="badge bg-secondary ms-auto">{{ $rows->count() }}</span>
                </div>
                <div class="card-body">
                    {{-- Same tile cards as the Employees menu (partials/_employee_card + _employee_tiles),
                         with this page's details and buttons in a strip under each card. --}}
                    <div class="list-group emp-tile-grid rc-grid">
                    @foreach($rows as $emp)
                        @php [$oLabel, $oClass, $oHint] = $originLabels[$emp->cancel_origin]; @endphp
                        <div class="rc-tile">
                            @include('partials._employee_card', ['employee' => $emp, 'loop' => $loop, 'idPrefix' => 'rc-', 'source_menu' => __('Employees cancelled in Registration Resolution')])
                            <input class="form-check-input rc-item rc-item-corner" type="checkbox" form="rcBulkForm" name="employee_ids[]" value="{{ $emp->id }}" data-group="{{ $employerId }}" id="rc-item-{{ $emp->id }}" aria-label="{{ $emp->employeeNameEn ?: $emp->employeeNameTh }}">
                            <div class="rc-strip border rounded-3 mt-1 p-2 small bg-body-tertiary">
                                <div class="d-flex align-items-center flex-wrap gap-1 mb-1">
                                    <span class="badge {{ $oClass }}" title="{{ $oHint }}">{{ $oLabel }}</span>
                                    @foreach($emp->renewalLinks as $link)
                                        <span class="badge bg-info text-dark">{{ __('Also in Renewal Resolution') }}: {{ $link->resolutionTab?->name }}</span>
                                    @endforeach
                                </div>
                                <div class="text-muted">{{ __('Tab') }}: {{ $emp->resolutionTab?->name ?? '-' }}</div>
                                <div class="text-muted">{{ __('Cancelled') }}:
                                    @if($emp->cancelled_log)
                                        {{ $emp->cancelled_log->created_at?->format('d/m/Y H:i') }}@if($emp->cancelled_log->user) · {{ $emp->cancelled_log->user->name }}@endif
                                    @else
                                        -
                                    @endif
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-success w-100 mt-2 rc-one" data-id="{{ $emp->id }}"
                                        data-name="{{ $emp->employeeNameEn ?: $emp->employeeNameTh }}">
                                    <i class="bi bi-arrow-counterclockwise"></i> {{ __('Return to the Employees menu') }}
                                </button>
                            </div>
                        </div>
                    @endforeach
                    </div>
                </div>
            </div>
        @endforeach

        <form method="POST" action="{{ route('admin.registration-cancelled.release') }}" id="rcOneForm" class="d-none">
            @csrf
            <input type="hidden" name="employee_ids[]" id="rcOneId">
        </form>
    @endif
</div>

@include('partials._employee_action_modals')

<style>
    /* Card keeps the Employees-menu tile height; the strip under it adds to the row. */
    .emp-tile-grid.rc-grid:has(.employee-card) { grid-auto-rows: auto; }
    .rc-grid > .rc-tile > .employee-card { flex: 0 0 auto; height: var(--emp-tile-h); }
    .rc-grid > .rc-tile > .rc-strip { flex: 1 1 auto; }
    /* The card's own tick box feeds the program-wide selection (Employees menu bulk actions);
       this page ticks with its own box in the strip instead. */
    .rc-grid .employee-card .employee-checkbox { display: none; }
    /* ...placed where the Employees menu shows its tick box: the card's top-right corner. */
    .rc-grid > .rc-tile { position: relative; }
    .rc-grid .rc-item-corner { position: absolute; top: .45rem; right: .5rem; margin: 0; z-index: 7; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const items = () => Array.from(document.querySelectorAll('.rc-item'));
    const all = document.getElementById('rcAll');
    const refresh = () => {
        const n = items().filter(i => i.checked).length;
        const c = document.getElementById('rcCount'); if (c) c.textContent = n;
        const b = document.getElementById('rcBulkBtn'); if (b) b.disabled = n === 0;
        if (all) all.checked = n > 0 && n === items().length;
        document.querySelectorAll('.rc-group').forEach(g => {
            const mine = items().filter(i => i.dataset.group === g.dataset.group);
            g.checked = mine.length > 0 && mine.every(i => i.checked);
        });
    };
    all?.addEventListener('change', () => { items().forEach(i => i.checked = all.checked); refresh(); });
    document.querySelectorAll('.rc-group').forEach(g => g.addEventListener('change', () => {
        items().filter(i => i.dataset.group === g.dataset.group).forEach(i => i.checked = g.checked); refresh();
    }));
    document.addEventListener('change', e => { if (e.target.classList?.contains('rc-item')) refresh(); });
    document.querySelectorAll('.rc-one').forEach(btn => btn.addEventListener('click', () => {
        window.appConfirm(@json(__('Return :name to the Employees menu?')).replace(':name', btn.dataset.name)).then(ok => {
            if (!ok) return;
            document.getElementById('rcOneId').value = btn.dataset.id;
            document.getElementById('rcOneForm').submit();
        });
    }));
    refresh();
});
</script>
@endsection
