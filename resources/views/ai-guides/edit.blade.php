@extends('layouts.app')

@section('title', $guide->name.' — '.__('AI document handbook'))

@section('content')
<div class="content-section">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <a href="{{ route('ai-guides.index', ['category' => $guide->category]) }}" class="small"><i class="bi bi-arrow-left"></i> {{ __('AI document handbook') }}</a>
            <h2 class="mb-0"><i class="bi bi-journal-bookmark"></i> {{ $guide->name }}</h2>
            <div class="small text-muted">{{ __('Created by :name', ['name' => $guide->creator?->name ?? '-']) }} · {{ __('Last edited') }} {{ $guide->updated_at?->format('d/m/Y H:i') }} {{ $guide->updater?->name }}</div>
        </div>
        <form method="POST" action="{{ route('ai-guides.destroy', $guide) }}" data-confirm="{{ __('Delete this document type from the handbook?') }}">@csrf @method('DELETE')
            <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> {{ __('Delete') }}</button>
        </form>
    </div>

    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    {{-- ข้อมูลแบบเอกสาร --}}
    <div class="card mb-3"><div class="card-body">
        <form method="POST" action="{{ route('ai-guides.update', $guide) }}" class="row g-2">@csrf @method('PUT')
            <div class="col-md-6">
                <label class="form-label small">{{ __('Document type name') }}</label>
                <input type="text" name="name" class="form-control" required maxlength="255" value="{{ old('name', $guide->name) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label small">{{ __('Category') }}</label>
                <select name="category" class="form-select">
                    @foreach ($categories as $k => $label)<option value="{{ $k }}" @selected(old('category', $guide->category) === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">{{ __('Work permit type to choose') }}</label>
                <select name="work_permit_type_id" class="form-select">
                    <option value="">— {{ __('Not set') }} —</option>
                    @foreach ($permitTypes as $t)<option value="{{ $t->id }}" @selected((int) old('work_permit_type_id', $guide->work_permit_type_id) === $t->id)>{{ $t->name }}</option>@endforeach
                </select>
                <div class="form-text">{{ __('When employees are created or updated from this document') }}</div>
            </div>
            <div class="col-md-3">
                <label class="form-label small">{{ __('This form is used from') }}</label>
                <input type="date" name="valid_from" class="form-control" value="{{ old('valid_from', $guide->valid_from?->format('Y-m-d')) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label small">{{ __('until') }}</label>
                <input type="date" name="valid_until" class="form-control" value="{{ old('valid_until', $guide->valid_until?->format('Y-m-d')) }}">
                <div class="form-text">{{ __('After this date the AI treats it as an old form') }}</div>
            </div>
            <div class="col-md-6">
                <label class="form-label small">{{ __('Hand-over between forms') }}</label>
                <textarea name="transition_note" class="form-control" rows="2" maxlength="5000" placeholder="{{ __('e.g. Expires 13 Feb 2025 but renewal under the new resolution is open until 30 Jun 2025') }}">{{ old('transition_note', $guide->transition_note) }}</textarea>
            </div>
            <div class="col-12">
                <label class="form-label small">{{ __('Notes and things to watch for (for the AI)') }}</label>
                <textarea name="notes" class="form-control" rows="3" maxlength="10000" placeholder="{{ __('e.g. The number in the top right is the work permit number, not the ID number. Dates are in the Buddhist year.') }}">{{ old('notes', $guide->notes) }}</textarea>
            </div>
            <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="form-check">
                    <input type="hidden" name="active" value="0">
                    <input class="form-check-input" type="checkbox" name="active" value="1" id="guideActive" @checked(old('active', $guide->active))>
                    <label class="form-check-label" for="guideActive">{{ __('The AI uses this document type') }}</label>
                </div>
                <button class="btn btn-primary"><i class="bi bi-save"></i> {{ __('Save') }}</button>
            </div>
        </form>
    </div></div>

    {{-- หน้าตัวอย่าง + กรอบไฮไลต์ --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h5 class="mb-0"><i class="bi bi-bounding-box"></i> {{ __('Sample pages and boxes') }}</h5>
        <label class="btn btn-success btn-sm mb-0"><i class="bi bi-upload"></i> {{ __('Upload samples (PDF / photos)') }}
            <input type="file" id="ggFiles" class="d-none" multiple accept="application/pdf,image/jpeg,image/png,image/webp">
        </label>
    </div>
    <p class="small text-muted mb-2">{{ __('Drag on the picture to draw a box around one piece of information, then choose what it is and explain it. Drag a box to move it, drag its corner to resize. Press "Save this page" when done.') }}</p>
    <div id="ggProgress" class="alert alert-info py-2 small d-none"></div>
    <div id="ggPages"></div>
    <div id="ggEmpty" class="text-center text-muted py-4 border rounded bg-body-tertiary d-none">
        <i class="bi bi-file-earmark-image fs-2 d-block mb-1"></i>{{ __('No sample pages yet. Upload the clearest samples you have.') }}
    </div>
</div>

<style>
    .gg-page { border: 1px solid var(--bs-border-color); border-radius: 10px; margin-bottom: 16px; background: var(--bs-body-bg); }
    .gg-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; padding: 8px 12px; border-bottom: 1px solid var(--bs-border-color); }
    .gg-body { display: grid; grid-template-columns: minmax(0, 3fr) minmax(260px, 2fr); gap: 12px; padding: 12px; }
    @media (max-width: 991px) { .gg-body { grid-template-columns: 1fr; } }
    .gg-stage { position: relative; user-select: none; touch-action: none; cursor: crosshair; border: 1px solid var(--bs-border-color); line-height: 0; }
    .gg-stage img { width: 100%; height: auto; display: block; pointer-events: none; }
    .gg-box { position: absolute; border: 2px solid #f59e0b; background: rgba(250, 204, 21, .18); cursor: move; line-height: 1.2; }
    .gg-box.on { border-color: var(--bs-primary); background: rgba(13, 110, 253, .15); box-shadow: 0 0 0 2px rgba(13, 110, 253, .35); }
    .gg-box .gg-tag { position: absolute; left: -2px; top: -20px; font-size: 11px; white-space: nowrap; background: #f59e0b; color: #111; padding: 1px 5px; border-radius: 4px 4px 0 0; max-width: 260px; overflow: hidden; text-overflow: ellipsis; }
    .gg-box.on .gg-tag { background: var(--bs-primary); color: #fff; }
    .gg-box .gg-rs { position: absolute; right: -6px; bottom: -6px; width: 12px; height: 12px; background: var(--bs-primary); border: 2px solid #fff; border-radius: 3px; cursor: nwse-resize; }
    .gg-draft { position: absolute; border: 2px dashed var(--bs-primary); background: rgba(13, 110, 253, .1); pointer-events: none; }
    .gg-list .gg-row { border: 1px solid var(--bs-border-color); border-radius: 8px; padding: 8px; margin-bottom: 8px; }
    .gg-list .gg-row.on { border-color: var(--bs-primary); box-shadow: 0 0 0 2px rgba(13, 110, 253, .2); }
    .gg-num { display: inline-flex; align-items: center; justify-content: center; min-width: 22px; height: 22px; border-radius: 11px; background: #f59e0b; color: #111; font-size: 12px; font-weight: 700; }
    .gg-dirty { color: var(--bs-warning-text-emphasis); }
</style>
@endsection

@push('scripts')
<script type="module">
    import * as pdfjsLib from @json(asset('vendor/pdfjs/pdf.min.js'));
    pdfjsLib.GlobalWorkerOptions.workerSrc = @json(asset('vendor/pdfjs/pdf.worker.min.js'));

    const T = {!! json_encode([
        'save' => __('Save this page'), 'saved' => __('Saved'), 'unsaved' => __('Not saved yet'), 'delPage' => __('Delete page'),
        'delPageQ' => __('Delete this sample page and its boxes?'), 'field' => __('What is it?'), 'choose' => __('— choose —'),
        'note' => __('Explain it for the AI (where to look, format, what to watch for)'), 'remove' => __('Remove box'),
        'noBoxes' => __('No boxes yet — drag on the picture to draw one.'), 'side' => __('Side'),
        'front' => __('Front'), 'back' => __('Back'), 'pageSide' => __('Page'), 'reading' => __('Reading :name …'),
        'uploading' => __('Uploading page :n of :total …'), 'done' => __('Done — :n page(s) added.'), 'failed' => __('Upload failed'),
        'page' => __('Page'), 'leave' => __('Some pages have boxes that are not saved yet.'),
    ], JSON_UNESCAPED_UNICODE) !!};
    const FIELDS = @json($fields);
    const URL_ADD = @json(route('ai-guides.page.add', $guide));
    const URL_PAGE = @json(url('ai-guides/'.$guide->id.'/pages'));
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;
    let pages = @json($pagesJson);
    const sel = {}; const dirty = new Set();

    const $ = s => document.querySelector(s);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const toast = (m, t = 'success') => (window.appToast ? window.appToast(m, t) : null);
    const pct = v => (v * 100).toFixed(3) + '%';
    const tagOf = m => FIELDS[m.field] || (m.label ? m.label.slice(0, 40) : '?');

    function render() {
        $('#ggEmpty').classList.toggle('d-none', pages.length > 0);
        $('#ggPages').innerHTML = pages.map((p, pi) => `
            <div class="gg-page" data-page="${p.id}">
                <div class="gg-head">
                    <div class="small"><b>${esc(T.page)} ${pi + 1}</b> · ${esc(p.source_name || '')}${p.page_no > 1 ? ' (' + esc(T.page) + ' ' + p.page_no + ')' : ''}
                        <span class="ms-2 gg-dirty ${dirty.has(p.id) ? '' : 'd-none'}" data-dirty="${p.id}"><i class="bi bi-circle-fill" style="font-size:8px"></i> ${esc(T.unsaved)}</span></div>
                    <div class="d-flex gap-2 align-items-center">
                        <select class="form-select form-select-sm w-auto" data-side="${p.id}">
                            <option value="">${esc(T.side)}</option>
                            ${[['front', T.front], ['back', T.back], ['page', T.pageSide]].map(([v, l]) => `<option value="${v}" ${p.side === v ? 'selected' : ''}>${esc(l)}</option>`).join('')}
                        </select>
                        <button type="button" class="btn btn-primary btn-sm" data-save="${p.id}"><i class="bi bi-save"></i> ${esc(T.save)}</button>
                        <button type="button" class="btn btn-outline-danger btn-sm" data-del="${p.id}" title="${esc(T.delPage)}"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                <div class="gg-body">
                    <div><div class="gg-stage" data-stage="${p.id}"><img src="${esc(p.url)}" alt="">${boxes(p)}</div></div>
                    <div class="gg-list" data-list="${p.id}">${rows(p)}</div>
                </div>
            </div>`).join('');
    }
    const boxes = p => p.marks.map((m, i) => `<div class="gg-box ${sel[p.id] === i ? 'on' : ''}" data-box="${i}" style="left:${pct(m.x)};top:${pct(m.y)};width:${pct(m.w)};height:${pct(m.h)}">
            <span class="gg-tag">${i + 1}. ${esc(tagOf(m))}</span><span class="gg-rs" data-rs="${i}"></span></div>`).join('');
    const rows = p => p.marks.length ? p.marks.map((m, i) => `
            <div class="gg-row ${sel[p.id] === i ? 'on' : ''}" data-row="${i}">
                <div class="d-flex gap-2 align-items-center mb-1">
                    <span class="gg-num">${i + 1}</span>
                    <select class="form-select form-select-sm" data-f="${i}"><option value="">${esc(T.choose)}</option>
                        ${Object.entries(FIELDS).map(([k, l]) => `<option value="${esc(k)}" ${m.field === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                    <button type="button" class="btn btn-link btn-sm text-danger p-0" data-rm="${i}" title="${esc(T.remove)}"><i class="bi bi-x-circle fs-5"></i></button>
                </div>
                <textarea class="form-control form-control-sm" rows="2" maxlength="1000" data-l="${i}" placeholder="${esc(T.note)}">${esc(m.label || '')}</textarea>
            </div>`).join('') : `<div class="small text-muted">${esc(T.noBoxes)}</div>`;

    function refreshPage(pid) {
        const p = pages.find(x => x.id === pid); if (!p) return;
        const st = document.querySelector(`[data-stage="${pid}"]`);
        st.querySelectorAll('.gg-box').forEach(b => b.remove());
        st.insertAdjacentHTML('beforeend', boxes(p));
        document.querySelector(`[data-list="${pid}"]`).innerHTML = rows(p);
        document.querySelector(`[data-dirty="${pid}"]`).classList.toggle('d-none', !dirty.has(pid));
    }
    const touch = pid => { dirty.add(pid); document.querySelector(`[data-dirty="${pid}"]`)?.classList.remove('d-none'); };

    // ───── วาด / ย้าย / ปรับขนาดกรอบ ─────
    let drag = null;
    document.addEventListener('pointerdown', e => {
        const st = e.target.closest('[data-stage]'); if (!st || e.button > 0) return;
        const pid = +st.dataset.stage, p = pages.find(x => x.id === pid), r = st.getBoundingClientRect();
        const at = ev => ({ x: Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width)), y: Math.min(1, Math.max(0, (ev.clientY - r.top) / r.height)) });
        const rs = e.target.closest('[data-rs]'), box = e.target.closest('[data-box]');
        const start = at(e);
        if (rs) { const i = +rs.dataset.rs; drag = { mode: 'size', pid, i, r, at, m0: { ...p.marks[i] }, start }; sel[pid] = i; }
        else if (box) { const i = +box.dataset.box; drag = { mode: 'move', pid, i, r, at, m0: { ...p.marks[i] }, start }; sel[pid] = i; refreshPage(pid); }
        else {
            const d = document.createElement('div'); d.className = 'gg-draft'; st.appendChild(d);
            drag = { mode: 'new', pid, r, at, start, el: d };
        }
        st.setPointerCapture?.(e.pointerId);
        e.preventDefault();
    });
    document.addEventListener('pointermove', e => {
        if (!drag) return;
        const p = pages.find(x => x.id === drag.pid), c = drag.at(e), s = drag.start;
        if (drag.mode === 'new') {
            Object.assign(drag.el.style, { left: pct(Math.min(s.x, c.x)), top: pct(Math.min(s.y, c.y)), width: pct(Math.abs(c.x - s.x)), height: pct(Math.abs(c.y - s.y)) });
            return;
        }
        const m = p.marks[drag.i], m0 = drag.m0;
        if (drag.mode === 'move') {
            m.x = Math.min(1 - m0.w, Math.max(0, m0.x + c.x - s.x)); m.y = Math.min(1 - m0.h, Math.max(0, m0.y + c.y - s.y));
        } else {
            m.w = Math.max(0.005, Math.min(1 - m0.x, m0.w + c.x - s.x)); m.h = Math.max(0.005, Math.min(1 - m0.y, m0.h + c.y - s.y));
        }
        const b = document.querySelector(`[data-stage="${drag.pid}"] [data-box="${drag.i}"]`);
        if (b) Object.assign(b.style, { left: pct(m.x), top: pct(m.y), width: pct(m.w), height: pct(m.h) });
        drag.moved = true;
    });
    document.addEventListener('pointerup', e => {
        if (!drag) return;
        const d = drag; drag = null;
        const p = pages.find(x => x.id === d.pid);
        if (d.mode === 'new') {
            const c = d.at(e), s = d.start; d.el.remove();
            const w = Math.abs(c.x - s.x), h = Math.abs(c.y - s.y);
            if (w < 0.01 || h < 0.008) { sel[d.pid] = undefined; refreshPage(d.pid); return; }
            p.marks.push({ field: '', label: '', x: Math.min(s.x, c.x), y: Math.min(s.y, c.y), w, h });
            sel[d.pid] = p.marks.length - 1; touch(d.pid); refreshPage(d.pid);
            document.querySelector(`[data-list="${d.pid}"] [data-f="${sel[d.pid]}"]`)?.focus();
            return;
        }
        if (d.moved) touch(d.pid);
        refreshPage(d.pid);
    });

    // ───── รายการกรอบ / หน้า ─────
    document.addEventListener('change', e => {
        const list = e.target.closest('[data-list]');
        if (list && e.target.dataset.f !== undefined) {
            const pid = +list.dataset.list, i = +e.target.dataset.f; pages.find(x => x.id === pid).marks[i].field = e.target.value; touch(pid);
            const tag = document.querySelector(`[data-stage="${pid}"] [data-box="${i}"] .gg-tag`);
            if (tag) tag.textContent = `${i + 1}. ${tagOf(pages.find(x => x.id === pid).marks[i])}`;
        }
        if (e.target.dataset.side !== undefined) { const pid = +e.target.dataset.side; pages.find(x => x.id === pid).side = e.target.value; touch(pid); }
    });
    document.addEventListener('input', e => {
        const list = e.target.closest('[data-list]');
        if (list && e.target.dataset.l !== undefined) { const pid = +list.dataset.list; pages.find(x => x.id === pid).marks[+e.target.dataset.l].label = e.target.value; touch(pid); }
    });
    document.addEventListener('focusin', e => {
        const row = e.target.closest('[data-row]'), list = e.target.closest('[data-list]');
        if (!row || !list) return;
        const pid = +list.dataset.list, i = +row.dataset.row;
        if (sel[pid] === i) return;
        sel[pid] = i;
        document.querySelectorAll(`[data-stage="${pid}"] .gg-box`).forEach(b => b.classList.toggle('on', +b.dataset.box === i));
        list.querySelectorAll('[data-row]').forEach(r => r.classList.toggle('on', +r.dataset.row === i));
    });
    document.addEventListener('click', async e => {
        const rm = e.target.closest('[data-rm]');
        if (rm) { const pid = +rm.closest('[data-list]').dataset.list; pages.find(x => x.id === pid).marks.splice(+rm.dataset.rm, 1); sel[pid] = undefined; touch(pid); refreshPage(pid); return; }
        const sv = e.target.closest('[data-save]');
        if (sv) {
            const pid = +sv.dataset.save, p = pages.find(x => x.id === pid);
            sv.disabled = true;
            try {
                const r = await fetch(`${URL_PAGE}/${pid}/marks`, { method: 'PUT', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify({ side: p.side || null, marks: p.marks.map(m => ({ field: m.field || null, label: m.label || null, x: m.x, y: m.y, w: m.w, h: m.h })) }) });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.message || T.failed);
                Object.assign(p, d.page); dirty.delete(pid); refreshPage(pid); toast(T.saved);
            } catch (err) { toast(err.message, 'error'); } finally { sv.disabled = false; }
            return;
        }
        const del = e.target.closest('[data-del]');
        if (del) {
            const go = window.appConfirm ? await window.appConfirm(T.delPageQ) : false; if (!go) return;
            const pid = +del.dataset.del;
            const r = await fetch(`${URL_PAGE}/${pid}`, { method: 'DELETE', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF } });
            if (r.ok) { pages = pages.filter(x => x.id !== pid); dirty.delete(pid); render(); } else toast(T.failed, 'error');
        }
    });
    window.addEventListener('beforeunload', e => { if (dirty.size) { e.preventDefault(); e.returnValue = T.leave; } });

    // ───── อัปโหลด: PDF แปลงเป็นรูปทีละหน้าในเบราว์เซอร์ ─────
    const prog = msg => { const el = $('#ggProgress'); el.textContent = msg; el.classList.toggle('d-none', !msg); };
    async function pdfPages(file) {
        const pdf = await pdfjsLib.getDocument({ data: await file.arrayBuffer() }).promise;
        const out = [];
        for (let n = 1; n <= Math.min(pdf.numPages, 40); n++) {
            const page = await pdf.getPage(n);
            const v1 = page.getViewport({ scale: 1 });
            const vp = page.getViewport({ scale: Math.min(3, 1800 / Math.max(v1.width, v1.height)) });
            const cv = document.createElement('canvas'); cv.width = Math.round(vp.width); cv.height = Math.round(vp.height);
            const ctx = cv.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, cv.width, cv.height);
            await page.render({ canvasContext: ctx, viewport: vp }).promise;
            out.push({ blob: await new Promise(r => cv.toBlob(r, 'image/jpeg', 0.9)), page_no: n });
        }
        return out;
    }
    $('#ggFiles').addEventListener('change', async e => {
        const files = [...e.target.files]; e.target.value = '';
        const todo = [];
        try {
            for (const f of files) {
                prog(T.reading.replace(':name', f.name));
                if (f.type === 'application/pdf' || /\.pdf$/i.test(f.name)) (await pdfPages(f)).forEach(x => todo.push({ ...x, name: f.name.replace(/\.pdf$/i, '') + '.jpg', source: f.name }));
                else todo.push({ blob: f, page_no: 1, name: f.name, source: f.name });
            }
            let k = 0;
            for (const t of todo) {
                prog(T.uploading.replace(':n', ++k).replace(':total', todo.length));
                const fd = new FormData(); fd.append('image', t.blob, t.name); fd.append('source_name', t.source); fd.append('page_no', t.page_no);
                const r = await fetch(URL_ADD, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: fd });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.message || T.failed);
                pages.push(d.page); render();
            }
            prog(''); toast(T.done.replace(':n', todo.length));
        } catch (err) { prog(''); toast(err.message || T.failed, 'error'); }
    });

    render();
</script>
@endpush
