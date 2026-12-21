{{--
    "Completed Work History" popup list (partials/_history_panel) — Workflow,
    Registration and Renewal resolution. Finished work needs no steps, so each
    person is shown as the same tile as the Employees menu (partials/_employee_card
    inside .emp-tile-grid). The card's checkbox feeds the page's selection bar
    (download, export, edit…).

    2026-12-21 (owner): blocks from App\Support\HistoryFilter::timeline(), newest first —
    a team shows all its people together even when they were finished on different
    days / weeks / months (heading shows the first – last finish date); people without
    a team are grouped by the day they were finished. Each tile shows its finish date.

    @include('partials._history_employee_tiles', [
        'blocks' => HistoryFilter::timeline(...),
        'historyEmployerId' => the job's employer — flags people notified out
                               or now with another employer,
    ])
--}}
@php
    $fmt = fn ($d) => $d ? $d->format('d/m/Y') : null;
    // opens unfiltered: show the newest ~400 people (whole blocks — a team is never cut), the rest via the filters
    $shown = 0; $hiddenPeople = 0; $limit = 400;
@endphp
@foreach($blocks as $block)
    @if($shown >= $limit)
        @php $hiddenPeople += $block['employees']->count(); @endphp
        @continue
    @endif
    @php $shown += $block['employees']->count(); @endphp
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2 mt-3 history-team-heading" data-history-block="{{ $block['team'] !== '' ? 'team' : ($block['day'] ? 'day' : 'none') }}">
        @if($block['team'] !== '')
            <i class="bi bi-people-fill text-primary"></i>
            <span class="fw-bold">{{ $block['team'] }}</span>
            <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">{{ $block['employees']->count() }}</span>
            @if($block['latest'])
                <span class="small text-muted"><i class="bi bi-calendar-check me-1"></i>{{ __('Finished') }}
                    {{ $fmt($block['first']) === $fmt($block['latest']) ? $fmt($block['latest']) : $fmt($block['first']).' – '.$fmt($block['latest']) }}</span>
            @endif
        @elseif($block['day'])
            <i class="bi bi-calendar-check text-secondary"></i>
            <span class="fw-bold">{{ __('Finished') }} {{ $fmt($block['latest']) }}</span>
            <span class="small text-muted">· {{ __('No Team') }}</span>
            <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">{{ $block['employees']->count() }}</span>
        @else
            <i class="bi bi-calendar-x text-secondary"></i>
            <span class="fw-bold">{{ __('No date (older records)') }}</span>
            <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">{{ $block['employees']->count() }}</span>
        @endif
    </div>
    <div class="list-group emp-tile-grid">
        @foreach($block['employees'] as $employee)
            <div>
            @include('partials._employee_card', [
                'employee' => $employee,
                'loop' => $loop,
                'idPrefix' => 'history-',
                'historyEmployerId' => $historyEmployerId,
            ])
            @if($d = $block['done'][$employee->id] ?? null)
                <div class="small text-muted mt-1 ms-1" data-history-done><i class="bi bi-check2-circle text-success me-1"></i>{{ __('Finished') }} {{ $fmt($d) }}</div>
            @endif
            </div>
        @endforeach
    </div>
@endforeach
@if($hiddenPeople)
    <div class="alert alert-secondary small mt-3 mb-0" data-history-more>
        <i class="bi bi-info-circle me-1"></i>{{ __('Showing the :shown most recent people — :more older ones are hidden. Choose a month or dates, or search, to see them.', ['shown' => $shown, 'more' => $hiddenPeople]) }}
    </div>
@endif
