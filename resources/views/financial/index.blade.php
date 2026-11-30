@extends('layouts.app')

@section('content')
<x-help-button manual="finance" title="{{ __('Finance') }}" />
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 text-gray-800">{{ __('Financial Hub') }}</h1>
        <div>
            <button type="button" class="btn btn-success me-2" data-bs-toggle="modal" data-bs-target="#monthlyReportModal">
                <i class="bi bi-file-earmark-excel me-1"></i> {{ __('Monthly Report') }}
            </button>
            <a href="{{ route('finance.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1"></i> {{ __('Create Manual Bill') }}
            </a>
        </div>
    </div>

    <!-- Nav tabs -->
    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link {{ $tab == 'overview' ? 'active' : '' }}" href="{{ route('finance.index', ['tab' => 'overview']) }}">
                <i class="bi bi-pie-chart me-1"></i> {{ __('Overview') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="{{ route('finance.ledger.index') }}">
                <i class="bi bi-journal-bookmark me-1"></i> {{ __('Ledger') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="{{ route('finance.tax-invoices.index') }}">
                <i class="bi bi-receipt-cutoff me-1"></i> {{ __('Tax Invoices') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="{{ route('finance.credit-notes.index') }}">
                <i class="bi bi-file-earmark-minus me-1"></i> {{ __('Credit Notes') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="{{ route('finance.wht-certificates.index') }}">
                <i class="bi bi-file-earmark-text me-1"></i> {{ __('WHT Certs') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="{{ route('finance.tax-reports.index') }}">
                <i class="bi bi-bar-chart-line me-1"></i> {{ __('Tax Reports') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="{{ route('finance.reconciliation.index') }}">
                <i class="bi bi-check2-square me-1"></i> {{ __('Reconciliation') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="{{ route('finance.audit.index') }}">
                <i class="bi bi-clock-history me-1"></i> {{ __('Audit Log') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab == 'wht' ? 'active' : '' }}" href="{{ route('finance.index', ['tab' => 'wht']) }}">
                <i class="bi bi-receipt me-1"></i> {{ __('WHT Tracking') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab == 'expenses' ? 'active' : '' }}" href="{{ route('finance.index', ['tab' => 'expenses']) }}">
                <i class="bi bi-cash-stack me-1"></i> {{ __('General Expenses') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab == 'workflow' ? 'active' : '' }}" href="{{ route('finance.index', ['tab' => 'workflow']) }}">
                <i class="bi bi-briefcase me-1"></i> {{ __('Workflow & Pre Production') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab == 'registration' ? 'active' : '' }}" href="{{ route('finance.index', ['tab' => 'registration']) }}">
                <i class="bi bi-person-plus me-1"></i> {{ __('Registration Resolution') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab == 'renewal' ? 'active' : '' }}" href="{{ route('finance.index', ['tab' => 'renewal']) }}">
                <i class="bi bi-arrow-repeat me-1"></i> {{ __('Renewal Resolution') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab == 'manual' ? 'active' : '' }}" href="{{ route('finance.index', ['tab' => 'manual']) }}">
                <i class="bi bi-journal-text me-1"></i> {{ __('Manual Bills') }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab == 'quotations' ? 'active' : '' }}" href="{{ route('finance.index', ['tab' => 'quotations']) }}">
                <i class="bi bi-file-earmark-text me-1"></i> {{ __('Quotations') }}
            </a>
        </li>
        {{-- expense claims from job-card work expenses (2026-11-27) — own page --}}
        <li class="nav-item">
            <a class="nav-link" href="{{ route('expense-claims.index') }}">
                <i class="bi bi-receipt-cutoff me-1"></i> {{ __('Expense Claims') }}
            </a>
        </li>
        {{-- "ไม่คิดค่าใช้จ่าย" requests — own page; the number waiting for approval (2026-11-30) --}}
        @if(\Illuminate\Support\Facades\Schema::hasTable('finance_waivers'))
        @php $waiversPending = \App\Models\FinanceWaiver::where('status', 'pending')->count(); @endphp
        <li class="nav-item">
            <a class="nav-link" href="{{ route('finance.waivers.index') }}">
                <i class="bi bi-slash-circle me-1"></i> {{ __('No charge') }}
                @if($waiversPending)<span class="badge rounded-pill bg-warning text-dark">{{ $waiversPending }}</span>@endif
            </a>
        </li>
        @endif
    </ul>

    {{-- expense claims at a glance (2026-11-28) — details: Expense Claims page --}}
    @if($tab === 'overview' && \Illuminate\Support\Facades\Schema::hasTable('expense_claims')
        && (auth()->user()->can('view-finance') || auth()->user()->can('manage-expense-claims') || auth()->user()->can('approve-expense-claims')))
        @php $xc = \App\Services\Expenses\ExpenseClaimReport::hubSummary(); @endphp
        <div class="card shadow-sm mb-4 border-warning">
            <div class="card-header py-2 d-flex align-items-center">
                <strong class="small"><i class="bi bi-receipt-cutoff me-1 text-warning"></i>{{ __('Expense claims') }}</strong>
                <a href="{{ route('expense-claims.index') }}" class="btn btn-sm btn-outline-warning ms-auto py-0">{{ __('Open') }} <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="card-body py-2">
                <div class="row g-2 text-center small">
                    <div class="col-6 col-md-3"><a class="d-block text-decoration-none text-body" href="{{ route('expense-claims.index', ['view' => 'waiting']) }}">
                        <div class="text-muted">{{ __('Waiting to be claimed') }}</div>
                        <div class="fs-5 fw-bold text-warning">฿{{ number_format($xc['open']['total'], 2) }}</div>
                        <div class="text-muted">{{ $xc['open']['n'] }} {{ __('items') }} · {{ $xc['open']['people'] }} {{ __('people') }}</div></a></div>
                    <div class="col-6 col-md-3"><a class="d-block text-decoration-none text-body" href="{{ route('expense-claims.index', ['view' => 'claims', 'status' => 'pending']) }}">
                        <div class="text-muted">{{ __('Awaiting approval') }}</div>
                        <div class="fs-5 fw-bold">฿{{ number_format($xc['pending']['total'], 2) }}</div>
                        <div class="text-muted">{{ $xc['pending']['n'] }} {{ __('claims') }}</div></a></div>
                    <div class="col-6 col-md-3"><a class="d-block text-decoration-none text-body" href="{{ route('expense-claims.index', ['view' => 'claims', 'status' => 'approved']) }}">
                        <div class="text-muted">{{ __('Approved — awaiting payment') }}</div>
                        <div class="fs-5 fw-bold {{ $xc['approved']['total'] > 0 ? 'text-danger' : 'text-success' }}">฿{{ number_format($xc['approved']['total'], 2) }}</div>
                        <div class="text-muted">{{ $xc['approved']['n'] }} {{ __('claims') }}@if($xc['approved']['oldest_days'] > 0) · <span class="text-danger">{{ __(':n days waiting', ['n' => $xc['approved']['oldest_days']]) }}</span>@endif</div></a></div>
                    <div class="col-6 col-md-3"><a class="d-block text-decoration-none text-body" href="{{ route('expense-claims.index', ['view' => 'claims', 'status' => 'paid']) }}">
                        <div class="text-muted">{{ __('Paid this month') }}</div>
                        <div class="fs-5 fw-bold text-success">฿{{ number_format($xc['paid_month']['total'], 2) }}</div>
                        <div class="text-muted">{{ $xc['paid_month']['n'] }} {{ __('claims') }}</div></a></div>
                </div>
            </div>
        </div>
    @endif

    @if($tab === 'overview')
    @include('financial.tabs.overview')
    @elseif($tab === 'workflow')
    @include('financial.tabs.workflow')
    @elseif($tab === 'registration')
    @include('financial.tabs.registration')
    @elseif($tab === 'renewal')
    @include('financial.tabs.renewal')
    @elseif($tab === 'manual')
    @include('financial.tabs.manual')
    @elseif($tab === 'quotations')
    @include('financial.tabs.quotations')
    @elseif($tab === 'wht')
    @include('financial.tabs.wht')
    @elseif($tab === 'expenses')
    @include('financial.tabs.expenses')
    @endif
</div>

<!-- Monthly Report Modal -->
<div class="modal fade" id="monthlyReportModal" tabindex="-1" aria-labelledby="monthlyReportModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('finance.export_monthly') }}" method="GET">
                <div class="modal-header">
                    <h5 class="modal-title" id="monthlyReportModalLabel">{{ __('Export Monthly Report') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="report_month" class="form-label">{{ __('Select Month') }}</label>
                        <input type="month" class="form-control" id="report_month" name="month" required value="{{ date('Y-m') }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Biller Profile') }}</label>
                        <select class="form-select" name="biller_id">
                            <option value="all">{{ __('All Profiles') }}</option>
                            @foreach(\App\Models\FinancialProfile::where('type', 'biller')->get() as $profile)
                                <option value="{{ $profile->id }}">{{ $profile->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">{{ __('Export Type') }}</label>
                        <select class="form-select" name="export_type">
                            <option value="all">{{ __('All Income & Expenses (น้ำทั้งเนื้อ)') }}</option>
                            <option value="tax_only">{{ __('Tax Deductible Only (เฉพาะเนื้อๆ เพื่อยื่นภาษี)') }}</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-download"></i> {{ __('Download Report') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
