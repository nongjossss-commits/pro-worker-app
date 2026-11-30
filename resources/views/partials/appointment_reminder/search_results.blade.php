{{-- Combined calendar search results: by date, then by employer (2026-11-30).
     $province = App\Support\ProvinceMatcher::detect() result when the words name a
     province (search by appointment place only), $textMode = searched as plain text. --}}
@php
    $province = $province ?? null;
    $textMode = $textMode ?? false;
    $count = $count ?? $groups->sum(fn ($g) => $g->items->count());
@endphp
@if($province)
    <div class="alert alert-primary d-flex flex-wrap align-items-center gap-2 py-2 px-3 mb-2 small appt-place-banner">
        <i class="bi bi-geo-alt-fill"></i>
        <span>{!! __('Appointments in :province province: :count', ['province' => '<strong>' . e($province['name']) . '</strong>', 'count' => '<strong>' . $count . '</strong>']) !!}</span>
        <span class="text-body-secondary w-100" style="font-size:.75rem;" title="{{ implode(', ', $province['terms']) }}">
            {{ __('Searched in the appointment place for: :words', ['words' => \Illuminate\Support\Str::limit(implode(', ', $province['terms']), 160)]) }}
        </span>
        <button type="button" class="btn btn-link btn-sm p-0 small" data-appt-search-mode="text">
            <i class="bi bi-fonts me-1"></i>{{ __('Search ":q" in names / numbers instead', ['q' => $search]) }}
        </button>
    </div>
@elseif($textMode && \App\Support\ProvinceMatcher::detect($search))
    <div class="alert alert-light border d-flex flex-wrap align-items-center gap-2 py-2 px-3 mb-2 small appt-place-banner">
        <i class="bi bi-fonts"></i>
        <span>{{ __('Searched as text (names, numbers and appointment place).') }}</span>
        <button type="button" class="btn btn-link btn-sm p-0 small" data-appt-search-mode="auto">
            <i class="bi bi-geo-alt me-1"></i>{{ __('Search by province of the appointment place') }}
        </button>
    </div>
@endif
@if($groups->isEmpty())
    @include('partials.appointment_reminder._no_results')
@else
    @foreach($groups as $group)
        @include('partials.appointment_reminder._date_header', ['dateLabel' => $group->date_label, 'count' => $group->items->count()])
        @foreach(($group->employers ?? collect([(object) ['name' => null, 'items' => $group->items]])) as $emp)
            @if($emp->name !== null)
                <div class="d-flex align-items-center gap-2 px-2 pt-2 pb-1 small fw-semibold text-body-secondary appt-employer-head">
                    <i class="bi bi-building"></i>
                    <span class="text-truncate">{{ $emp->name }}</span>
                    <span class="badge bg-body-secondary text-body-secondary border rounded-pill">{{ $emp->items->count() }}</span>
                </div>
            @endif
            @php($items = $emp->items)
            @include('partials.appointment_reminder.day_list')
        @endforeach
    @endforeach
@endif
