@extends('layouts.app')

@section('title', __('AI document handbook'))

@php
    $periodBadge = [
        'current' => ['bg-success', __('In use')],
        'upcoming' => ['bg-info text-dark', __('Not started yet')],
        'expired' => ['bg-secondary', __('Old form (period ended)')],
    ];
@endphp

@section('content')
<div class="content-section">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
        <h2 class="mb-0"><i class="bi bi-journal-bookmark"></i> {{ __('AI document handbook') }}</h2>
        <div class="d-flex gap-2">
            <a href="{{ route('ai-learning.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-patch-question"></i> {{ __('The AI wants to ask') }}</a>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#guideNew"><i class="bi bi-plus-lg"></i> {{ __('Add document type') }}</button>
        </div>
    </div>
    <p class="text-muted mb-3">{{ __('Teach the AI one document type at a time: upload clear samples (PDF or photos, many pages), draw a box on each piece of information and say what it is. Add the period this form is used, the hand-over rules and anything to watch out for. The AI reads this handbook when it checks documents.') }}</p>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="collapse @if ($errors->any()) show @endif mb-3" id="guideNew">
        <div class="card"><div class="card-body">
            <form method="POST" action="{{ route('ai-guides.store') }}" class="row g-2 align-items-end">@csrf
                <div class="col-md-5">
                    <label class="form-label small">{{ __('Document type name') }}</label>
                    <input type="text" name="name" class="form-control" required maxlength="255" value="{{ old('name') }}" placeholder="{{ __('e.g. Work permit card, resolution 24 Sep 2024 (front)') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small">{{ __('Category') }}</label>
                    <select name="category" class="form-select" required>
                        @foreach ($categories as $k => $label)<option value="{{ $k }}" @selected(old('category', $cat) === $k)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-primary w-100"><i class="bi bi-arrow-right-circle"></i> {{ __('Create and add samples') }}</button>
                </div>
            </form>
        </div></div>
    </div>

    <ul class="nav nav-pills mb-3 flex-wrap gap-1">
        <li class="nav-item"><a class="nav-link py-1 @if ($cat === '') active @endif" href="{{ route('ai-guides.index') }}">{{ __('All') }} <span class="badge bg-secondary">{{ $counts->sum() }}</span></a></li>
        @foreach ($categories as $k => $label)
            <li class="nav-item"><a class="nav-link py-1 @if ($cat === $k) active @endif" href="{{ route('ai-guides.index', ['category' => $k]) }}">{{ $label }} @if ($counts[$k] ?? 0)<span class="badge bg-secondary">{{ $counts[$k] }}</span>@endif</a></li>
        @endforeach
    </ul>

    @if ($guides->isEmpty())
        <div class="text-center text-muted py-5 border rounded bg-body-tertiary">
            <i class="bi bi-journal-plus fs-1 d-block mb-2"></i>{{ __('No document types yet. Press "Add document type" to teach the AI the first one.') }}
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr>
                    <th>{{ __('Document type') }}</th><th>{{ __('Category') }}</th><th>{{ __('Period used') }}</th>
                    <th class="text-center">{{ __('Pages') }}</th><th class="text-center">{{ __('Boxes') }}</th><th>{{ __('Last edited') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($guides as $g)
                    @php [$pbClass, $pbLabel] = $periodBadge[$g->period()]; @endphp
                    <tr class="@if (! $g->active || $g->period() === 'expired') text-muted @endif">
                        <td>
                            <a href="{{ route('ai-guides.edit', $g) }}" class="fw-semibold">{{ $g->name }}</a>
                            @unless ($g->active)<span class="badge bg-secondary ms-1">{{ __('Not used by the AI') }}</span>@endunless
                            @if ($g->workPermitType)<div class="small text-muted"><i class="bi bi-person-badge"></i> {{ $g->workPermitType->name }}</div>@endif
                        </td>
                        <td>{{ $categories[$g->category] ?? $g->category }}</td>
                        <td>
                            <span class="badge {{ $pbClass }}">{{ $pbLabel }}</span>
                            <div class="small text-muted">{{ $g->valid_from?->format('d/m/Y') ?? '…' }} – {{ $g->valid_until?->format('d/m/Y') ?? '…' }}</div>
                        </td>
                        <td class="text-center">{{ $g->pages_count }}</td>
                        <td class="text-center">@if ($g->marks_count){{ $g->marks_count }}@else<span class="text-warning" title="{{ __('No boxes yet') }}"><i class="bi bi-exclamation-circle"></i></span>@endif</td>
                        <td class="small">{{ $g->updated_at?->format('d/m/Y H:i') }}<div class="text-muted">{{ $g->updater?->name }}</div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
