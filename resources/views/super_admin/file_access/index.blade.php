@extends('layouts.app')

@section('title', __('File access history'))

@section('content')
{{-- who opened which personal document, when (security 2026-12-01) --}}
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="fw-bold mb-0"><i class="bi bi-shield-lock me-2 text-primary"></i>{{ __('File access history') }}</h2>
        <a href="{{ route('admin.activity-logs.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>{{ __('Activity Logs') }}</a>
    </div>
    <div class="alert alert-info small py-2">
        <i class="bi bi-info-circle me-1"></i>{{ __('Personal documents (passports, ID cards, signatures, slips …) opened by signed-in staff. One line per person, file and day — "times" counts the rest of that day.') }}
    </div>

    @if(! $ready)
        <div class="alert alert-warning">{{ __('This needs a database update first (php artisan migrate).') }}</div>
    @else
    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3"><input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="{{ __('Employee name / passport / file') }}"></div>
        <div class="col-md-3">
            <select name="user_id" class="form-select form-select-sm">
                <option value="">— {{ __('Everyone') }} —</option>
                @foreach($users as $u)
                    <option value="{{ $u->id }}" @selected((string) request('user_id') === (string) $u->id)>{{ $u->name }} ({{ $u->email }})</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto"><input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm"></div>
        <div class="col-auto"><input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm"></div>
        <div class="col-auto"><button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button></div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Who') }}</th>
                        <th>{{ __('Employee / file') }}</th>
                        <th class="text-center">{{ __('Times') }}</th>
                        <th>{{ __('First / last') }}</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($rows as $r)
                    @php $emp = $owners[$r->path] ?? null; @endphp
                    <tr>
                        <td class="small text-nowrap">{{ \Carbon\Carbon::parse($r->day)->format('d/m/Y') }}</td>
                        <td class="small">{{ $userNames[$r->user_id] ?? ('#' . $r->user_id) }}</td>
                        <td class="small">
                            @if($emp)
                                <div class="fw-semibold">{{ $emp->employeeNameEn ?: $emp->employeeNameTh }} <span class="text-muted fw-normal">{{ $emp->employeePassport }}</span></div>
                                <div class="text-muted">{{ optional($emp->employer)->employerNameTh }}</div>
                            @endif
                            <a href="{{ asset('storage/' . $r->path) }}" target="_blank" class="text-break">{{ $r->path }}</a>
                        </td>
                        <td class="text-center small">{{ $r->hits }}</td>
                        <td class="small text-nowrap">{{ $r->first_at ? \Carbon\Carbon::parse($r->first_at)->format('H:i') : '-' }} – {{ $r->last_at ? \Carbon\Carbon::parse($r->last_at)->format('H:i') : '-' }}</td>
                        <td class="small text-muted">{{ $r->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">{{ __('Nothing here.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</div>
@endsection
