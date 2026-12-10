@extends('layouts.app')

@section('title', __('AI document hub'))

@php
    $empName = fn ($e) => $e ? ($e->employerNameTh ?: $e->employerNameEn) : __('Employer not chosen yet');
@endphp

@section('content')
<div class="content-section">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
        <h2 class="mb-0"><i class="bi bi-inboxes"></i> {{ __('AI document hub') }}</h2>
        @can('edit-employees')
            @php $aiAsk = \App\Models\AiQuestion::where('status', 'open')->count(); @endphp
            <a href="{{ route('ai-learning.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-patch-question"></i> {{ __('The AI wants to ask') }}
                @if ($aiAsk)<span class="badge bg-danger">{{ $aiAsk }}</span>@endif</a>
        @endcan
    </div>
    <p class="text-muted mb-3">{{ __('Everyone with access works from the same queue: anyone free can check and approve with their own login. The system records who imported each set and who approved each person. Nothing is saved until someone approves.') }}</p>

    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="alert {{ $online ? 'alert-success' : 'alert-warning' }} py-2 small">
        <i class="bi bi-circle-fill me-1"></i>{{ $online ? __('AI computer is online') : __('AI computer is offline — your files will wait in the queue until it is back.') }}
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <form method="POST" action="{{ route('ai-docs.store') }}" enctype="multipart/form-data" class="card card-body h-100" id="aiDocForm">
                @csrf
                <div class="fw-semibold mb-2"><i class="bi bi-person-plus"></i> {{ __('New employees from documents') }}</div>
                <div class="small text-muted mb-2">{{ __('Upload one PDF or photo set per employee (name the file after the employee).') }}</div>
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label small">{{ __('Employer (can be changed per person later)') }}</label>
                        <select name="employer_id" class="form-select">
                            <option value="">{{ __('-- Choose later --') }}</option>
                            @foreach ($employers as $e)<option value="{{ $e->id }}">{{ $e->employerNameTh ?: $e->employerNameEn }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">{{ __('Document files (PDF / JPG / PNG, up to 20 files)') }}</label>
                        <input type="file" name="files[]" class="form-control" multiple required accept=".pdf,.jpg,.jpeg,.png">
                    </div>
                    <div class="col-md-2 d-grid">
                        <button class="btn btn-primary" type="submit" id="aiDocSend"><i class="bi bi-upload"></i> {{ __('Send to AI') }}</button>
                    </div>
                </div>
            </form>
        </div>
        @if ($canUpdate)
        <div class="col-lg-4">
            <a href="{{ route('ai-updates.index') }}" class="card card-body h-100 text-decoration-none">
                <div class="fw-semibold mb-2"><i class="bi bi-arrow-repeat"></i> {{ __('Update existing employees') }}</div>
                <div class="small text-muted">{{ __('Customer Excel, receipts, request forms, BT.52/55/56 and appointment slips → filled into existing employees and job cards.') }}</div>
                <div class="mt-auto pt-2 text-primary small">{{ __('Open') }} <i class="bi bi-arrow-right"></i></div>
            </a>
        </div>
        @endif
    </div>

    @if ($reading->isNotEmpty() || $failed->isNotEmpty())
        <div class="mb-3 small">
            @foreach ($reading as $j)
                <a href="{{ route('ai-docs.show', $j) }}" class="badge bg-info text-dark text-decoration-none me-1"><span class="spinner-border spinner-border-sm"></span> #{{ $j->id }} {{ __('AI is reading') }} · {{ optional($j->user)->name }}</a>
            @endforeach
            @foreach ($failed as $j)
                <a href="{{ route('ai-docs.show', $j) }}" class="badge bg-danger text-decoration-none me-1">#{{ $j->id }} {{ __('Failed') }}</a>
            @endforeach
        </div>
    @endif

    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
        <ul class="nav nav-tabs me-auto">
            <li class="nav-item"><a class="nav-link {{ $tab === 'pending' ? 'active' : '' }}" href="{{ route('ai-docs.index', ['tab' => 'pending', 'who' => $who]) }}">
                {{ __('Waiting for approval') }} <span class="badge bg-danger">{{ $pending->count() }}</span></a></li>
            <li class="nav-item"><a class="nav-link {{ $tab === 'done' ? 'active' : '' }}" href="{{ route('ai-docs.index', ['tab' => 'done', 'who' => $who]) }}">
                {{ __('Approved') }}</a></li>
        </ul>
        <div class="btn-group btn-group-sm">
            <a href="{{ route('ai-docs.index', ['tab' => $tab, 'who' => 'all']) }}" class="btn {{ $who === 'all' ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ __('All work') }}</a>
            <a href="{{ route('ai-docs.index', ['tab' => $tab, 'who' => 'mine']) }}" class="btn {{ $who === 'mine' ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ __('Imported by me') }}</a>
        </div>
    </div>

    <div class="list-group">
        @forelse ($tab === 'done' ? $done : $pending as $r)
            @php $j = $r['job']; @endphp
            @if ($r['kind'] === 'docs')
                @php $n = count($j->inputs ?? []); $made = count($j->created_employees ?? []);
                     $approvers = collect($j->approvals ?? [])->pluck('name')->unique()->implode(', '); @endphp
                <a href="{{ route('ai-docs.show', $j) }}" class="list-group-item list-group-item-action">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <span><i class="bi bi-person-plus text-primary"></i> <b>#{{ $j->id }}</b> {{ __('New employees') }} · {{ $empName($j->employer) }}
                            · {{ __(':n file(s)', ['n' => $n]) }} · <span class="{{ $made ? 'text-success' : '' }}">{{ __('created :a of :b', ['a' => $made, 'b' => $n]) }}</span></span>
                        <span class="small text-muted">{{ $j->created_at->format('d/m/Y H:i') }}</span>
                    </div>
                    <div class="small text-muted">
                        <i class="bi bi-upload"></i> {{ __('Imported by :name', ['name' => optional($j->user)->name ?? '—']) }}
                        @if ($approvers) · <i class="bi bi-person-check"></i> {{ __('Approved by :name', ['name' => $approvers]) }}@endif
                        @if ($j->closed_at && $made < $n) · <i class="bi bi-archive"></i> {{ __('Finished by :name', ['name' => optional($j->closer)->name ?? '—']) }}@endif
                    </div>
                </a>
            @else
                <a href="{{ route('ai-updates.show', $j) }}" class="list-group-item list-group-item-action">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <span><i class="bi {{ ['excel' => 'bi-file-earmark-excel text-success', 'people' => 'bi-person-gear text-info', 'batch' => 'bi-chat-square-text text-primary', 'workflow' => 'bi-calendar-event text-primary', 'resolution' => 'bi-calendar-check text-primary', 'finance' => 'bi-cash-coin text-warning'][$j->kind] ?? 'bi-receipt text-warning' }}"></i> <b>#U{{ $j->id }}</b>
                            {{ ['excel' => __('Update from Excel'), 'people' => __('Update employees from their documents'), 'batch' => __('Set update from chat'), 'workflow' => __('Workflow (chat command)'), 'resolution' => __('Resolution (chat command)'), 'finance' => __('Slips vs receipts')][$j->kind] ?? __('Receipts → job cards') }} · {{ $empName($j->employer) }} · {{ $j->file_name }}
                            @if ($r['pending'])<span class="badge bg-warning text-dark">{{ $j->status === 'mapping' ? __('Check columns') : __('Waiting for your decision') }}</span>@endif</span>
                        <span class="small text-muted">{{ $j->created_at->format('d/m/Y H:i') }}</span>
                    </div>
                    <div class="small text-muted">
                        <i class="bi bi-upload"></i> {{ __('Imported by :name', ['name' => optional($j->user)->name ?? '—']) }}
                        @if ($j->applied_at) · <i class="bi bi-person-check"></i> {{ __('Saved by :name on :d', ['name' => optional($j->applier)->name ?? '—', 'd' => $j->applied_at->format('d/m/Y H:i')]) }}
                            · {{ __(':n employee(s) updated.', ['n' => count($j->result['updated'] ?? [])]) }}@endif
                    </div>
                </a>
            @endif
        @empty
            <div class="text-muted small p-3">{{ $tab === 'done' ? __('Nothing approved yet.') : __('Nothing is waiting for approval.') }}</div>
        @endforelse
    </div>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('aiDocForm').addEventListener('submit', function () {
    const b = document.getElementById('aiDocSend');
    b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> {{ __('Uploading...') }}';
});
</script>
@endpush
