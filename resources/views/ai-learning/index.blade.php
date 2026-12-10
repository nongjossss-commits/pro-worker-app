@extends('layouts.app')

@section('title', __('The AI wants to ask'))

@php
    $kindLabel = ['correction' => [__('AI value corrected'), 'bg-danger'], 'pattern' => [__('Pattern noticed'), 'bg-primary'], 'contradiction' => [__('Does not match what I learned'), 'bg-warning text-dark']];
@endphp

@section('content')
<div class="content-section">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
        <h2 class="mb-0"><i class="bi bi-patch-question"></i> {{ __('The AI wants to ask') }}</h2>
        <div class="d-flex gap-2">
            <a href="{{ route('ai-docs.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-inboxes"></i> {{ __('AI document hub') }}</a>
            <form method="POST" action="{{ route('ai-learning.run') }}">@csrf
                <button class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-repeat"></i> {{ __('Review usage now') }}</button></form>
        </div>
    </div>
    <p class="text-muted mb-3">{{ __('Every night the AI reads how the team edits employee data. When something looks different from what it learned, or a value it filled gets corrected, it asks here instead of guessing. Answer when you have time — answers you mark "remember" go into the knowledge book that the AI reads before every reply. The AI never changes data from this page.') }}</p>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><a class="nav-link @if ($tab === 'open') active @endif" href="?tab=open">{{ __('Questions') }} @if ($counts['open'])<span class="badge bg-danger">{{ $counts['open'] }}</span>@endif</a></li>
        <li class="nav-item"><a class="nav-link @if ($tab === 'done') active @endif" href="?tab=done">{{ __('Answered / closed') }}</a></li>
        <li class="nav-item"><a class="nav-link @if ($tab === 'knowledge') active @endif" href="?tab=knowledge">{{ __('Knowledge book') }} <span class="badge bg-secondary">{{ $counts['knowledge'] }}</span></a></li>
        <li class="nav-item"><a class="nav-link @if ($tab === 'week') active @endif" href="?tab=week">{{ __('This week') }}</a></li>
    </ul>

    @if ($tab === 'open')
        @forelse ($open as $q)
            <div class="card mb-3">
                <div class="card-body">
                    <div class="d-flex justify-content-between flex-wrap gap-2">
                        <div class="fw-semibold"><span class="badge {{ $kindLabel[$q->kind][1] ?? 'bg-secondary' }} me-1">{{ $kindLabel[$q->kind][0] ?? $q->kind }}</span>{{ $q->title }}</div>
                        <div class="small text-muted">{{ __('Seen :n times', ['n' => $q->seen_count]) }} · {{ optional($q->last_seen_at)->format('d/m/Y') }}</div>
                    </div>
                    <div class="mt-2" style="white-space: pre-line">{{ $q->body }}</div>
                    @if (! empty($q->evidence['examples']))
                        <details class="mt-2 small"><summary>{{ __('Examples') }}</summary>
                            <ul class="mb-0">@foreach (array_slice($q->evidence['examples'], 0, 10) as $e)
                                <li><a href="{{ route('employees.edit', $e['employee_id']) }}" target="_blank">#{{ $e['employee_id'] }}</a>
                                    @isset($e['from']) "{{ $e['from'] }}" → "{{ $e['to'] }}" @endisset @isset($e['value']) {{ $e['value'] }} @endisset · {{ $e['at'] }}</li>
                            @endforeach</ul></details>
                    @endif
                    <form method="POST" action="{{ route('ai-learning.answer', $q) }}" class="mt-3">@csrf
                        <textarea name="answer" class="form-control mb-2" rows="2" required placeholder="{{ __('Explain in your own words — what is right, and how to tell the cases apart') }}"></textarea>
                        <div class="d-flex flex-wrap gap-3 align-items-center">
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="remember" value="1" id="rem{{ $q->id }}" checked>
                                <label class="form-check-label small" for="rem{{ $q->id }}">{{ __('Remember this (add to the knowledge book)') }}</label></div>
                            <button class="btn btn-primary btn-sm">{{ __('Send answer') }}</button>
                            <button type="submit" form="dis{{ $q->id }}" class="btn btn-link btn-sm text-muted">{{ __('Not important — do not ask again') }}</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('ai-learning.dismiss', $q) }}" id="dis{{ $q->id }}" class="d-none">@csrf</form>
                </div>
            </div>
        @empty
            <div class="text-muted">{{ __('No questions right now. The AI reviews usage every night, or press "Review usage now".') }}</div>
        @endforelse
    @elseif ($tab === 'done')
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>{{ __('Question') }}</th><th>{{ __('Answer') }}</th><th>{{ __('By') }}</th><th></th></tr></thead>
            <tbody>@forelse ($done as $q)
                <tr><td><span class="badge {{ $kindLabel[$q->kind][1] ?? 'bg-secondary' }}">{{ $kindLabel[$q->kind][0] ?? $q->kind }}</span> {{ $q->title }}</td>
                    <td style="white-space: pre-line">{{ $q->status === 'dismissed' ? __('(not important)') : $q->answer }}</td>
                    <td class="small text-nowrap">{{ optional($q->answerer)->name }}<br>{{ optional($q->answered_at)->format('d/m/Y H:i') }}</td>
                    <td><form method="POST" action="{{ route('ai-learning.reopen', $q) }}">@csrf<button class="btn btn-link btn-sm">{{ __('Ask again') }}</button></form></td></tr>
            @empty <tr><td colspan="4" class="text-muted">—</td></tr> @endforelse</tbody>
        </table></div>
    @elseif ($tab === 'knowledge')
        <form method="POST" action="{{ route('ai-learning.knowledge.store') }}" class="card card-body mb-3">@csrf
            <div class="fw-semibold mb-2"><i class="bi bi-journal-plus"></i> {{ __('Teach the AI something') }}</div>
            <div class="row g-2">
                <div class="col-md-3"><input name="topic" class="form-control" maxlength="120" placeholder="{{ __('Topic (optional)') }}"></div>
                <div class="col-md-7"><textarea name="rule" class="form-control" rows="2" required placeholder="{{ __('e.g. MOU work permit cards say "Section 59 MOU" and expire 2 years after the border crossing date') }}"></textarea></div>
                <div class="col-md-2 d-grid"><button class="btn btn-primary">{{ __('Add') }}</button></div>
            </div>
            <div class="small text-muted mt-2">{{ __('You can also type in the AI chat: "Remember that …".') }}</div>
        </form>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>{{ __('Knowledge') }}</th><th>{{ __('From') }}</th><th>{{ __('By') }}</th><th></th></tr></thead>
            <tbody>@forelse ($knowledge as $k)
                <tr class="@if (! $k->active) text-muted @endif">
                    <td>@if ($k->topic)<div class="small fw-semibold">{{ $k->topic }}</div>@endif<div style="white-space: pre-line">{{ $k->rule }}</div></td>
                    <td class="small">{{ ['team' => __('Team'), 'answer' => __('Answer to the AI'), 'chat' => __('AI chat')][$k->source] ?? $k->source }}</td>
                    <td class="small text-nowrap">{{ optional($k->creator)->name }}<br>{{ $k->created_at->format('d/m/Y') }}</td>
                    <td class="text-nowrap">
                        <form method="POST" action="{{ route('ai-learning.knowledge.toggle', $k) }}" class="d-inline">@csrf
                            <button class="btn btn-sm {{ $k->active ? 'btn-outline-secondary' : 'btn-outline-success' }}">{{ $k->active ? __('Turn off') : __('Turn on') }}</button></form>
                        <form method="POST" action="{{ route('ai-learning.knowledge.destroy', $k) }}" class="d-inline ai-k-del">@csrf @method('DELETE')
                            <button type="button" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                    </td></tr>
            @empty <tr><td colspan="4" class="text-muted">{{ __('Nothing yet.') }}</td></tr> @endforelse</tbody>
        </table></div>
    @else
        <div class="row g-3 mb-3">
            @foreach ([['ai_created', __('Employees created by AI (approved)'), 'bi-person-plus'], ['ai_updated', __('Updates by AI (approved)'), 'bi-pencil-square'],
                       ['new_questions', __('New questions'), 'bi-patch-question'], ['answered', __('Answered'), 'bi-chat-left-text'], ['learned', __('New knowledge'), 'bi-journal-check']] as [$k, $label, $icon])
                <div class="col-6 col-md"><div class="card card-body text-center"><i class="bi {{ $icon }} fs-4"></i><div class="fs-3 fw-semibold">{{ $week[$k] }}</div><div class="small text-muted">{{ $label }}</div></div></div>
            @endforeach
        </div>
        <div class="small text-muted mb-2">{{ __('Last 7 days, since :d', ['d' => $week['from']->format('d/m/Y')]) }} · {{ __(':n questions still open', ['n' => $week['open_questions']]) }}</div>
        @if ($week['corrections']->isNotEmpty())
            <div class="fw-semibold mt-3">{{ __('Where the AI still makes mistakes') }}</div>
            <ul>@foreach ($week['corrections'] as $c)<li>{{ $c->title }}</li>@endforeach</ul>
        @endif
    @endif
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.ai-k-del button').forEach(b => b.addEventListener('click', async () => {
    if (await appConfirm(@json(__('Delete this knowledge? The AI will no longer use it.')), { danger: true })) b.closest('form').submit();
}));
</script>
@endpush
