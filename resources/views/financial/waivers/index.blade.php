@extends('layouts.app')

@section('title', __('No charge'))

@section('content')
<x-help-button manual="finance" title="{{ __('Finance') }}" />
{{-- "ไม่คิดค่าใช้จ่าย" (2026-11-30): every request, who asked / decided, why, and the work
     expenses already paid out for those employees — for checking. --}}
@php
    $tabs = ['pending' => __('Waiting for approval'), 'approved' => __('Approved — no charge'), 'rejected' => __('Rejected'), 'cancelled' => __('Cancelled'), 'all' => __('All')];
    $jobUrl = function ($order) {
        if (! $order) return null;
        if (str_starts_with((string) $order->status, 'registration_resolution')) return route('finance.index', ['tab' => 'registration', 'employer_filter_id' => $order->employer_id]);
        if (str_starts_with((string) $order->status, 'renewal_resolution')) return route('finance.index', ['tab' => 'renewal', 'employer_filter_id' => $order->employer_id]);
        return route('production.edit', ['production' => $order->id, 'tab' => 'financial']);
    };
    $me = auth()->user();
@endphp
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h1 class="h3 mb-0"><i class="bi bi-slash-circle me-2 text-info"></i>{{ __('No charge') }}</h1>
        <a href="{{ route('finance.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>{{ __('Financial Hub') }}</a>
    </div>
    <div class="alert alert-info small py-2">
        <i class="bi bi-info-circle me-1"></i>{{ __('Employees closed in a finance tab without a bill or income — the company bears it (a fix / damage), or it is charged on another bill. Requested in the job\'s finance tab; takes effect only when another person with the right approves it. Nothing here changes any bill or the income figures.') }}
    </div>

    <ul class="nav nav-tabs mb-3">
        @foreach($tabs as $key => $label)
            <li class="nav-item">
                <a class="nav-link {{ $status === $key ? 'active fw-bold' : '' }}" href="{{ route('finance.waivers.index', array_filter(['status' => $key, 'search' => request('search')])) }}">
                    {{ $label }}
                    @if($key !== 'all')<span class="badge rounded-pill bg-{{ $key === 'pending' ? 'warning text-dark' : 'secondary' }}">{{ (int) ($counts[$key] ?? 0) }}</span>@endif
                </a>
            </li>
        @endforeach
    </ul>

    <form method="GET" class="row g-2 mb-3">
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="col-md-5"><input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="{{ __('Search employer / job / employee / reason / number') }}"></div>
        <div class="col-auto"><button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button></div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>{{ __('Job / employer') }}</th>
                        <th>{{ __('Employees') }}</th>
                        <th>{{ __('Why no charge') }}</th>
                        <th class="text-end">{{ __('Work expenses paid out') }}</th>
                        <th>{{ __('Requested / decided') }}</th>
                        <th class="text-end">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($waivers as $w)
                    @php
                        $order = $w->order;
                        $canDecide = $w->status === 'pending' && $me->can('waive-charges') && (int) $w->requested_by !== (int) $me->id;
                    @endphp
                    <tr>
                        <td class="text-muted small">#{{ $w->id }}</td>
                        <td>
                            @if($order)
                                <a href="{{ $jobUrl($order) }}" class="fw-semibold text-decoration-none">#{{ $order->id }} {{ $order->project_name }}</a>
                                <div class="small text-muted">{{ optional($order->employer)->employerNameTh ?: optional($order->employer)->employerNameEn }}</div>
                                @if($w->group)<div class="small"><span class="badge bg-body-tertiary text-body border">{{ __('Finance tab') }}: {{ $w->group->name ?: ('#' . $w->group->id) }}</span></div>@endif
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="small">
                            @foreach($w->waiverItems as $wi)
                                <div>{{ optional($wi->employee)->employeeNameEn ?: optional($wi->employee)->employeeNameTh ?: ('#' . $wi->production_item_id) }}
                                    <span class="text-muted">{{ optional($wi->employee)->employeePassport }}</span></div>
                            @endforeach
                        </td>
                        <td class="small" style="max-width: 320px;">
                            <span class="badge bg-body-tertiary text-body border">{{ $w->kindLabel() }}</span>
                            <div class="mt-1">{{ $w->reason }}</div>
                            @if($w->reference)<div class="text-muted">{{ __('Charged on / reference') }}: {{ $w->reference }}</div>@endif
                            @foreach($w->files ?? [] as $i => $f)
                                <a href="{{ route('finance.waivers.file', [$w, $i]) }}" target="_blank" class="d-inline-block me-2"><i class="bi bi-paperclip"></i>{{ $f['name'] ?? __('File') }}</a>
                            @endforeach
                        </td>
                        <td class="text-end small">{{ ($spent[$w->id] ?? 0) > 0 ? '฿' . number_format($spent[$w->id], 2) : '—' }}</td>
                        <td class="small">
                            <span class="badge bg-{{ $w->statusColor() }} {{ in_array($w->statusColor(), ['warning', 'info'], true) ? 'text-dark' : '' }}">{{ $w->statusLabel() }}</span>
                            <div class="text-muted">{{ __('Request made by') }} {{ optional($w->requester)->name ?? '-' }} · {{ optional($w->created_at)->format('d/m/Y H:i') }}</div>
                            @if($w->decided_at)
                                <div class="text-muted">{{ $w->status === 'rejected' ? __('Rejected by') : __('Approved by') }} {{ optional($w->decider)->name ?? '-' }} · {{ $w->decided_at->format('d/m/Y H:i') }}@if($w->decision_note) — {{ $w->decision_note }}@endif</div>
                            @endif
                            @if($w->cancelled_at)
                                <div class="text-muted">{{ __('Cancelled by') }} {{ optional($w->canceller)->name ?? '-' }} · {{ $w->cancelled_at->format('d/m/Y H:i') }}@if($w->cancel_reason) — {{ $w->cancel_reason }}@endif</div>
                            @endif
                        </td>
                        <td class="text-end small text-nowrap">
                            @if($canDecide)
                                <form method="POST" action="{{ route('finance.waivers.approve', $w) }}" class="d-inline" data-confirm="{{ __('Approve: these employees are closed in this finance tab with no charge and no bill. Continue?') }}">@csrf
                                    <button class="btn btn-sm btn-success"><i class="bi bi-check2 me-1"></i>{{ __('Approve') }}</button></form>
                                <details class="d-inline-block text-start">
                                    <summary class="btn btn-sm btn-outline-danger">{{ __('Reject') }}</summary>
                                    <form method="POST" action="{{ route('finance.waivers.reject', $w) }}" class="mt-1" style="min-width: 220px;">@csrf
                                        <textarea name="note" class="form-control form-control-sm mb-1" rows="2" required minlength="3" placeholder="{{ __('Reason') }}"></textarea>
                                        <button class="btn btn-sm btn-danger w-100">{{ __('Reject') }}</button></form>
                                </details>
                            @elseif($w->status === 'pending' && (int) $w->requested_by === (int) $me->id)
                                <span class="text-muted d-block mb-1">{{ __('Waiting for another person with the right to approve it.') }}</span>
                                <form method="POST" action="{{ route('finance.waivers.withdraw', $w) }}" class="d-inline" data-confirm="{{ __('Withdraw this request? The employees go back to "not billed".') }}">@csrf
                                    <button class="btn btn-sm btn-outline-secondary">{{ __('Withdraw') }}</button></form>
                            @elseif($w->status === 'approved' && $me->can('waive-charges'))
                                <details class="d-inline-block text-start">
                                    <summary class="btn btn-sm btn-outline-danger">{{ __('Cancel no charge') }}</summary>
                                    <form method="POST" action="{{ route('finance.waivers.cancel', $w) }}" class="mt-1" style="min-width: 220px;">@csrf
                                        <textarea name="reason" class="form-control form-control-sm mb-1" rows="2" required minlength="3" placeholder="{{ __('Reason') }}"></textarea>
                                        <button class="btn btn-sm btn-danger w-100">{{ __('Cancel no charge') }}</button></form>
                                </details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">{{ __('Nothing here.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $waivers->links() }}</div>
</div>
@endsection
