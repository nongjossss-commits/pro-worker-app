@extends('layouts.app')

@section('title', __('Check AI drafts'))

@section('content')
<div class="content-section">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <a href="{{ route('ai-docs.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> {{ __('Back') }}</a>
        <h2 class="mb-0 me-auto"><i class="bi bi-magic"></i> {{ __('Check AI drafts') }} #{{ $job->id }}</h2>
        @if ($job->isPending())
            <form method="POST" action="{{ route('ai-docs.close', $job) }}" id="aiDocClose">@csrf
                <button type="button" class="btn btn-sm btn-outline-success" id="aiDocCloseBtn"><i class="bi bi-archive"></i> {{ __('Finish this set') }}</button>
            </form>
        @endif
        @if ($job->user_id === auth()->id() || auth()->user()->hasRole('super-admin'))
        <form method="POST" action="{{ route('ai-docs.destroy', $job) }}" id="aiDocDelete">
            @csrf @method('DELETE')
            <button type="button" class="btn btn-sm btn-outline-danger" id="aiDocDeleteBtn"><i class="bi bi-trash"></i> {{ __('Delete this set') }}</button>
        </form>
        @endif
    </div>
    <div class="text-muted small mb-3">
        <i class="bi bi-upload"></i> {{ __('Imported by :name on :d', ['name' => optional($job->user)->name ?? '—', 'd' => $job->created_at->format('d/m/Y H:i')]) }}
        @if (! empty($job->options['destination']) && $job->options['destination'] !== 'employees')
            · <i class="bi bi-signpost"></i> {{ __('Menu: :menu', ['menu' => ['workflow' => 'Workflow', 'pre_production' => 'Pre-Production', 'registration' => __('Registration Resolution'), 'renewal' => __('Renewal Resolution')][$job->options['destination']] ?? $job->options['destination']]) }}
            {{ optional(\App\Models\WorkType::find($job->options['work_type_id'] ?? 0))->name }}{{ optional(\App\Models\ResolutionTab::find($job->options['tab_id'] ?? 0))->name }}
        @endif
        @if (! empty($job->options['from_chat'])) · <i class="bi bi-chat-dots"></i> {{ __('Sent from the AI chat') }}@endif
        @if ($job->closed_at) · <i class="bi bi-archive"></i> {{ __('Finished by :name on :d', ['name' => optional($job->closer)->name ?? '—', 'd' => $job->closed_at->format('d/m/Y H:i')]) }}@endif
    </div>

    @if ($job->status !== 'done')
        <div class="card card-body text-center py-5" id="aiDocWait" data-status-url="{{ route('ai-docs.status', $job) }}">
            @if ($job->status === 'failed')
                <div class="text-danger fs-5"><i class="bi bi-x-circle"></i> {{ __('The AI could not read this set.') }}</div>
                <div class="text-muted">{{ $job->error }}</div>
            @else
                <div class="spinner-border text-primary mx-auto mb-3"></div>
                <div class="fs-5">{{ $job->status === 'working' ? __('The AI is reading the documents… (about 5 seconds per page)') : __('Waiting in queue…') }}</div>
                @if ($queuedAhead)<div class="text-muted">{{ __(':n set(s) ahead of you', ['n' => $queuedAhead]) }}</div>@endif
                @unless ($online)<div class="text-warning mt-2">{{ __('AI computer is offline — your files will wait in the queue until it is back.') }}</div>@endunless
                <div class="text-muted small mt-2">{{ __('This page refreshes by itself.') }}</div>
            @endif
        </div>
    @else
        @php $o = $job->options ?? []; $dest0 = $o['destination'] ?? 'employees'; @endphp
        <div class="card card-body mb-3 py-2" id="aiDest">
            <div class="row g-2 align-items-center">
                <div class="col-auto fw-semibold"><i class="bi bi-signpost-split"></i> {{ __('When confirmed, create in:') }}</div>
                <div class="col-auto">
                    <select class="form-select form-select-sm" id="aiDestMenu">
                        @foreach (['employees' => __('Employee list only'), 'workflow' => 'Workflow', 'pre_production' => 'Pre-Production', 'registration' => __('Registration Resolution'), 'renewal' => __('Renewal Resolution')] as $k => $l)
                            <option value="{{ $k }}" @selected($dest0 === $k)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto" data-dest="workflow pre_production">
                    <select class="form-select form-select-sm" id="aiDestWork">
                        <option value="">{{ __('-- Work type --') }}</option>
                        @foreach (\App\Models\WorkType::orderBy('order')->get(['id', 'name']) as $w)<option value="{{ $w->id }}" @selected(($o['work_type_id'] ?? null) == $w->id)>{{ $w->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-auto" data-dest="registration renewal">
                    <select class="form-select form-select-sm" id="aiDestTab">
                        <option value="">{{ __('-- Resolution tab --') }}</option>
                        @foreach (\App\Models\ResolutionTab::orderBy('sort_order')->get(['id', 'name', 'type']) as $t)<option value="{{ $t->id }}" data-type="{{ $t->type }}" @selected(($o['tab_id'] ?? null) == $t->id)>{{ $t->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-12 small text-muted">{{ __('Workflow / Pre-Production: the employee is created, then added to a job card of that work type. Resolutions: the employee is created inside that resolution tab (and appears in the employee list too).') }}</div>
            </div>
        </div>
        <div class="alert alert-info small mb-3">
            <i class="bi bi-info-circle"></i> {{ __('Yellow fields are ones the AI is not sure about. Check every person, fix anything wrong, move files between slots if needed, then press Confirm. Pages the AI could not place are in “Not attached”.') }}
        </div>

        @foreach ($drafts as $i => $d)
            @php $done = ($job->created_employees ?? [])[$d['file']] ?? null; @endphp
            <div class="card mb-4 ai-draft {{ $done ? 'border-success' : '' }}" data-index="{{ $i }}" data-aidv-scope="{{ $i }}">
                <div class="card-header d-flex flex-wrap gap-2 align-items-center">
                    <strong class="me-2">{{ $i + 1 }}. {{ $d['file'] }}</strong>
                    @if ($d['has_mrz'])
                        <span class="badge bg-primary">{{ __('Passport read by MRZ') }} {{ ($d['mrz']['checks_ok'] ?? false) ? '✓' : '⚠' }}</span>
                    @else
                        <span class="badge bg-warning text-dark">{{ __('No passport found — fill in by hand') }}</span>
                    @endif
                    <span class="ms-auto ai-draft-status">
                        @if ($done)
                            @php $ap = ($job->approvals ?? [])[$d['file']] ?? null; @endphp
                            @if ($ap)<span class="small text-muted me-2"><i class="bi bi-person-check"></i> {{ __('Approved by :name on :d', ['name' => $ap['name'], 'd' => \Carbon\Carbon::parse($ap['at'])->format('d/m/Y H:i')]) }}</span>@endif
                            <a href="{{ route('employees.edit', $done) }}" class="btn btn-sm btn-success"><i class="bi bi-check2-circle"></i> {{ __('Created — open employee') }}</a>
                        @endif
                    </span>
                </div>
                <div class="card-body">
                    <div class="row g-4">
                        <div class="col-lg-5">
                            @if ($d['photo'])
                                <div class="d-flex align-items-center gap-2 mb-2 small">
                                    <img src="{{ route('ai-docs.file', [$job, $d['photo']]) }}" style="width:72px;height:96px;object-fit:cover;border-radius:6px;border:1px solid #dee2e6" alt="">
                                    <label class="form-check-label"><input type="checkbox" class="form-check-input me-1 f-photo" value="{{ $d['photo'] }}" checked> {{ __('Use this as the employee photo (cut from the passport)') }}</label>
                                </div>
                                @if (! empty($d['photo_sharp']))
                                    {{-- รูปเดียวกันที่การ์ดจอทำให้ชัดขึ้น: ค่าเริ่มต้น = รูปเดิม คนเลือกเอง --}}
                                    <div class="d-flex align-items-center gap-3 mb-2 small border rounded p-2 bg-light">
                                        <label class="text-center"><img src="{{ route('ai-docs.file', [$job, $d['photo']]) }}" style="width:72px;height:96px;object-fit:cover;border-radius:6px;border:1px solid #dee2e6" alt=""><br>
                                            <input type="radio" class="form-check-input f-photo-v" name="pv-{{ $i }}" value="{{ $d['photo'] }}" checked> {{ __('Original') }}</label>
                                        <label class="text-center"><a href="{{ route('ai-docs.file', [$job, $d['photo_sharp']]) }}" target="_blank"><img src="{{ route('ai-docs.file', [$job, $d['photo_sharp']]) }}" style="width:72px;height:96px;object-fit:cover;border-radius:6px;border:1px solid #dee2e6" alt=""></a><br>
                                            <input type="radio" class="form-check-input f-photo-v" name="pv-{{ $i }}" value="{{ $d['photo_sharp'] }}"> {{ __('Sharpened (AI)') }}</label>
                                        <span class="text-muted">{{ __('The AI computer made a sharper copy of the photo. Compare the face carefully — use it only if it still looks exactly like the person.') }}</span>
                                    </div>
                                @endif
                            @endif
                            <div class="row g-2 small">
                                <div class="col-12">
                                    <label class="form-label mb-0">{{ __('Employer') }} <span class="text-danger">*</span></label>
                                    <select class="form-select form-select-sm f-employer">
                                        <option value="">{{ __('-- Select --') }}</option>
                                        @foreach ($employers as $e)
                                            <option value="{{ $e->id }}" @selected($job->employer_id == $e->id)>{{ $e->display_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                @php
                                    $f = $d['fields']; $u = array_flip($d['unsure']);
                                    $cls = fn ($k) => 'form-control form-control-sm'.(isset($u[$k]) ? ' bg-warning-subtle' : '');
                                    $scls = fn ($k) => 'form-select form-select-sm'.(isset($u[$k]) ? ' bg-warning-subtle' : '');
                                @endphp
                                <div class="col-4">
                                    <label class="form-label mb-0">{{ __('Prefix (EN)') }}</label>
                                    <select class="{{ $scls('employeeTitleEn') }}" data-f="employeeTitleEn">
                                        @foreach (['', 'Mr.', 'Miss', 'Mrs.'] as $t)<option value="{{ $t }}" @selected(($f['employeeTitleEn'] ?? '') === $t)>{{ $t ?: '-' }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-8">
                                    <label class="form-label mb-0">{{ __('Full Name (EN)') }} <span class="text-danger">*</span></label>
                                    <input class="{{ $cls('employeeNameEn') }}" data-f="employeeNameEn" value="{{ $f['employeeNameEn'] }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('Nationality') }}</label>
                                    <select class="{{ $scls('employeeNationality') }}" data-f="employeeNationality">
                                        @foreach (['', 'เมียนมา', 'ลาว', 'กัมพูชา', 'เวียดนาม'] as $n)<option value="{{ $n }}" @selected(($f['employeeNationality'] ?? '') === $n)>{{ $n ?: '-' }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('Passport No.') }}</label>
                                    <input class="{{ $cls('employeePassport') }}" data-f="employeePassport" value="{{ $f['employeePassport'] }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('Passport type') }}
                                        @if (!empty($d['mrz']['doc']))<span class="text-muted">({{ __('code') }} {{ $d['mrz']['doc'] }})</span>@endif</label>
                                    @if (($f['employeeNationality'] ?? '') === 'กัมพูชา')
                                        <select class="form-select form-select-sm bg-warning-subtle" data-f="passport_type_cambodia">
                                            @foreach (['', 'เล่ม TD', 'เล่มอินเตอร์'] as $t)<option value="{{ $t }}">{{ $t ?: '-' }}</option>@endforeach
                                        </select>
                                    @else
                                        <select class="{{ $scls('passportType') }}" data-f="passportType">
                                            @foreach (['', 'PJ', 'CI'] as $t)<option value="{{ $t }}" @selected(($f['passportType'] ?? '') === $t)>{{ $t ? __('Book').' '.$t : '-' }}</option>@endforeach
                                        </select>
                                    @endif
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('Date of birth') }}</label>
                                    <input type="date" class="{{ $cls('employeeDob') }}" data-f="employeeDob" value="{{ $f['employeeDob'] }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('Passport expiry') }}</label>
                                    <input type="date" class="{{ $cls('passportExpiryDate') }}" data-f="passportExpiryDate" value="{{ $f['passportExpiryDate'] }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('Visa expiry') }}</label>
                                    <input type="date" class="form-control form-control-sm" data-f="visaExpiryDate" value="{{ $f['visaExpiryDate'] }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('Work permit No.') }}</label>
                                    <input class="{{ $cls('employeeWorkPermit') }}" data-f="employeeWorkPermit" value="{{ $f['employeeWorkPermit'] }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('Work permit expiry') }}</label>
                                    <input type="date" class="{{ $cls('workPermitExpiryDate') }}" data-f="workPermitExpiryDate" value="{{ $f['workPermitExpiryDate'] }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('ID number') }}</label>
                                    <input class="{{ $cls('employee_id_number') }}" data-f="employee_id_number" value="{{ $f['employee_id_number'] }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label mb-0">{{ __('Pink card No.') }}</label>
                                    <input class="{{ $cls('pinkCardNo') }}" data-f="pinkCardNo" value="{{ $f['pinkCardNo'] }}">
                                </div>
                            </div>
                            @php $filledExtra = collect(\App\Services\AiAssistant\DocDraft::EXTRA)->keys()->filter(fn ($k) => ! empty($f[$k]))->count(); @endphp
                            <details class="mt-3 ai-more" @if ($filledExtra) open @endif>
                                <summary class="small fw-semibold">{{ __('More employee fields') }}
                                    @if ($filledExtra)<span class="badge bg-info text-dark">{{ __(':n filled from documents', ['n' => $filledExtra]) }}</span>@endif</summary>
                                @foreach (['personal' => __('Personal'), 'passport' => __('Passport / visa'), 'work' => __('Work'), 'numbers' => __('Numbers / bank')] as $grp => $glabel)
                                    <div class="small text-muted mt-2">{{ $glabel }}</div>
                                    <div class="row g-2">
                                        @foreach (\App\Services\AiAssistant\DocDraft::EXTRA as $k => [$lbl, $g2, $type])
                                            @continue($g2 !== $grp)
                                            <div class="col-6">
                                                <label class="form-label mb-0 small">{{ __($lbl) }}</label>
                                                <input type="{{ $type === 'date' ? 'date' : 'text' }}" class="{{ $cls($k) }}" data-f="{{ $k }}" value="{{ $f[$k] ?? '' }}">
                                            </div>
                                        @endforeach
                                    </div>
                                @endforeach
                                <div class="small text-muted mt-2">{{ __('Insurance, login and other files are set on the employee page after creating.') }}</div>
                            </details>
                            <div class="d-grid mt-3">
                                <button type="button" class="btn btn-success ai-confirm" @disabled($done)><i class="bi bi-person-check"></i> {{ __('Confirm — create this employee') }}</button>
                            </div>
                        </div>
                        <div class="col-lg-7">
                            <div class="ai-slots"></div>
                            <div class="mt-3">
                                <div class="small fw-semibold mb-1"><i class="bi bi-inbox"></i> {{ __('Not attached') }}</div>
                                <div class="ai-loose d-flex flex-wrap gap-2"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    @endif
</div>
@include('partials._ai_doc_viewer')
@endsection

@push('scripts')
@php
    $typeLabels = \App\Services\AiAssistant\DocDraft::typeLabels();
@endphp
<script>
(function () {
    const wait = document.getElementById('aiDocWait');
    if (wait && wait.dataset.statusUrl) {
        const tick = async () => {
            try {
                const d = await (await fetch(wait.dataset.statusUrl, { headers: { Accept: 'application/json' } })).json();
                if (d.status === 'done' || d.status === 'failed') return location.reload();
            } catch (e) {}
            setTimeout(tick, 5000);
        };
        if (!wait.querySelector('.text-danger')) setTimeout(tick, 5000);
    }
    document.getElementById('aiDocDeleteBtn')?.addEventListener('click', async () => {
        const ok = await appConfirm(@json(__('Delete this document set and its drafts? Employees already created are not affected.')), { danger: true });
        if (ok) document.getElementById('aiDocDelete').submit();
    });
    document.getElementById('aiDocCloseBtn')?.addEventListener('click', async () => {
        const ok = await appConfirm(@json(__('Finish this set? People not created yet stay uncreated, and the set moves to Approved. You can still open it later.')));
        if (ok) document.getElementById('aiDocClose').submit();
    });

    const DRAFTS = @json($drafts);
    if (!DRAFTS.length) return;
    const SLOTS = @json($slots);
    const FILE_URL = @json(url('/ai-docs/'.$job->id.'/file')) + '/';
    const CONFIRM_URL = @json(route('ai-docs.confirm', $job));
    // ปลายทางเมื่อยืนยัน (ข้อมูลลูกจ้าง / Workflow / Pre-Production / มติ)
    function destination() {
        const m = document.getElementById('aiDestMenu');
        if (!m) return {};
        return { destination: m.value, work_type_id: +document.getElementById('aiDestWork').value || null, tab_id: +document.getElementById('aiDestTab').value || null };
    }
    (function () {
        const m = document.getElementById('aiDestMenu');
        if (!m) return;
        const sync = () => {
            document.querySelectorAll('#aiDest [data-dest]').forEach(el => el.classList.toggle('d-none', !el.dataset.dest.split(' ').includes(m.value)));
            document.querySelectorAll('#aiDestTab option[data-type]').forEach(o => { o.hidden = o.dataset.type !== m.value; if (o.hidden && o.selected) document.getElementById('aiDestTab').value = ''; });
        };
        m.addEventListener('change', sync); sync();
    })();
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content;
    // ── จดจำการพิมพ์ (2026-12-21): ช่องที่เคยพิมพ์ → กดช่องแล้วเลือกค่าที่เคยพิมพ์ได้ ──
    const TYPED = @json((object) $typed);
    const TYPED_FIELDS = @json(\App\Services\AiAssistant\AiTypedMemory::FIELDS);
    const FORGET_URL = @json(route('ai-docs.typed.forget'));
    let typedPop = null;
    const showDate = v => /^\d{4}-\d{2}-\d{2}$/.test(v) ? v.split('-').reverse().join('/') : v;
    function typedPicker(el) {
        const f = el.dataset.f;
        const lbl = el.closest('div')?.querySelector('label');
        if (lbl && !lbl.querySelector('.typed-mark')) lbl.insertAdjacentHTML('beforeend', ` <i class="bi bi-clock-history text-primary typed-mark" title="${esc(T.typedTitle)}" style="${(TYPED[f] || []).length ? '' : 'display:none'}"></i>`);
        const open = () => {
            const q = el.type === 'date' ? '' : el.value.trim().toLowerCase();
            const list = (TYPED[f] || []).filter(v => v !== el.value && (!q || String(v).toLowerCase().includes(q)));
            close();
            if (!list.length) return;
            typedPop = document.createElement('div');
            typedPop.className = 'list-group shadow position-absolute bg-body';
            typedPop.dataset.typedPop = f;
            typedPop.style.cssText = 'z-index:1080;max-height:240px;overflow:auto;font-size:.85rem';
            typedPop.innerHTML = `<div class="list-group-item py-1 small text-muted bg-body-tertiary"><i class="bi bi-clock-history"></i> ${esc(T.typedTitle)}</div>` +
                list.map(v => `<div class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-1" data-v="${esc(v)}" style="cursor:pointer">
                    <span>${esc(showDate(v))}</span><button type="button" class="btn btn-sm btn-link text-danger p-0 ms-2" data-forget title="${esc(T.typedForget)}"><i class="bi bi-x-lg"></i></button></div>`).join('');
            const r = el.getBoundingClientRect();
            typedPop.style.left = (r.left + window.scrollX) + 'px';
            typedPop.style.top = (r.bottom + window.scrollY + 2) + 'px';
            typedPop.style.minWidth = r.width + 'px';
            typedPop.addEventListener('mousedown', e => e.preventDefault());   // ไม่ให้ช่องหลุดโฟกัสก่อนคลิก
            typedPop.addEventListener('click', async e => {
                const row = e.target.closest('[data-v]');
                if (!row) return;
                const v = row.dataset.v;
                if (e.target.closest('[data-forget]')) {
                    TYPED[f] = (TYPED[f] || []).filter(x => x !== v);
                    row.remove();
                    if (!(TYPED[f] || []).length) document.querySelectorAll(`[data-f="${f}"]`).forEach(i => { const m = i.closest('div')?.querySelector('.typed-mark'); if (m) m.style.display = 'none'; });
                    fetch(FORGET_URL, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify({ field: f, value: v }) }).catch(() => {});
                    if (!typedPop.querySelector('[data-v]')) close();
                    return;
                }
                el.value = v;
                el.dispatchEvent(new Event('input', { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
                el.classList.remove('bg-warning-subtle');
                close();
            });
            document.body.appendChild(typedPop);
        };
        const close = () => { if (typedPop) { typedPop.remove(); typedPop = null; } };
        el.addEventListener('focus', open);
        el.addEventListener('click', () => { if (!typedPop) open(); });
        el.addEventListener('input', () => { if (el.type !== 'date') open(); });
        el.addEventListener('blur', () => setTimeout(close, 120));
        el.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
    }
    const T = {
        remove: @json(__('Remove')), moveTo: @json(__('Attach to…')), page: @json(__('Page')),
        empty: @json(__('Drop files here')), needEmployer: @json(__('Please choose the employer.')),
        needName: @json(__('Please fill in the full name.')), created: @json(__('Created — open employee')),
        saving: @json(__('Saving…')), onePdf: @json(__('Several files in one slot are joined into one PDF.')),
        dup: @json(__('Create anyway')), other: @json(__('Someone else\'s document?')),
        learned: @json(__('Placed as staff did before')), learnedTip: @json(__('Staff moved a page with this same layout to this slot before, so the AI did the same.')),
        learnedTipWords: @json(__('Staff moved a page with the same wording to this slot before, so the AI did the same.')),
        typedTitle: @json(__('Typed before — click to use')), typedForget: @json(__('Remove from the list')),
    };
    const LABEL = @json($typeLabels);
    const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const thumbOf = p => p.startsWith('pages/') ? p.replace(/\.jpg$/, '-t.jpg') : p;

    document.querySelectorAll('.ai-draft').forEach(card => {
        const d = DRAFTS[+card.dataset.index];
        const pageOf = {};
        d.pages.forEach(p => { pageOf[p.image] = p; (p.crops || []).forEach(c => pageOf[c.file] = p); });
        const state = { slots: JSON.parse(JSON.stringify(d.slots || {})), loose: d.loose.map(p => p.image) };
        card.querySelectorAll('[data-f]').forEach(el => el.dataset.aidvField = el.dataset.f);   // แผงดูเอกสาร: จำว่ากรอกช่องไหนตอนดูหน้าไหน
        const slotBox = card.querySelector('.ai-slots'), looseBox = card.querySelector('.ai-loose');

        const tile = (path, where) => {
            const p = pageOf[path] || {}, type = p.type ? (LABEL[p.type] || p.type) : '';
            const opts = Object.entries(SLOTS).map(([k, l]) => `<option value="${k}" ${k === where ? 'disabled' : ''}>${esc(l)}</option>`).join('');
            return `<div class="border rounded p-1 bg-white ${p.warning ? 'border-danger' : ''}" style="width:150px">
                <a href="${FILE_URL + path}" data-aidv="${FILE_URL + path}" data-aidv-key="${esc(path)}" data-aidv-label="${esc(d.file)} · ${T.page} ${p.page ?? '?'} · ${esc(type)}"><img src="${FILE_URL + thumbOf(path)}" class="w-100" style="height:110px;object-fit:contain;background:#f1f3f5" loading="lazy"
                    onerror="this.onerror=null;this.src='${FILE_URL + path}'"></a>
                <div class="small text-truncate" title="${esc(type)}">${T.page} ${p.page ?? '?'} · ${esc(type)}</div>
                ${p.learned_slot ? `<div class="small text-success" title="${esc(p.learned_how === 'words' ? T.learnedTipWords : T.learnedTip)}"><i class="bi bi-mortarboard"></i> ${T.learned}</div>` : ''}
                ${p.warning ? `<div class="small text-danger" title="${esc(p.warning)}">⚠ ${T.other}</div>` : ''}
                <select class="form-select form-select-sm mt-1 mv" data-path="${esc(path)}" data-from="${where}">
                    <option value="">${T.moveTo}</option>${opts}${where !== 'loose' ? `<option value="loose">✕ ${T.remove}</option>` : ''}
                </select></div>`;
        };
        const render = () => {
            let h = '';
            for (const [k, l] of Object.entries(SLOTS)) {
                const items = state.slots[k] || [];
                if (!items.length && !['employee_doc_1', 'employee_doc_2', 'employee_doc_3', 'employee_doc_4'].includes(k)) continue;
                h += `<div class="mb-2"><div class="small fw-semibold">${esc(l)} ${items.length > 1 ? `<span class="text-muted fw-normal">(${T.onePdf})</span>` : ''}</div>
                    <div class="d-flex flex-wrap gap-2 p-2 rounded" style="background:#f8f9fa;min-height:40px">${items.map(x => tile(x, k)).join('') || `<span class="text-muted small">${T.empty}</span>`}</div></div>`;
            }
            slotBox.innerHTML = h;
            looseBox.innerHTML = state.loose.map(x => tile(x, 'loose')).join('') || '<span class="text-muted small">-</span>';
            card.querySelectorAll('.mv').forEach(s => s.onchange = () => {
                const to = s.value, from = s.dataset.from, path = s.dataset.path;
                if (!to) return;
                if (from === 'loose') state.loose = state.loose.filter(x => x !== path);
                else state.slots[from] = (state.slots[from] || []).filter(x => x !== path);
                if (to === 'loose') state.loose.push(path); else (state.slots[to] = state.slots[to] || []).push(path);
                render();
            });
        };
        render();
        card.querySelectorAll('[data-f]').forEach(el => { if (TYPED_FIELDS.includes(el.dataset.f) && el.tagName === 'INPUT') typedPicker(el); });

        const btn = card.querySelector('.ai-confirm');
        btn.onclick = async (ev, force = false) => {
            const fields = {};
            card.querySelectorAll('[data-f]').forEach(el => fields[el.dataset.f] = el.value);
            const employer = card.querySelector('.f-employer').value;
            const photoBox = card.querySelector('.f-photo');
            const photoV = card.querySelector('.f-photo-v:checked');
            const photo = photoBox && photoBox.checked ? (photoV ? photoV.value : photoBox.value) : null;
            if (!employer) return appAlert(T.needEmployer);
            const dz = destination();
            if (['workflow', 'pre_production'].includes(dz.destination) && !dz.work_type_id) return appAlert(@json(__('Please choose the work type.')));
            if (['registration', 'renewal'].includes(dz.destination) && !dz.tab_id) return appAlert(@json(__('Please choose the resolution tab.')));
            if (!fields.employeeNameEn.trim()) return appAlert(T.needName);
            fields.employeeTitleTh = { 'Mr.': 'นาย', 'Miss': 'นางสาว', 'Mrs.': 'นาง' }[fields.employeeTitleEn] || '';
            fields.employeeGender = fields.employeeTitleTh === 'นาย' ? 'ชาย' : (fields.employeeTitleTh ? 'หญิง' : '');
            btn.disabled = true; const old = btn.innerHTML; btn.innerHTML = `<span class="spinner-border spinner-border-sm"></span> ${T.saving}`;
            try {
                const r = await fetch(CONFIRM_URL, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify({ file: d.file, employer_id: +employer, fields, slots: state.slots, force, photo, ...destination(), seen: (window.aiDocViewer?.seen || {})[card.dataset.aidvScope] || {} }) });
                const res = await r.json().catch(() => ({ message: r.statusText }));
                if (res.ok) {
                    if (res.warning) appAlert(res.warning);
                    TYPED_FIELDS.forEach(f => { const v = String(fields[f] ?? '').trim(); if (v) TYPED[f] = [v, ...(TYPED[f] || []).filter(x => x !== v)].slice(0, 8); });
                    card.classList.add('border-success');
                    card.querySelector('.ai-draft-status').innerHTML = `<a href="${res.url}" class="btn btn-sm btn-success"><i class="bi bi-check2-circle"></i> ${T.created}</a>`;
                    appToast(T.created.split('—')[0].trim(), 'success');
                    return;
                }
                btn.disabled = false; btn.innerHTML = old;
                if (res.duplicate) {
                    const ok = await appConfirm(res.message, { title: T.dup });
                    if (ok) return btn.onclick(null, true);
                    return;
                }
                appAlert(res.message || 'Error');
            } catch (e) {
                btn.disabled = false; btn.innerHTML = old;
                appAlert(String(e));
            }
        };
    });
})();
</script>
@endpush
