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
        <form method="POST" action="{{ route('admin.registration-cancelled.release') }}" id="rcBulkForm">
            @csrf
            <div class="d-flex align-items-center gap-2 mb-2 sticky-top bg-body py-2" style="top: 0; z-index: 5;">
                <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" id="rcAll">
                    <label class="form-check-label fw-bold small" for="rcAll">{{ __('Select All') }} (<span id="rcCount">0</span>)</label>
                </div>
                <button type="submit" class="btn btn-sm btn-success" id="rcBulkBtn" disabled
                        data-confirm="{{ __('Return the ticked employees to the Employees menu? They will no longer be hidden.') }}">
                    <i class="bi bi-arrow-counterclockwise"></i> {{ __('Return to the Employees menu') }}
                </button>
            </div>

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
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="small text-muted">
                                <tr>
                                    <th style="width: 32px;"></th>
                                    <th>{{ __('Employee') }}</th>
                                    <th>{{ __('Tab') }}</th>
                                    <th>{{ __('Origin') }}</th>
                                    <th>{{ __('Cancelled') }}</th>
                                    <th class="text-end"></th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($rows as $emp)
                                @php [$oLabel, $oClass, $oHint] = $originLabels[$emp->cancel_origin]; @endphp
                                <tr>
                                    <td><input class="form-check-input rc-item" type="checkbox" name="employee_ids[]" value="{{ $emp->id }}" data-group="{{ $employerId }}"></td>
                                    <td>
                                        <div class="fw-semibold">{{ $emp->employeeNameEn ?: $emp->employeeNameTh }}</div>
                                        <div class="small text-muted">
                                            {{ $emp->employeeNameTh && $emp->employeeNameEn ? $emp->employeeNameTh . ' · ' : '' }}{{ $emp->employeePassport ?: ($emp->employeeWorkPermit ?: '') }}
                                        </div>
                                        @if($emp->terminated_at)
                                            <span class="badge bg-secondary">{{ __('Notified out') }}</span>
                                        @endif
                                        @foreach($emp->renewalLinks as $link)
                                            <span class="badge bg-info text-dark">{{ __('Also in Renewal Resolution') }}: {{ $link->resolutionTab?->name }}</span>
                                        @endforeach
                                    </td>
                                    <td class="small">{{ $emp->resolutionTab?->name ?? '-' }}</td>
                                    <td><span class="badge {{ $oClass }}" title="{{ $oHint }}">{{ $oLabel }}</span></td>
                                    <td class="small text-muted">
                                        @if($emp->cancelled_log)
                                            {{ $emp->cancelled_log->created_at?->format('d/m/Y H:i') }}
                                            @if($emp->cancelled_log->user)<br>{{ $emp->cancelled_log->user->name }}@endif
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('employees.edit', $emp->id) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></a>
                                        <button type="button" class="btn btn-sm btn-outline-success rc-one" data-id="{{ $emp->id }}"
                                                data-name="{{ $emp->employeeNameEn ?: $emp->employeeNameTh }}">
                                            <i class="bi bi-arrow-counterclockwise"></i> {{ __('Return to the Employees menu') }}
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </form>

        <form method="POST" action="{{ route('admin.registration-cancelled.release') }}" id="rcOneForm" class="d-none">
            @csrf
            <input type="hidden" name="employee_ids[]" id="rcOneId">
        </form>
    @endif
</div>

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
