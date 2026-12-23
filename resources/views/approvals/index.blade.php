@extends('layouts.app')

@php $fin = ($tab ?? 'approve') === 'finance'; @endphp
@section('title', $fin ? __('Accounting box') : __('Approval inbox'))

@section('content')
{{-- กล่องอนุมัติของผู้บริหาร (2026-12-21): งานที่รอคุณอนุมัติทุกประเภทในหน้าเดียว
     งานที่คนอื่นอนุมัติครบแล้ว (เช่น ฝ่ายการเงินกดเอง) จะหายไปจากหน้านี้เอง --}}
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h1 class="h3 mb-1"><i class="bi bi-inbox-fill me-2 text-success"></i>{{ $fin ? __('Accounting box') : __('Approval inbox') }}
                <span class="badge bg-danger fs-6 align-middle" data-approval-total>{{ $fin ? $financeCount : $counts->sum() }}</span></h1>
            <div class="text-muted small">{{ $fin
                ? __('Claims an authorised approver approved or paid online. Check them, then press "Done" — it leaves the box for everyone in accounting, and records who pressed it.')
                : __('Items waiting for your approval. When someone else approves an item, it leaves this list by itself.') }}</div>
        </div>
        @if($isSuper && ! $fin)
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#approvalSettings">
                <i class="bi bi-gear me-1"></i>{{ __('Approval settings') }}
            </button>
        @endif
    </div>

    {{-- แท็บ: รออนุมัติ / รอบัญชีตรวจ (2026-12-23) — แสดงเมื่อมีสิทธิ์ทั้งสองอย่าง --}}
    @if($types && ($finance ?? false))
        <ul class="nav nav-tabs mb-3">
            <li class="nav-item"><a class="nav-link @if(! $fin) active @endif" href="{{ route('approvals.index', ['tab' => 'approve']) }}">
                <i class="bi bi-check2-square me-1"></i>{{ __('Waiting for approval') }} <span class="badge bg-danger">{{ $approveCount }}</span></a></li>
            <li class="nav-item"><a class="nav-link @if($fin) active @endif" href="{{ route('approvals.index', ['tab' => 'finance']) }}">
                <i class="bi bi-calculator me-1"></i>{{ __('Waiting for accounting') }} <span class="badge bg-danger">{{ $financeCount }}</span></a></li>
        </ul>
    @endif

    @if($isSuper && ! $fin)
        <div class="collapse mb-3" id="approvalSettings">
            <div class="card"><div class="card-body">
                <div class="fw-bold mb-1">{{ __('How many approvers each type of work needs') }}</div>
                <div class="small text-muted mb-2">{{ __('1 = one authorised person is enough (as now). 2 or 3 = for important work, that many different authorised people must approve before it counts as approved.') }}</div>
                <form method="POST" action="{{ route('approvals.settings') }}" class="row g-2 align-items-end" data-confirm="{{ __('Save the approval settings?') }}">
                    @csrf
                    @foreach($policy as $key => $p)
                        <div class="col-auto">
                            <label class="form-label small mb-1">{{ $p['label'] }}</label>
                            <select name="required[{{ $key }}]" class="form-select form-select-sm">
                                @for($n = 1; $n <= \App\Services\Approvals\ApprovalInbox::MAX_REQUIRED; $n++)
                                    <option value="{{ $n }}" @selected($p['required'] === $n)>{{ __(':n approver(s)', ['n' => $n]) }}</option>
                                @endfor
                            </select>
                        </div>
                    @endforeach
                    <div class="col-auto"><button class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>{{ __('Save') }}</button></div>
                </form>
            </div></div>
        </div>
    @endif

    {{-- ตัวกรอง --}}
    <form method="GET" class="card mb-3"><div class="card-body py-2 row g-2 align-items-end">
        <input type="hidden" name="tab" value="{{ $fin ? 'finance' : 'approve' }}">
        @if($fin)
        <div class="col-sm-6 col-lg-2">
            <label class="form-label small mb-1">{{ __('Status') }}</label>
            <select name="state" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">{{ __('All') }}</option>
                <option value="approved" @selected(($filters['state'] ?? '') === 'approved')>{{ __('Approved, not paid yet') }}</option>
                <option value="paid" @selected(($filters['state'] ?? '') === 'paid')>{{ __('Paid') }}</option>
            </select>
        </div>
        @else
        <div class="col-sm-6 col-lg-2">
            <label class="form-label small mb-1">{{ __('Type of approval') }}</label>
            <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">{{ __('All') }} ({{ $counts->sum() }})</option>
                @foreach($types as $key => $t)
                    <option value="{{ $key }}" @selected($type === $key)>{{ $t->label() }} ({{ $counts[$key] }})</option>
                @endforeach
            </select>
        </div>
        @endif
        <div class="col-sm-6 col-lg-3">
            <label class="form-label small mb-1">{{ __('Employer') }}</label>
            <select name="employer" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">{{ __('All') }}</option>
                @foreach($options['employers'] as $id => $name)
                    <option value="{{ $id }}" @selected((string) ($filters['employer'] ?? '') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label class="form-label small mb-1">{{ __('Work') }}</label>
            <select name="work" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">{{ __('All') }}</option>
                @foreach($options['works'] as $k => $label)
                    <option value="{{ $k }}" @selected(($filters['work'] ?? '') === $k)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-6 col-lg-3">
            <label class="form-label small mb-1">{{ __('Search') }}</label>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="{{ __('Claim no., title, note…') }}">
        </div>
        <div class="col-auto">
            <button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button>
            @if(array_filter($filters) || $type)
                <a href="{{ route('approvals.index', ['tab' => $fin ? 'finance' : 'approve']) }}" class="btn btn-sm btn-outline-secondary">{{ __('Clear') }}</a>
            @endif
        </div>
    </div></form>

    @forelse($items as $it)
        <div class="card mb-2" data-approval-item="{{ $it->type }}-{{ $it->id }}">
            <div class="card-body py-2">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div>
                        <span class="badge bg-body-secondary text-body-secondary border me-1">{{ $it->typeLabel }}</span>
                        <a href="{{ $it->url }}" class="fw-bold text-decoration-none">{{ $it->no }}</a>
                        @if($it->title)<span class="fw-bold ms-1">· {{ $it->title }}</span>@endif
                        <div class="small text-muted mt-1">
                            <i class="bi bi-building me-1"></i>{{ $it->employers->implode(', ') ?: '-' }}
                            · <i class="bi bi-kanban me-1"></i>{{ $it->works->implode(', ') }}
                            · <i class="bi bi-person me-1"></i>{{ __('Made by') }} {{ $it->creator ?? '-' }} {{ $it->created_at?->format('d/m/Y H:i') }}
                        </div>
                        @if($it->note)<div class="small mt-1"><i class="bi bi-chat-left-text me-1"></i>{{ $it->note }}</div>@endif
                        @if($fin)
                            <div class="small mt-1">
                                <span class="badge {{ $it->status === 'paid' ? 'bg-success' : 'bg-primary' }}">{{ $it->statusLabel }}</span>
                                <i class="bi bi-patch-check ms-1 me-1 text-success"></i>{{ __('Approved by :user at :at', ['user' => $it->approver ?? '-', 'at' => $it->approved_at?->format('d/m/Y H:i') ?? '-']) }}
                                @if($it->status === 'paid')
                                    · <i class="bi bi-cash-coin me-1 text-success"></i>{{ __('Paid by :user on :at', ['user' => $it->payer ?? '-', 'at' => $it->paid_at?->format('d/m/Y') ?? '-']) }}
                                @endif
                            </div>
                        @endif
                        @if($it->required > 1)
                            <div class="small mt-1 text-info-emphasis"><i class="bi bi-people me-1"></i>{{ __('Needs :n approvers — approved so far: :have', ['n' => $it->required, 'have' => $it->votes->count()]) }}
                                @if($it->votes->isNotEmpty()) ({{ $it->votes->map(fn ($v) => $v->signer_name ?: ($v->user->name ?? '-'))->implode(', ') }}) @endif
                            </div>
                        @endif
                    </div>
                    <div class="text-end">
                        <div class="fs-5 fw-bold">{{ number_format($it->total, 2) }} <span class="small fw-normal">{{ __('baht') }}</span></div>
                        <div class="d-flex gap-1 justify-content-end mt-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#apd-{{ $it->type }}-{{ $it->id }}">
                                <i class="bi bi-list-ul me-1"></i>{{ __('Details') }} ({{ $it->expenses->count() }})
                            </button>
                            <a href="{{ $it->url }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-box-arrow-up-right me-1"></i>{{ __('Open') }}</a>
                            @if($fin)
                                <form method="POST" action="{{ route('approvals.finance-done', $it->id) }}" class="d-inline"
                                      data-confirm="{{ __('Checked :no? Press Done to remove it from the accounting box for everyone.', ['no' => $it->no]) }}">
                                    @csrf<button class="btn btn-sm btn-success"><i class="bi bi-check2-all me-1"></i>{{ __('Done') }}</button>
                                </form>
                            @else
                            <form method="POST" action="{{ route('approvals.approve', [$it->type, $it->id]) }}" class="d-inline"
                                  data-confirm="{{ __('Approve :no of :amount baht?', ['no' => $it->no, 'amount' => number_format($it->total, 2)]) }}">
                                @csrf<button class="btn btn-sm btn-success"><i class="bi bi-check2-circle me-1"></i>{{ __('Approve') }}</button>
                            </form>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="collapse mt-2" id="apd-{{ $it->type }}-{{ $it->id }}">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>{{ __('Employee') }}</th><th>{{ __('Job card') }}</th><th>{{ __('Expense items') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
                            <tbody>
                                @foreach($it->expenses as $e)
                                    <tr>
                                        <td>@include('expense_claims._person', ['emp' => $e->employee, 'fallbackId' => $e->employee_id, 'employer' => $e->employer?->display_name ?? '-'])</td>
                                        <td class="small">
                                            <div>{{ $e->menuLabel() }}</div>
                                            @if($e->context_label)<div class="text-muted">{{ $e->context_label }}</div>@endif
                                            @if($e->paymentChannel)<div class="text-muted"><i class="bi bi-wallet2 me-1"></i>{{ $e->paymentChannel->name ?? '' }}</div>@endif
                                        </td>
                                        <td class="small">
                                            @foreach($e->lines as $l)
                                                <div>{{ $l->description }} <span class="text-muted">· {{ number_format((float) $l->amount, 2) }}</span></div>
                                            @endforeach
                                            @if($e->note)<div class="text-muted fst-italic">{{ $e->note }}</div>@endif
                                        </td>
                                        <td class="text-end fw-bold">{{ number_format((float) $e->total, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-1">{{ __('Receipts, slips and proof of work are on the full claim page — press "Open".') }}</div>
                </div>
            </div>
        </div>
    @empty
        <div class="card"><div class="card-body text-center text-muted py-5">
            <i class="bi bi-check2-all fs-1 d-block mb-2 text-success"></i>{{ $fin ? __('Nothing is waiting for accounting.') : __('Nothing is waiting for your approval.') }}
        </div></div>
    @endforelse
</div>
@endsection
