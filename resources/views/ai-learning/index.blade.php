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
            <a href="{{ route('ai-guides.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-journal-bookmark"></i> {{ __('AI document handbook') }}</a>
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
        <li class="nav-item"><a class="nav-link @if ($tab === 'morning') active @endif" href="?tab=morning"><i class="bi bi-sunrise"></i> {{ __('Morning report') }} @if (($morning['total'] ?? 0) > 0)<span class="badge bg-warning text-dark">{{ $morning['total'] }}</span>@endif</a></li>
        <li class="nav-item"><a class="nav-link @if ($tab === 'accuracy') active @endif" href="?tab=accuracy"><i class="bi bi-bullseye"></i> {{ __('AI accuracy') }}</a></li>
        <li class="nav-item"><a class="nav-link @if ($tab === 'changes') active @endif" href="?tab=changes"><i class="bi bi-clock-history"></i> {{ __('Changes made by AI') }}</a></li>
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
            <div class="small text-muted mt-2">{{ __('You can also type in the AI chat: "Remember that …".') }}
                {{ __('Everything here is shared: what one person teaches, the AI uses for everyone. Lessons from people without edit rights wait here until someone turns them on.') }}</div>
        </form>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>{{ __('Knowledge') }}</th><th>{{ __('From') }}</th><th>{{ __('By') }}</th><th></th></tr></thead>
            <tbody>@forelse ($knowledge as $k)
                <tr class="@if (! $k->active) text-muted @endif">
                    <td>@if ($k->topic)<div class="small fw-semibold">{{ $k->topic }}</div>@endif<div style="white-space: pre-line">{{ $k->rule }}</div></td>
                    <td class="small">{{ ['team' => __('Team'), 'answer' => __('Answer to the AI'), 'chat' => __('AI chat')][$k->source] ?? ($k->source === 'suggest' ? '' : $k->source) }}
                        @if ($k->source === 'suggest' && ! $k->active)<span class="badge text-bg-warning">{{ __('AI chat · waiting for approval') }}</span>@elseif ($k->source === 'suggest'){{ __('AI chat') }}@endif</td>
                    <td class="small text-nowrap">{{ optional($k->creator)->name }}<br>{{ $k->created_at->format('d/m/Y') }}</td>
                    <td class="text-nowrap">
                        <form method="POST" action="{{ route('ai-learning.knowledge.toggle', $k) }}" class="d-inline">@csrf
                            <button class="btn btn-sm {{ $k->active ? 'btn-outline-secondary' : 'btn-outline-success' }}">{{ $k->active ? __('Turn off') : __('Turn on') }}</button></form>
                        <form method="POST" action="{{ route('ai-learning.knowledge.destroy', $k) }}" class="d-inline ai-k-del">@csrf @method('DELETE')
                            <button type="button" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                    </td></tr>
            @empty <tr><td colspan="4" class="text-muted">{{ __('Nothing yet.') }}</td></tr> @endforelse</tbody>
        </table></div>
    @elseif ($tab === 'morning')
        {{-- 2026-12-10: รายงานตอนเช้าจาก AI — AI ไม่แก้ข้อมูลเอง มีแต่ใบเสนอที่รอคนอนุมัติ --}}
        @php $lv = ['danger' => ['bi-exclamation-octagon text-danger', 'border-danger'], 'warning' => ['bi-exclamation-triangle text-warning', 'border-warning'], 'proposal' => ['bi-file-earmark-check text-primary', 'border-primary'], 'info' => ['bi-info-circle text-secondary', '']]; @endphp
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="text-muted small">{{ __('Every morning at 06:20 the AI looks for things that need doing and prepares change proposals for a person to approve. It never changes data by itself.') }}
                @if ($morning) · {{ __('Checked at :t', ['t' => \Illuminate\Support\Carbon::parse($morning['at'])->format('d/m/Y H:i')]) }}@endif</div>
            <form method="POST" action="{{ route('ai-learning.morning') }}">@csrf<button class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-repeat"></i> {{ __('Check now') }}</button></form>
        </div>
        @if ($morning && ! $morning['hub_online'])
            <div class="alert alert-warning small mb-2"><i class="bi bi-plug"></i> {{ __('The office AI computer was not online when this report was made — chat questions and documents wait until it is on.') }}</div>
        @endif
        @forelse ($morning['items'] ?? [] as $it)
            <div class="card mb-2 {{ $lv[$it['level']][1] ?? '' }}"><div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
                <i class="bi {{ $lv[$it['level']][0] ?? 'bi-dot' }} fs-5"></i>
                <div class="flex-grow-1">{{ $it['title'] }} <span class="badge bg-light text-dark border">{{ number_format($it['count']) }}</span></div>
                @if ($it['url'])<a href="{{ $it['url'] }}" class="btn btn-sm {{ $it['level'] === 'proposal' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $it['level'] === 'proposal' ? __('Review and approve') : __('Open') }}</a>@endif
                @if ($it['ask'])<button type="button" class="btn btn-sm btn-outline-secondary aia-ask" data-ask="{{ $it['ask'] }}"><i class="bi bi-chat-dots"></i> {{ __('Ask the AI for the list') }}</button>@endif
            </div></div>
        @empty
            <div class="text-muted">{{ $morning ? __('Nothing to look at this morning.') : __('No report yet — press "Check now" or wait for tomorrow morning.') }}</div>
        @endforelse
        <script>
            // ปุ่ม "ถาม AI ขอรายชื่อ": เปิดหน้าต่างแชทแล้วใส่คำถามไว้ให้ (ผู้ใช้กดส่งเอง)
            document.querySelectorAll('.aia-ask').forEach(b => b.addEventListener('click', () => {
                const panel = document.getElementById('aiaPanel'), input = document.getElementById('aiaInput');
                if (panel && !panel.classList.contains('open')) document.getElementById('aiaFab')?.click();
                if (input) { input.value = b.dataset.ask; input.focus(); }
            }));
        </script>
    @elseif ($tab === 'accuracy')
        {{-- 2026-12-10: ความแม่นของ AI — เทียบค่าที่ AI เสนอ กับค่าที่คนบันทึกจริง --}}
        @php $acc = $accuracy; $kindName = ['docs' => __('Receipts → job cards'), 'excel' => __('Excel updates'), 'people' => __('Employees from their documents'), 'batch' => __('Chat command (edit data)'), 'workflow' => __('Workflow (chat command)'), 'resolution' => __('Resolution (chat command)'), 'finance' => __('Slips vs receipts')]; @endphp
        <p class="text-muted small">{{ __('Compares what the AI proposed with what people actually saved, over the last :d days. Fields counted from when this report started (2026-12-10). Low numbers = check those fields carefully before saving.', ['d' => $acc['days']]) }}</p>
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3"><div class="card card-body text-center"><div class="fs-2 fw-semibold">{{ $acc['overall'] === null ? '—' : $acc['overall'].'%' }}</div><div class="small text-muted">{{ __('Fields read right (no correction)') }}</div></div></div>
            <div class="col-6 col-md-3"><div class="card card-body text-center"><div class="fs-2 fw-semibold">{{ $acc['people'] }}</div><div class="small text-muted">{{ __('Employees created from documents') }}</div></div></div>
            <div class="col-6 col-md-3"><div class="card card-body text-center"><div class="fs-2 fw-semibold">{{ $acc['pages_rate'] === null ? '—' : $acc['pages_rate'].'%' }}</div><div class="small text-muted">{{ __('Pages sorted right') }} ({{ $acc['pages'] }})</div></div></div>
            <div class="col-6 col-md-3"><div class="card card-body text-center"><div class="fs-2 fw-semibold">{{ $acc['proposals']->sum('saved') }} / {{ $acc['proposals']->sum('made') }}</div><div class="small text-muted">{{ __('Change proposals saved / made') }}</div></div></div>
        </div>
        <h6>{{ __('Reading documents, field by field') }}</h6>
        <div class="table-responsive mb-3"><table class="table table-sm align-middle">
            <thead><tr><th>{{ __('Field') }}</th><th class="text-end">{{ __('Right') }}</th><th class="text-end">{{ __('Corrected by a person') }}</th><th class="text-end">{{ __('Left empty by AI') }}</th><th style="width:30%">{{ __('Accuracy') }}</th></tr></thead>
            <tbody>@forelse ($acc['fields'] as $r)
                <tr><td>{{ $r['label'] }}</td><td class="text-end">{{ $r['right'] }}</td><td class="text-end">{{ $r['fixed'] }}</td><td class="text-end">{{ $r['missed'] }}</td>
                    <td>@if ($r['rate'] !== null)<div class="progress" style="height:18px"><div class="progress-bar {{ $r['rate'] >= 95 ? 'bg-success' : ($r['rate'] >= 80 ? 'bg-warning' : 'bg-danger') }}" style="width: {{ max(8, $r['rate']) }}%">{{ $r['rate'] }}%</div></div>@else — @endif</td></tr>
            @empty <tr><td colspan="5" class="text-muted">{{ __('No data yet — the numbers appear after people confirm employees created from documents.') }}</td></tr> @endforelse</tbody>
        </table></div>
        {{-- 2026-12-21: ที่ AI จัดหน้าเอกสารผิดช่องแล้วคนย้าย — AI จำไว้ใช้ครั้งหน้า (ทั้งหน้าตาการจัดหน้าและคำบนหน้า) --}}
        <h6>{{ __('Pages people moved to another slot (the AI remembers these)') }}</h6>
        <div class="table-responsive mb-3"><table class="table table-sm align-middle">
            <thead><tr><th>{{ __('AI thought it was') }}</th><th>{{ __('AI put it in') }}</th><th>{{ __('People moved it to') }}</th><th class="text-end">{{ __('Times') }}</th></tr></thead>
            <tbody>@php $tl = \App\Services\AiAssistant\DocDraft::typeLabels(); @endphp
            @forelse ($acc['moves'] ?? [] as $m)
                <tr><td>{{ $tl[$m['ai_type']] ?? ($m['ai_type'] ?: '—') }}</td><td>{{ $m['from'] }}</td><td class="fw-semibold">{{ $m['to'] }}</td><td class="text-end">{{ $m['n'] }}</td></tr>
            @empty <tr><td colspan="4" class="text-muted">{{ __('Nothing yet.') }}</td></tr> @endforelse</tbody>
        </table></div>
        <h6>{{ __('Change proposals') }}</h6>
        <div class="table-responsive"><table class="table table-sm">
            <thead><tr><th>{{ __('Kind') }}</th><th class="text-end">{{ __('Made') }}</th><th class="text-end">{{ __('Saved by a person') }}</th><th class="text-end">{{ __('Items saved') }}</th></tr></thead>
            <tbody>@forelse ($acc['proposals'] as $p)
                <tr><td>{{ $kindName[$p['kind']] ?? $p['kind'] }}</td><td class="text-end">{{ $p['made'] }}</td><td class="text-end">{{ $p['saved'] }}</td><td class="text-end">{{ $p['items'] }}</td></tr>
            @empty <tr><td colspan="4" class="text-muted">{{ __('Nothing yet.') }}</td></tr> @endforelse</tbody>
        </table></div>
    @elseif ($tab === 'changes')
        {{-- 2026-12-10: ทุกการบันทึกที่มาจากงาน AI — คนที่อยู่ในคอลัมน์ "อนุมัติโดย" คือคนกดบันทึก --}}
        <p class="text-muted small">{{ __('Every save that came from AI work. The AI never saves by itself — the person shown approved each one. Newest first (last :n).', ['n' => $changes->count()]) }}</p>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>{{ __('When') }}</th><th>{{ __('Approved by') }}</th><th>{{ __('What') }}</th><th>{{ __('Details') }}</th></tr></thead>
            <tbody>@forelse ($changes as $c)
                @php $pr = $c->properties ?? []; @endphp
                <tr>
                    <td class="small text-nowrap">{{ $c->created_at?->format('d/m/Y H:i') }}</td>
                    <td class="small">{{ $c->user->name ?? '—' }}</td>
                    <td class="small">{{ $c->description }}@if ($c->subject_type) <span class="text-muted">· {{ class_basename($c->subject_type) }} #{{ $c->subject_id }}</span>@endif</td>
                    <td class="small">@if (! empty($pr['new']))
                            @foreach (array_slice($pr['new'], 0, 6, true) as $k => $v)<div><span class="text-muted">{{ $k }}:</span> {{ \Illuminate\Support\Str::limit((string) ($pr['old'][$k] ?? '—'), 30) }} → <b>{{ \Illuminate\Support\Str::limit((string) $v, 30) }}</b></div>@endforeach
                        @endif</td>
                </tr>
            @empty <tr><td colspan="4" class="text-muted">{{ __('Nothing yet.') }}</td></tr> @endforelse</tbody>
        </table></div>
        @if (auth()->user()->hasAnyRole(['admin', 'super-admin']))<a href="{{ route('admin.activity-logs.index') }}" class="small">{{ __('Full activity log') }} →</a>@endif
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
