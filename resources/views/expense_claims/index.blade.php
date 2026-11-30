@extends('layouts.app')

@section('title', __('Expense Claims'))

@section('content')
<x-help-button manual="finance" title="{{ __('Finance') }}" />
@php
    $flows = $report->flows();
    $bf = $report->broughtForward();
    $cf = $report->carriedForward();
    $pendEnd = $report->awaitingApprovalAt($report->to->copy()->endOfDay());
    $unpaidTotal = round((float) $unpaid->sum('total'), 2);
    $view = request('view', $waiting->isNotEmpty() && ! request()->has('status') ? 'waiting' : 'claims');
    $q = fn (array $extra) => route('expense-claims.index', array_merge(request()->except(array_keys($extra)), $extra));
@endphp
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h1 class="h3 mb-0"><i class="bi bi-receipt-cutoff me-2 text-warning"></i>{{ __('Expense Claims') }}</h1>
        <a href="{{ route('finance.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>{{ __('Financial Hub') }}</a>
    </div>

    {{-- now --}}
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl">
            <a href="{{ $q(['view' => 'waiting']) }}" class="card border-warning h-100 text-decoration-none text-body"><div class="card-body py-2">
                <div class="small text-muted">{{ __('Recorded on job cards, not claimed yet') }}</div>
                <div class="fs-4 fw-bold text-warning">฿{{ number_format($openTotal, 2) }}</div>
                <div class="small text-muted">{{ $openCount }} {{ __('items') }}</div>
            </div></a>
        </div>
        @foreach(['pending', 'approved', 'paid'] as $st)
            @php $row = $totals->get($st); $label = (new \App\Models\ExpenseClaim(['status' => $st])); @endphp
            <div class="col-sm-6 col-xl">
                <a href="{{ $q(['status' => $st, 'view' => 'claims']) }}" class="card border-{{ $label->statusColor() }} h-100 text-decoration-none text-body"><div class="card-body py-2">
                    <div class="small text-muted">{{ $label->statusLabel() }}</div>
                    <div class="fs-4 fw-bold">฿{{ number_format((float) ($row->total ?? 0), 2) }}</div>
                    <div class="small text-muted">{{ (int) ($row->n ?? 0) }} {{ __('claims') }}</div>
                </div></a>
            </div>
        @endforeach
    </div>

    {{-- day / week / month / year with what is carried forward --}}
    <div class="card shadow-sm mb-3">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <strong><i class="bi bi-calendar3 me-1"></i>{{ __('Claims by period') }}</strong>
            <div class="btn-group btn-group-sm ms-2">
                @foreach(['day' => __('Day'), 'week' => __('Week'), 'month' => __('Month'), 'year' => __('Year')] as $p => $pl)
                    <a href="{{ $q(['period' => $p]) }}" class="btn {{ $report->period === $p ? 'btn-primary' : 'btn-outline-primary' }}">{{ $pl }}</a>
                @endforeach
            </div>
            <div class="d-flex align-items-center gap-1 ms-auto">
                <a href="{{ $q(['date' => $report->prevDate()]) }}" class="btn btn-sm btn-light border"><i class="bi bi-chevron-left"></i></a>
                <form method="GET" class="d-flex">
                    @foreach(request()->except('date') as $k => $v)@if(is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
                    <input type="date" name="date" value="{{ $report->from->toDateString() }}" class="form-control form-control-sm" onchange="this.form.submit()">
                </form>
                <a href="{{ $q(['date' => $report->nextDate()]) }}" class="btn btn-sm btn-light border"><i class="bi bi-chevron-right"></i></a>
                <span class="fw-bold ms-2">{{ $report->label() }}</span>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-2 text-center">
                @foreach([
                    [__('Brought forward (approved, unpaid)'), $bf, 'secondary'],
                    [__('Claims made'), $flows['made'], 'primary'],
                    [__('Approved'), $flows['approved'], 'info'],
                    [__('Paid'), $flows['paid'], 'success'],
                    [__('Carried forward (approved, unpaid)'), $cf, $cf['total'] > 0 ? 'danger' : 'success'],
                    [__('Awaiting approval at the end'), $pendEnd, 'warning'],
                ] as [$lbl, $v, $c])
                    <div class="col-6 col-md-4 col-xl-2">
                        <div class="border rounded p-2 h-100 border-{{ $c }}">
                            <div class="small text-muted">{{ $lbl }}</div>
                            <div class="fs-5 fw-bold text-{{ $c }}">฿{{ number_format($v['total'], 2) }}</div>
                            <div class="small text-muted">{{ $v['n'] }} {{ __('claims') }}</div>
                            @if($lbl === __('Approved') && $v['n'])
                                <div class="small mt-1 border-top pt-1">
                                    <div title="{{ __('Approved in the system') }}"><i class="bi bi-laptop me-1"></i>{{ __('In the system') }}: {{ $flows['approved_direct']['n'] }} · ฿{{ number_format($flows['approved_direct']['total'], 2) }}</div>
                                    <div title="{{ __('Approved on paper') }}"><i class="bi bi-file-earmark-check me-1"></i>{{ __('Signed on paper') }}: {{ $flows['approved_paper']['n'] }} · ฿{{ number_format($flows['approved_paper']['total'], 2) }}</div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="small text-muted mt-2"><i class="bi bi-info-circle me-1"></i>{{ __('Carried forward = brought forward + approved − paid (− approved claims cancelled). Cleared every day, it stays at 0.') }}
                @if($flows['cancelled']['n']) · {{ __('Cancelled') }}: {{ $flows['cancelled']['n'] }} (฿{{ number_format($flows['cancelled']['total'], 2) }})@endif
            </div>

            {{-- now: approved but unpaid vs the money in the bank --}}
            <hr>
            <div class="row g-3">
                <div class="col-lg-5">
                    <div class="fw-bold mb-1">{{ __('Now: approved, waiting to be paid') }}</div>
                    <div class="d-flex justify-content-between"><span>{{ __('To pay') }}</span><strong class="text-danger">฿{{ number_format($unpaidTotal, 2) }}</strong></div>
                    <div class="d-flex justify-content-between"><span>{{ __("In the company's active bank accounts") }}</span><strong>฿{{ number_format($bank['total'], 2) }}</strong></div>
                    <div class="d-flex justify-content-between border-top mt-1 pt-1">
                        <span>{{ __('After paying them') }}</span>
                        <strong class="{{ $bank['total'] - $unpaidTotal < 0 ? 'text-danger' : 'text-success' }}">฿{{ number_format($bank['total'] - $unpaidTotal, 2) }}</strong>
                    </div>
                    @if($unpaidTotal > 0)
                        <div class="small mt-1 {{ $bank['total'] >= $unpaidTotal ? 'text-success' : 'text-danger' }}">
                            <i class="bi {{ $bank['total'] >= $unpaidTotal ? 'bi-check-circle' : 'bi-exclamation-triangle' }} me-1"></i>{{ $bank['total'] >= $unpaidTotal ? __('Enough money — the claims are waiting for accounting to pay them.') : __('Not enough money in the bank accounts for the approved claims.') }}
                        </div>
                    @endif
                    <details class="small mt-1"><summary class="text-muted">{{ __('Accounts') }}</summary>
                        @foreach($bank['accounts'] as $a)<div class="d-flex justify-content-between"><span>{{ $a->bank_name }} {{ $a->account_number }}</span><span>฿{{ number_format((float) $a->current_balance, 2) }}</span></div>@endforeach
                    </details>
                </div>
                <div class="col-lg-7">
                    <div class="fw-bold mb-1">{{ __('Approved claims not paid yet') }} ({{ $unpaid->count() }})</div>
                    @forelse($unpaid as $c)
                        <a href="{{ route('expense-claims.show', $c) }}" class="d-flex justify-content-between align-items-center small border-bottom py-1 text-decoration-none text-body">
                            <span class="fw-bold">{{ $c->claim_no }}</span>
                            <span class="text-muted">{{ __('Approved') }} {{ $c->approved_at?->format('d/m/Y') }}</span>
                            <span class="badge {{ $c->waited_days >= 1 ? 'bg-danger' : 'bg-success' }}">{{ $c->waited_days ? __(':n days waiting', ['n' => $c->waited_days]) : __('Today') }}</span>
                            <strong>฿{{ number_format((float) $c->total, 2) }}</strong>
                        </a>
                    @empty
                        <div class="small text-success"><i class="bi bi-check-circle me-1"></i>{{ __('Nothing approved is waiting — all cleared.') }}</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs mb-0">
        <li class="nav-item"><a class="nav-link {{ $view === 'waiting' ? 'active' : '' }}" href="{{ $q(['view' => 'waiting']) }}"><i class="bi bi-hourglass-split me-1"></i>{{ __('Expenses waiting to be claimed') }} <span class="badge bg-warning text-dark">{{ $openCount }}</span></a></li>
        <li class="nav-item"><a class="nav-link {{ $view === 'claims' ? 'active' : '' }}" href="{{ $q(['view' => 'claims']) }}"><i class="bi bi-receipt me-1"></i>{{ __('Expense Claims') }}</a></li>
    </ul>

    @if($view === 'waiting')
        {{-- recorded on job cards, not on a claim: pick and claim here --}}
        <div class="card shadow-sm border-top-0 rounded-top-0" x-data="{
                picked: [], note: '', saving: false,
                amounts: {{ json_encode($waiting->mapWithKeys(fn ($e) => [$e->id => (float) $e->total])) }},
                get total() { return this.picked.reduce((s, id) => s + (this.amounts[id] || 0), 0); },
                toggle(ids, on) { ids.forEach(id => { const i = this.picked.indexOf(id); if (on && i === -1) this.picked.push(id); if (!on && i !== -1) this.picked.splice(i, 1); }); },
                all(ids) { return ids.every(id => this.picked.includes(id)); },
                async create() {
                    if (!this.picked.length) return;
                    this.saving = true;
                    const fd = new FormData();
                    fd.append('_token', document.querySelector('meta[name=csrf-token]').content);
                    this.picked.forEach(id => fd.append('expense_ids[]', id));
                    fd.append('note', this.note);
                    try {
                        const r = await fetch('{{ route('expense-claims.store') }}', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
                        const d = await r.json();
                        if (!r.ok) throw new Error(d.message || (d.errors ? Object.values(d.errors).flat().join(' ') : 'HTTP ' + r.status));
                        window.location = d.url;
                    } catch (e) { (window.appAlert || alert)(e.message, { icon: 'error' }); this.saving = false; }
                },
            }">
            <div class="card-body">
                <form method="GET" class="d-flex flex-wrap gap-2 mb-3">
                    <input type="hidden" name="view" value="waiting">
                    @foreach(['period', 'date'] as $k)@if(request($k))<input type="hidden" name="{{ $k }}" value="{{ request($k) }}">@endif @endforeach
                    <input type="text" name="wq" value="{{ $wq }}" class="form-control form-control-sm" style="max-width: 320px" placeholder="{{ __('Name, passport, work permit, employer...') }}">
                    <select name="wmenu" class="form-select form-select-sm" style="max-width: 200px" onchange="this.form.submit()">
                        <option value="">{{ __('All menus') }}</option>
                        @foreach(['pre_production' => 'Pre-Production', 'workflow' => 'Workflow', 'registration' => __('Registration Resolution'), 'renewal' => __('Renewal Resolution')] as $mk => $ml)
                            <option value="{{ $mk }}" @selected($wmenu === $mk)>{{ $ml }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button>
                </form>
                @if($waiting->isEmpty())
                    <div class="text-center text-muted py-4">{{ __('No expenses waiting to be claimed.') }}</div>
                @else
                    @php $byEmp = $waiting->groupBy('employee_id'); $allIds = $waiting->pluck('id')->values(); @endphp
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <label class="small"><input type="checkbox" class="form-check-input me-1" :checked="all(@js($allIds))" @change="toggle(@js($allIds), $event.target.checked)">{{ __('All') }} ({{ $waiting->count() }})</label>
                        @if($waiting->count() >= 500)<span class="small text-warning">{{ __('Showing the first 500 — search to narrow down.') }}</span>@endif
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead class="table-light"><tr><th style="width: 30px"></th><th>{{ __('Employee') }}</th><th>{{ __('Job card') }}</th><th>{{ __('Expense items') }}</th><th>{{ __('Payment channel') }}</th><th class="text-center">{{ __('Proof of work') }}</th><th>{{ __('Recorded') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
                            <tbody>
                                @foreach($byEmp as $list)
                                    @php $ids = $list->pluck('id')->values(); @endphp
                                    @foreach($list as $i => $e)
                                        <tr>
                                            <td><input type="checkbox" class="form-check-input" value="{{ $e->id }}" x-model.number="picked"></td>
                                            <td>@if($loop->first)
                                                    @include('expense_claims._person', ['emp' => $e->employee, 'fallbackId' => $e->employee_id, 'employer' => $e->employer->employerNameTh ?? '-'])
                                                    @if($list->count() > 1)<button type="button" class="btn btn-link btn-sm p-0 small" @click="toggle(@js($ids), !all(@js($ids)))">{{ __('Tick all of this person') }} ({{ $list->count() }})</button>@endif
                                                @endif</td>
                                            <td class="small">{{ $e->context_label }}@if($e->in_group)<div><span class="badge bg-info-subtle text-info-emphasis border">{{ __('Group') }} #{{ $e->payment_channel_id }}</span></div>@endif</td>
                                            <td class="small">@foreach($e->lines as $l)<div>{{ $l->description }} <span class="text-muted">{{ number_format((float) $l->amount, 2) }}</span></div>@endforeach</td>
                                            <td class="small {{ $e->paymentChannel && $e->paymentChannel->isSpecified() ? '' : 'text-danger' }}">{{ $e->paymentChannel ? $e->paymentChannel->summary() : __('Payment channel not specified yet') }}</td>
                                            <td class="text-center small">{{ $e->files->count() }}</td>
                                            <td class="small text-muted">{{ $e->created_at->format('d/m/Y') }}<div>{{ $e->creator->name ?? '' }}</div></td>
                                            <td class="text-end fw-bold">{{ number_format((float) $e->total, 2) }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @can('manage-expense-claims')
                        <div class="d-flex flex-wrap align-items-center gap-2 position-sticky bottom-0 bg-body border-top pt-2 pb-2">
                            <span>{{ __('Selected') }}: <strong x-text="picked.length"></strong> · {{ __('Claim total') }} <strong class="text-warning fs-5">฿<span x-text="total.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2})"></span></strong></span>
                            <input class="form-control form-control-sm ms-auto" style="max-width: 320px" x-model="note" placeholder="{{ __('Note on the claim (optional)') }}">
                            <button type="button" class="btn btn-primary btn-sm" :disabled="saving || !picked.length" @click="create()"><span x-show="saving" class="spinner-border spinner-border-sm me-1"></span><i class="bi bi-file-earmark-plus me-1"></i>{{ __('Create expense claim') }}</button>
                        </div>
                    @endcan
                @endif
            </div>
        </div>
    @else
        <div class="card shadow-sm border-top-0 rounded-top-0">
            <div class="card-body">
                <form method="GET" class="d-flex flex-wrap gap-2 mb-3">
                    <input type="hidden" name="view" value="claims">
                    <input type="text" name="q" class="form-control form-control-sm" style="max-width: 220px" value="{{ request('q') }}" placeholder="{{ __('Claim no.') }}">
                    <select name="status" class="form-select form-select-sm" style="max-width: 220px" onchange="this.form.submit()">
                        <option value="">{{ __('All statuses') }}</option>
                        @foreach(\App\Models\ExpenseClaim::STATUSES as $st)
                            <option value="{{ $st }}" @selected($status === $st)>{{ (new \App\Models\ExpenseClaim(['status' => $st]))->statusLabel() }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button>
                </form>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('Claim no.') }}</th>
                                <th>{{ __('Date') }}</th>
                                <th class="text-center">{{ __('Expense items') }}</th>
                                <th class="text-end">{{ __('Total') }}</th>
                                <th class="text-center">{{ __('Status') }}</th>
                                <th>{{ __('Created by') }}</th>
                                <th class="text-center">{{ __('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($claims as $c)
                                <tr>
                                    <td><a href="{{ route('expense-claims.show', $c) }}" class="fw-bold text-decoration-none">{{ $c->claim_no }}</a></td>
                                    <td>{{ $c->created_at->format('d/m/Y') }}</td>
                                    <td class="text-center">{{ $c->status === 'cancelled' ? count($c->snapshot['expense_ids'] ?? []) : $c->expenses_count }}</td>
                                    <td class="text-end fw-bold">{{ number_format((float) $c->total, 2) }}</td>
                                    <td class="text-center"><span class="badge bg-{{ $c->statusColor() }}">{{ $c->statusLabel() }}</span>@if($c->approval_method === 'paper')<div><span class="badge bg-light text-dark border mt-1" title="{{ __('Approved on paper') }}: {{ $c->approval_signer_name }}"><i class="bi bi-file-earmark-check me-1"></i>{{ __('Signed on paper') }}</span></div>@elseif($c->approval_method === 'direct')<div><span class="badge bg-light text-dark border mt-1"><i class="bi bi-laptop me-1"></i>{{ __('In the system') }}</span></div>@endif
                                        @if($c->status === 'paid' && ! $c->proofs_count)<div><span class="badge bg-warning text-dark mt-1"><i class="bi bi-paperclip me-1"></i>{{ __('No proof of payment yet') }}</span></div>@endif
                                    </td>
                                    <td>{{ $c->creator->name ?? '-' }}</td>
                                    <td class="text-center text-nowrap">
                                        <a href="{{ route('expense-claims.show', $c) }}" class="btn btn-sm btn-outline-primary" title="{{ __('View details') }}"><i class="bi bi-eye"></i></a>
                                        {{-- view the claim document right here, nothing downloaded (2026-11-30) --}}
                                        <form method="POST" action="{{ route('expense-claims.pdf', $c) }}" data-pdf-parts data-bg-view="{{ $c->claim_no }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary" title="{{ __('View the PDF (no download)') }}"><i class="bi bi-file-earmark-richtext"></i></button></form>
                                        <form method="POST" action="{{ route('expense-claims.pdf', $c) }}" data-pdf-parts data-bg-download class="d-inline">@csrf<button class="btn btn-sm btn-outline-danger" title="{{ __('PDF (everything in one file)') }}"><i class="bi bi-file-earmark-pdf"></i></button></form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">{{ __('No expense claims yet.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $claims->links() }}
            </div>
        </div>
    @endif
</div>
{{-- what goes in the PDF: ticked when pressing View PDF / PDF / ZIP (2026-11-30) --}}
@include('expense_claims._pdf_parts')
@endsection
