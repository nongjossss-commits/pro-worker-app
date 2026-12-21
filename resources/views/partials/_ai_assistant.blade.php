{{--
    ผู้ช่วย AI (2026-12-09) — ปุ่มลอยเล็กมุมขวาล่าง (เหนือปุ่มแชทและปุ่มกลับขึ้นบน)
    แสดงเฉพาะผู้มีสิทธิ์ use-ai-assistant · คำถามเข้าคิวที่เซิร์ฟเวอร์ แล้วเครื่อง AI ในออฟฟิศมารับไปตอบ
    AiAssistantController / AiHubController · สีตามแบรนด์ (--bs-primary) และโหมดมืด (bg-body / --bs-*)
--}}
@can('use-ai-assistant')
<style>
    #aiaFab { position: fixed; right: 24px; bottom: 140px; width: 52px; height: 52px; border-radius: 50%; z-index: 2090; border: 0; color: #fff; font-size: 22px;
        background: linear-gradient(135deg, var(--bs-primary), color-mix(in srgb, var(--bs-primary) 70%, #000)); box-shadow: 0 8px 22px color-mix(in srgb, var(--bs-primary) 45%, transparent);
        transition: transform .15s ease, box-shadow .15s ease; }
    #aiaFab:hover { transform: translateY(-2px) scale(1.04); }
    .aia-files { display: flex; flex-wrap: wrap; gap: 6px; }
    .aia-files:empty { display: none; }
    .aia-files .aia-fchip { font-size: 12px; background: var(--bs-secondary-bg); border: 1px solid var(--bs-border-color); border-radius: 12px; padding: 2px 4px 2px 8px; max-width: 240px;
        display: inline-flex; align-items: center; gap: 4px; }
    .aia-files .aia-fchip .aia-fname { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
    .aia-files .aia-fchip button { flex: 0 0 auto; border: 0; background: none; padding: 0 4px; line-height: 1; font-size: 16px; color: var(--bs-danger); cursor: pointer; }
    .aia-files .aia-fchip button:hover { background: rgba(220, 53, 69, .12); border-radius: 50%; }
    .aia-files .aia-fclear { font-size: 12px; border: 0; background: none; color: var(--bs-danger); text-decoration: underline; padding: 2px 4px; }
    #aiaPanel.drop { outline: 3px dashed var(--bs-primary); outline-offset: -6px; }
    .aia-ask { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .aia-links { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; margin-top: 8px; }
    .aia-links .btn { text-align: left; white-space: normal; }
    .aia-ask .btn { font-size: 13px; }
    /* ช่องค้นหา + รายการให้เลือก (เช่น เลือกนายจ้าง) — 2026-12-21 */
    .aia-combo { position: relative; flex: 1 1 240px; min-width: 220px; }
    .aia-combo-list { position: absolute; left: 0; right: 0; top: 100%; z-index: 20; max-height: 240px; overflow-y: auto; margin-top: 2px;
        background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: 8px; box-shadow: 0 6px 18px rgba(0, 0, 0, .15); display: none; }
    .aia-combo.open .aia-combo-list { display: block; }
    .aia-combo-list button { display: block; width: 100%; text-align: left; border: 0; background: none; padding: 6px 10px; font-size: 13px; color: var(--bs-body-color); }
    .aia-combo-list button:hover, .aia-combo-list button.on { background: var(--bs-tertiary-bg); }
    .aia-combo-list .sub { display: block; font-size: 11px; color: var(--bs-secondary-color); }
    .aia-combo-list .none { padding: 6px 10px; font-size: 12px; color: var(--bs-secondary-color); }
    #aiaFab .aia-pend, .aia-ibtn .aia-pend { position: absolute; top: -4px; left: -4px; min-width: 20px; height: 20px; padding: 0 5px; border-radius: 10px;
        background: #dc3545; color: #fff; font-size: 11px; font-weight: 700; line-height: 20px; text-align: center; box-shadow: 0 0 0 2px #fff; }
    .aia-ibtn .aia-pend { position: static; display: inline-block; margin-left: 4px; box-shadow: none; }
    #aiaFab .bi { line-height: 1; }
    #aiaFab .aia-dot { position: absolute; top: 2px; right: 2px; width: 13px; height: 13px; border-radius: 50%; border: 2px solid #fff; background: #adb5bd; }
    #aiaFab .aia-dot.on { background: #22c55e; }

    #aiaBackdrop { position: fixed; inset: 0; z-index: 2094; background: rgba(15,23,42,.35); backdrop-filter: blur(2px); display: none; }
    #aiaBackdrop.show { display: block; }
    #aiaPanel { position: fixed; right: 24px; bottom: 204px; width: 430px; max-width: calc(100vw - 24px); height: 620px; max-height: calc(100vh - 230px);
        z-index: 2095; display: none; flex-direction: column; border-radius: 20px; overflow: hidden; background: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color-translucent); box-shadow: 0 24px 60px rgba(15,23,42,.22); font-size: 14px; }
    #aiaPanel.open { display: flex; animation: aiaIn .18s ease-out; }
    #aiaPanel.big { left: 24px; top: 16px; bottom: 16px; right: 24px; width: auto; height: auto; max-height: none; max-width: none; z-index: 2096; }
    @keyframes aiaIn { from { opacity: 0; transform: translateY(8px) scale(.98); } }

    .aia-head { display: flex; align-items: center; gap: 12px; padding: 12px 14px 12px 16px; border-bottom: 1px solid var(--bs-border-color-translucent); }
    .aia-ava { flex: none; width: 36px; height: 36px; border-radius: 12px; display: grid; place-items: center; color: #fff; font-size: 18px;
        background: linear-gradient(135deg, var(--bs-primary), color-mix(in srgb, var(--bs-primary) 65%, #7c3aed)); }
    .aia-ava.sm { width: 30px; height: 30px; border-radius: 10px; font-size: 15px; }
    .aia-title { font-weight: 600; font-size: 15px; line-height: 1.2; }
    .aia-status { font-size: 12px; color: var(--bs-secondary-color); display: flex; align-items: center; gap: 6px; }
    .aia-status::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: #adb5bd; }
    .aia-status.on::before { background: #22c55e; box-shadow: 0 0 0 3px rgba(34,197,94,.18); }
    .aia-ibtn { border: 0; background: transparent; color: var(--bs-secondary-color); height: 34px; min-width: 34px; padding: 0 10px; border-radius: 10px;
        display: inline-flex; align-items: center; gap: 6px; font-size: 13px; }
    .aia-ibtn:hover { background: var(--bs-tertiary-bg); color: var(--bs-body-color); }

    #aiaLog { flex: 1; overflow-y: auto; padding: 20px 16px 8px; background: var(--bs-tertiary-bg); scroll-behavior: smooth; }
    .aia-col { max-width: 900px; margin: 0 auto; }
    .aia-turn { margin-bottom: 22px; }
    .aia-me { display: flex; flex-direction: column; align-items: flex-end; margin-bottom: 14px; }
    .aia-me .aia-bub { max-width: 82%; background: var(--bs-primary); color: #fff; padding: 10px 14px; border-radius: 18px 18px 4px 18px;
        white-space: pre-wrap; word-break: break-word; line-height: 1.55; box-shadow: 0 2px 6px color-mix(in srgb, var(--bs-primary) 25%, transparent); }
    .aia-time { font-size: 11px; color: var(--bs-secondary-color); margin-top: 4px; }
    .aia-bot { display: flex; gap: 10px; align-items: flex-start; }
    .aia-bot-body { flex: 1; min-width: 0; }
    .aia-name { font-size: 12px; color: var(--bs-secondary-color); margin: 2px 0 5px; display: flex; align-items: center; gap: 8px; }
    .aia-name b { color: var(--bs-body-color); font-weight: 600; }
    .aia-card { background: var(--bs-body-bg); border: 1px solid var(--bs-border-color-translucent); border-radius: 4px 18px 18px 18px;
        padding: 12px 16px; line-height: 1.7; box-shadow: 0 1px 3px rgba(15,23,42,.06); word-break: break-word; }
    .aia-card p { margin: 0 0 8px; } .aia-card p:last-child { margin-bottom: 0; }
    .aia-card ul, .aia-card ol { margin: 4px 0 8px; padding-left: 20px; } .aia-card li { margin: 2px 0; }
    .aia-card.err { border-color: color-mix(in srgb, var(--bs-danger) 35%, transparent); background: color-mix(in srgb, var(--bs-danger) 6%, var(--bs-body-bg)); color: var(--bs-danger-text-emphasis); }
    .aia-chip { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; padding: 4px 10px; border-radius: 999px; margin-top: 10px;
        background: color-mix(in srgb, var(--bs-primary) 10%, transparent); color: var(--bs-emphasis-color); border: 1px solid color-mix(in srgb, var(--bs-primary) 25%, transparent); }
    .aia-tbl { margin-top: 12px; border: 1px solid var(--bs-border-color-translucent); border-radius: 12px; overflow: auto; max-height: 260px; }
    #aiaPanel.big .aia-tbl { max-height: 48vh; }
    .aia-tbl table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 12.5px; line-height: 1.4; }
    .aia-tbl th { position: sticky; top: 0; background: var(--bs-secondary-bg); font-weight: 600; text-align: left; padding: 8px 10px; white-space: nowrap; border-bottom: 1px solid var(--bs-border-color); }
    .aia-tbl td { padding: 7px 10px; border-bottom: 1px solid var(--bs-border-color-translucent); vertical-align: top; }
    .aia-tbl tr:nth-child(even) td { background: color-mix(in srgb, var(--bs-tertiary-bg) 60%, transparent); }
    .aia-more { font-size: 11.5px; color: var(--bs-secondary-color); margin-top: 6px; }
    .aia-acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    .aia-acts .btn { border-radius: 999px; padding: 6px 14px; font-size: 13px; }
    .aia-copy { border: 0; background: transparent; color: var(--bs-secondary-color); padding: 0 4px; font-size: 12px; margin-left: auto; }
    .aia-copy:hover { color: var(--bs-body-color); }
    .aia-typing { display: inline-flex; gap: 5px; align-items: center; padding: 4px 0; }
    .aia-typing i { width: 7px; height: 7px; border-radius: 50%; background: var(--bs-secondary-color); animation: aiaDot 1.2s infinite; }
    .aia-typing i:nth-child(2) { animation-delay: .15s; } .aia-typing i:nth-child(3) { animation-delay: .3s; }
    @keyframes aiaDot { 0%, 60%, 100% { opacity: .3; transform: translateY(0); } 30% { opacity: 1; transform: translateY(-4px); } }
    .aia-wait { font-size: 12.5px; color: var(--bs-secondary-color); margin-left: 8px; }

    .aia-hello { text-align: center; padding: 18px 8px 6px; }
    .aia-hello .aia-ava { width: 56px; height: 56px; border-radius: 18px; font-size: 28px; margin: 0 auto 12px; }
    .aia-hello h6 { font-weight: 600; margin-bottom: 6px; }
    .aia-hello p { color: var(--bs-secondary-color); font-size: 13px; margin: 0 auto 14px; max-width: 360px; }
    .aia-sugs { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; }
    .aia-sug { border: 1px solid var(--bs-border-color); background: var(--bs-body-bg); color: var(--bs-body-color); border-radius: 999px; padding: 6px 12px; font-size: 12.5px; }
    .aia-sug:hover { border-color: var(--bs-primary); color: var(--bs-primary); }

    .aia-foot { padding: 10px 14px 12px; border-top: 1px solid var(--bs-border-color-translucent); background: var(--bs-body-bg); }
    .aia-box { max-width: 900px; margin: 0 auto; border: 1px solid var(--bs-border-color); border-radius: 16px; background: var(--bs-body-bg); padding: 8px 8px 6px 12px; transition: border-color .15s, box-shadow .15s; }
    .aia-box:focus-within { border-color: var(--bs-primary); box-shadow: 0 0 0 3px color-mix(in srgb, var(--bs-primary) 15%, transparent); }
    #aiaInput { border: 0; outline: 0; box-shadow: none; resize: none; width: 100%; background: transparent; color: var(--bs-body-color); line-height: 1.5; max-height: 160px; padding: 4px 0; }
    .aia-tools { display: flex; align-items: center; gap: 8px; margin-top: 4px; }
    .aia-hint { font-size: 11.5px; color: var(--bs-secondary-color); flex: 1; }
    #aiaMic { border-radius: 999px; font-size: 12.5px; padding: 4px 12px; }
    #aiaMic.on { background: #dc3545; border-color: #dc3545; color: #fff; animation: aiaPulse 1.2s infinite; }
    @keyframes aiaPulse { 50% { box-shadow: 0 0 0 6px rgba(220,53,69,.25); } }
    #aiaSend { border-radius: 999px; padding: 5px 16px; font-size: 13px; }

    @media (max-width: 575.98px) {
        #aiaPanel { right: 10px; left: 10px; width: auto; bottom: 190px; }
        #aiaFab { right: 16px; }
        .aia-hint, #aiaBig span { display: none; }
        .aia-me .aia-bub { max-width: 90%; }
    }
</style>

@php $aiaPending = \App\Services\AiAssistant\DocsHub::pendingCount(auth()->user()); @endphp
<button type="button" id="aiaFab" title="{{ __('AI Assistant') }}" aria-label="{{ __('AI Assistant') }}">
    <i class="bi bi-robot"></i><span class="aia-dot" id="aiaDot"></span>
    @if ($aiaPending)<span class="aia-pend" title="{{ __(':n document job(s) waiting for approval', ['n' => $aiaPending]) }}">{{ $aiaPending > 99 ? '99+' : $aiaPending }}</span>@endif
</button>

<div id="aiaBackdrop"></div>
<div id="aiaPanel" role="dialog" aria-label="{{ __('AI Assistant') }}">
    <div class="aia-head">
        <div class="aia-ava"><i class="bi bi-robot"></i></div>
        <div class="flex-grow-1">
            <div class="aia-title">{{ __('AI Assistant') }}</div>
            <div class="aia-status" id="aiaStatus">…</div>
        </div>
        @can('create-employees')
        <a href="{{ route('ai-docs.index') }}" class="aia-ibtn" title="{{ __('AI document hub') }}" style="text-decoration:none"><i class="bi bi-inboxes"></i> <span class="aia-docs-lbl">{{ __('Document hub') }}</span>@if ($aiaPending)<span class="aia-pend">{{ $aiaPending }}</span>@endif</a>
        @endcan
        @can('edit-employees')
        <a href="{{ route('ai-updates.index') }}" class="aia-ibtn" title="{{ __('Update existing employees (AI)') }}" style="text-decoration:none"><i class="bi bi-arrow-repeat"></i> <span class="aia-docs-lbl">{{ __('Update data') }}</span></a>
        @endcan
        <button type="button" class="aia-ibtn" id="aiaBig" title="{{ __('Full screen') }}"><i class="bi bi-arrows-fullscreen"></i> <span>{{ __('Full screen') }}</span></button>
        <button type="button" class="aia-ibtn" id="aiaClear" title="{{ __('Clear conversation') }}"><i class="bi bi-eraser"></i></button>
        <button type="button" class="aia-ibtn" id="aiaClose" title="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
    </div>
    <div id="aiaLog"><div class="aia-col" id="aiaCol"></div></div>
    <form id="aiaForm" class="aia-foot" autocomplete="off">
        <div class="aia-box">
            <div class="aia-files" id="aiaFiles"></div>
            <input type="file" id="aiaFileInput" multiple hidden accept=".pdf,.jpg,.jpeg,.png,.xlsx,.xls,.csv,.zip">
            <textarea id="aiaInput" rows="2" maxlength="2000" placeholder="{{ __('Ask anything about Pro Worker, e.g. How many workers of employer ABC have visas expiring within 60 days?') }}"></textarea>
            <div class="aia-tools">
                <button class="btn btn-outline-secondary btn-sm" id="aiaAttach" type="button" title="{{ __('Attach files (PDF, photos, Excel, ZIP) — or drag them here') }}"><i class="bi bi-paperclip"></i> <span>{{ __('Attach') }}</span></button>
                <button class="btn btn-outline-danger btn-sm" id="aiaMic" type="button"><i class="bi bi-mic-fill"></i> <span>{{ __('Press to speak') }}</span></button>
                <span class="aia-hint">{{ __('Enter = send · Shift+Enter = new line') }}</span>
                <button class="btn btn-primary btn-sm" id="aiaSend" type="submit"><span>{{ __('Send') }}</span> <i class="bi bi-send-fill ms-1"></i></button>
            </div>
        </div>
    </form>
</div>

<script>
(() => {
    const T = {!! json_encode([
        'online' => __('Online — ready to help'),
        'searchPick' => __('Type to search, then choose…'),
        'noMatch' => __('No match'),
        'offline' => __('Offline — the AI computer is switched off. Your question will wait in the queue.'),
        'thinking' => __('Thinking…'),
        'queued' => __('Waiting in queue…'),
        'failed' => __('Could not answer'),
        'hello' => __('Hello! Ask me how to use any menu, or ask me to find, count or summarise workers. I only see what your account can see.'),
        'clearConfirm' => __('Clear this conversation?'),
        'download' => __('Download Excel'),
        'error' => __('Something went wrong, please try again.'),
        'criteria' => __('Condition used'),
        'advExport' => __('Advanced Export (choose columns)'),
        'files' => __('Download documents / photos'),
        'noMic' => __('This browser cannot take voice input. Please use Chrome or Edge.'),
        'listening' => __('Listening… press the microphone again to stop'),
        'people' => __(':count people'),
        'speak' => __('Press to speak'),
        'stop' => __('Stop listening'),
        'full' => __('Full screen'),
        'small' => __('Shrink'),
        'you' => __('You'),
        'sub' => __('Ask how to use any menu, or ask me to find, count or summarise workers. I only see what your account can see.'),
        'botName' => __('AI Assistant'),
        'greet' => __('Hello, how can I help?'),
        'copy' => __('Copy'),
        'copied' => __('Copied'),
        'shown' => __('Showing the first :shown of :total — use Advanced Export for the full list'),
        'sugs' => [__('How many workers have visas expiring within 30 days?'), __('Which workers have no photo attached?'), __('Which employer has the most workers?'), __('How do I cancel several notifications at once?')],
        'cancel' => __('Cancel'),
        'ok' => __('OK'),
        'open' => __('Open'),
        'choose' => __('-- Choose --'),
        'dropHere' => __('Drop files here'),
        'tooMany' => __('At most 30 files at a time (a ZIP counts as one).'),
        'removeFile' => __('Remove this file'),
        'reading' => __('The AI computer is reading the documents — I will answer here when it is done…'),
        'orType' => __('Or just type what you want me to do.'),
        'removeAll' => __('Remove all files'),
        'micDenied' => __('The microphone is blocked. Allow the microphone for this site (lock icon in the address bar), then try again.'),
    ], JSON_UNESCAPED_UNICODE) !!};
    const URL_STATE = @json(route('ai-assistant.state')), URL_ASK = @json(route('ai-assistant.ask')),
          URL_ITEM = @json(url('/ai-assistant/requests')), URL_CLEAR = @json(route('ai-assistant.clear')),
          URL_INTAKE = @json(route('ai-assistant.intake')), URL_ANS = @json(url('/ai-assistant/intake'));
    let pendingFiles = [];
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const $ = id => document.getElementById(id);
    let items = [], online = false, timer = null, loaded = false, lastSig = '', lastCount = -1, stick = true;

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    // ข้อความของ AI → ย่อหน้า / รายการ / ตัวหนา (escape ก่อนเสมอ)
    function fmt(text) {
        const lines = esc(text || '').split(/\n/);
        let html = '', list = null, para = [];
        const flushP = () => { if (para.length) { html += `<p>${para.join('<br>')}</p>`; para = []; } };
        const flushL = () => { if (list) { html += `</${list}>`; list = null; } };
        for (const raw of lines) {
            const ln = raw.trim();
            let m;
            if ((m = ln.match(/^(?:[-•*])\s+(.*)$/))) { flushP(); if (list !== 'ul') { flushL(); html += '<ul>'; list = 'ul'; } html += `<li>${m[1]}</li>`; }
            else if ((m = ln.match(/^\d+[.)]\s+(.*)$/))) { flushP(); if (list !== 'ol') { flushL(); html += '<ol>'; list = 'ol'; } html += `<li>${m[1]}</li>`; }
            else if (!ln) { flushP(); flushL(); }
            else { flushL(); para.push(ln); }
        }
        flushP(); flushL();
        return html.replace(/\*\*(.+?)\*\*/g, '<b>$1</b>')
            .replace(/(https?:\/\/[^\s<>"')]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>');
    }

    function render() {
        const col = $('aiaCol');
        let h = '';
        if (!items.length) {
            h = `<div class="aia-hello"><div class="aia-ava"><i class="bi bi-robot"></i></div><h6>${esc(T.greet)}</h6><p>${esc(T.sub)}</p>`
              + `<div class="aia-sugs">${T.sugs.map(q => `<button type="button" class="aia-sug" data-aia-sug="${esc(q)}">${esc(q)}</button>`).join('')}</div></div>`;
        }
        for (const it of items) {
            h += `<div class="aia-turn"><div class="aia-me"><div class="aia-bub">${esc(it.message)}</div><div class="aia-time">${esc(it.at)}</div></div>`;
            h += `<div class="aia-bot"><div class="aia-ava sm"><i class="bi bi-robot"></i></div><div class="aia-bot-body">`;
            if (it.status === 'done') {
                h += `<div class="aia-name"><b>${esc(T.botName)}</b><button type="button" class="aia-copy" data-aia-copy="${it.id}" title="${esc(T.copy)}"><i class="bi bi-copy"></i> ${esc(T.copy)}</button></div>`;
                h += `<div class="aia-card">${fmt(it.reply)}`;
                const d = it.data || {};
                if (d.query) h += `<div><span class="aia-chip"><i class="bi bi-funnel"></i>${esc(T.criteria)}: ${esc(d.query.description)} · <b>${esc(T.people.replace(':count', d.query.total))}</b></span></div>`;
                if (d.table && d.table.columns) {
                    h += `<div class="aia-tbl"><table><thead><tr>${d.table.columns.map(c => `<th>${esc(c)}</th>`).join('')}</tr></thead><tbody>`
                       + d.table.rows.map(r => `<tr>${r.map(c => `<td>${esc(c)}</td>`).join('')}</tr>`).join('') + `</tbody></table></div>`;
                    if (d.query && d.query.total > d.table.rows.length) h += `<div class="aia-more">${esc(T.shown.replace(':shown', d.table.rows.length).replace(':total', d.query.total))}</div>`;
                }
                if (d.intake) {
                    const k = d.intake, last = it === items[items.length - 1];
                    if (k.status === 'asking' && k.ask && last) {
                        h += `<div class="aia-ask">`;
                        for (const c of (k.ask.choices || [])) h += `<button type="button" class="btn btn-outline-primary btn-sm" data-aia-ans="${k.id}" data-key="${esc(k.ask.key)}" data-value="${esc(c.value)}" data-label="${esc(c.label)}">${esc(c.label)}</button>`;
                        // ตัวเลือกยาว (เช่น นายจ้างทั้งหมด): ช่องพิมพ์ค้นหา + รายการให้คลิกเลือก แบบช่องค้นหาในโปรแกรม (2026-12-21)
                        if (k.ask.select) { comboOpts[k.id] = k.ask.select;
                            h += `<div class="aia-combo" data-aia-combo="${k.id}"><input type="text" class="form-control form-control-sm" data-aia-combo-q="${k.id}" placeholder="${esc(T.searchPick)}" autocomplete="off">`
                            + `<input type="hidden" id="aiaSel${k.id}"><div class="aia-combo-list"></div></div>`
                            + `<button type="button" class="btn btn-primary btn-sm" data-aia-ans="${k.id}" data-key="${esc(k.ask.key)}" data-sel="aiaSel${k.id}">${esc(T.ok)}</button>`; }
                        h += `<button type="button" class="btn btn-link btn-sm text-danger" data-aia-ans="${k.id}" data-key="cancel" data-value="1" data-label="${esc(T.cancel)}">${esc(T.cancel)}</button>`
                           + `<div class="w-100 small text-muted"><i class="bi bi-keyboard me-1"></i>${esc(T.orType)}</div></div>`;
                    }
                    if (k.links) h += `<div class="aia-ask">${k.links.map(l => `<a class="btn btn-success btn-sm" href="${esc(l.url)}"><i class="bi bi-box-arrow-up-right me-1"></i>${esc(T.open)}: ${esc(l.label)}</a>`).join('')}</div>`;
                }
                // ปุ่มพาไปเมนู / หน้าที่ลูกจ้างคนนี้อยู่ (2026-12-17)
                if (d.links && d.links.length) h += `<div class="aia-links">${d.links.map(l => `<a class="btn btn-outline-primary btn-sm" href="${esc(l.url)}"><i class="bi bi-box-arrow-up-right me-1"></i>${esc(l.label)}${l.detail ? ` <span class="text-muted small">· ${esc(l.detail)}</span>` : ''}</a>`).join('')}</div>`;
                if (d.query && d.query.total > 0) {
                    h += `<div class="aia-acts"><button type="button" class="btn btn-success" data-aia-export="${it.id}"><i class="bi bi-file-earmark-excel me-1"></i>${esc(T.advExport)}</button>`
                       + `<button type="button" class="btn btn-outline-primary" data-aia-files="${it.id}"><i class="bi bi-download me-1"></i>${esc(T.files)}</button></div>`;
                }
                h += `</div>`;
            } else if (it.status === 'failed') {
                h += `<div class="aia-name"><b>${esc(T.botName)}</b></div><div class="aia-card err"><i class="bi bi-exclamation-triangle me-1"></i>${esc(T.failed)}: ${esc(it.error || '')}</div>`;
            } else {
                h += `<div class="aia-name"><b>${esc(T.botName)}</b></div><div class="aia-card"><span class="aia-typing"><i></i><i></i><i></i></span><span class="aia-wait">${esc(it.status === 'reading' ? T.reading : (it.status === 'working' ? T.thinking : T.queued))}</span></div>`;
            }
            h += `</div></div></div>`;
        }
        // เลื่อนลงล่างเฉพาะเมื่อมีข้อความใหม่ หรือผู้ใช้อยู่ล่างสุดอยู่แล้ว — ไม่ดึงกลับลงตอนกำลังเลื่อนอ่านข้างบน
        const log = $('aiaLog');
        const sig = items.length + ':' + items.map(i => i.status).join(',');
        const changed = sig !== lastSig;
        const prevTop = log.scrollTop;
        col.innerHTML = h;
        restoreCombos();
        if (changed && items.length !== lastCount && lastCount !== -1) stick = true;   // มีข้อความใหม่ → ลงไปดู
        if (stick) toBottom();
        else log.scrollTop = prevTop;
        lastSig = sig; lastCount = items.length;
        $('aiaDot').classList.toggle('on', online);
        $('aiaStatus').classList.toggle('on', online);
        $('aiaStatus').textContent = online ? T.online : T.offline;
    }

    // ───── ช่องค้นหา + รายการ (ask.select) ─────
    const comboOpts = {}, comboState = {};
    const normQ = t => String(t || '').toLowerCase().replace(/\s+/g, '');
    function comboMatches(id, q) {
        const words = String(q || '').toLowerCase().split(/\s+/).filter(Boolean).map(normQ);
        return (comboOpts[id] || []).filter(o => { const hay = normQ(o.label + ' ' + (o.sub || '')); return words.every(w => hay.includes(w)); });
    }
    function openCombo(id) {
        const box = $('aiaLog').querySelector(`[data-aia-combo="${id}"]`); if (!box) return;
        const q = box.querySelector('[data-aia-combo-q]').value;
        const list = comboMatches(id, q), more = list.length > 80;
        box.querySelector('.aia-combo-list').innerHTML = list.length
            ? list.slice(0, 80).map(o => `<button type="button" data-aia-pick="${id}" data-v="${esc(o.value)}" class="${comboState[id] && String(comboState[id].value) === String(o.value) ? 'on' : ''}">${esc(o.label)}${o.sub ? `<span class="sub">${esc(o.sub)}</span>` : ''}</button>`).join('')
              + (more ? `<div class="none">… ${esc(T.searchPick)}</div>` : '')
            : `<div class="none">${esc(T.noMatch)}</div>`;
        box.classList.add('open');
    }
    function closeCombos(except) { $('aiaLog').querySelectorAll('.aia-combo.open').forEach(b => { if (b.dataset.aiaCombo !== except) b.classList.remove('open'); }); }
    function restoreCombos() {
        $('aiaLog').querySelectorAll('[data-aia-combo]').forEach(b => {
            const st = comboState[b.dataset.aiaCombo]; if (!st) return;
            b.querySelector('[data-aia-combo-q]').value = st.q || '';
            if (st.value) b.querySelector('input[type=hidden]').value = st.value;
        });
    }
    $('aiaLog').addEventListener('input', e => {
        const q = e.target.closest('[data-aia-combo-q]'); if (!q) return;
        const id = q.dataset.aiaComboQ;
        comboState[id] = { q: q.value, value: '', label: '' };                         // พิมพ์ใหม่ = ยังไม่ได้เลือก
        openCombo(id);
    });
    $('aiaLog').addEventListener('focusin', e => { const q = e.target.closest('[data-aia-combo-q]'); if (q) openCombo(q.dataset.aiaComboQ); });
    $('aiaLog').addEventListener('keydown', e => {
        const q = e.target.closest('[data-aia-combo-q]'); if (!q || e.key !== 'Enter') return;
        e.preventDefault();
        const first = $('aiaLog').querySelector(`[data-aia-combo="${q.dataset.aiaComboQ}"] [data-aia-pick]`); if (first) first.click();
    });
    $('aiaLog').addEventListener('mousedown', e => {
        const pick = e.target.closest('[data-aia-pick]');
        if (pick) {
            e.preventDefault();
            const id = pick.dataset.aiaPick, o = (comboOpts[id] || []).find(x => String(x.value) === pick.dataset.v);
            if (!o) return;
            comboState[id] = { q: o.label, value: o.value, label: o.label };
            const box = $('aiaLog').querySelector(`[data-aia-combo="${id}"]`);
            box.querySelector('[data-aia-combo-q]').value = o.label;
            box.querySelector('input[type=hidden]').value = o.value;
            box.classList.remove('open');
            return;
        }
        closeCombos(e.target.closest('[data-aia-combo]')?.dataset.aiaCombo);
    });

    async function api(url, opts = {}) {
        const r = await fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF }, ...opts });
        const d = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(d.message || T.error);
        return d;
    }

    async function refresh() {
        try { const d = await api(URL_STATE); items = d.items; online = d.online; loaded = true; render(); schedule(); } catch (e) {}
    }

    function schedule() {
        clearTimeout(timer);
        const waiting = items.some(i => i.status === 'queued' || i.status === 'working' || i.status === 'reading');
        if (waiting) timer = setTimeout(poll, 2000);
        else if ($('aiaPanel').classList.contains('open')) timer = setTimeout(refresh, 20000);
    }

    async function poll() {
        const pending = items.filter(i => i.status === 'queued' || i.status === 'working' || i.status === 'reading');
        for (const p of pending) {
            try {
                const d = await api(`${URL_ITEM}/${p.id}`);
                online = d.online;
                Object.assign(p, d.item);
            } catch (e) {}
        }
        render(); schedule();
    }

    // เปิดแชท → ไปข้อความล่าสุด (ล่างสุด) เสมอ; ตอนหน้าต่างยังปิด เบราว์เซอร์คำนวณความสูงไม่ได้ จึงต้องเลื่อนซ้ำหลังเปิด
    function toBottom() {
        const log = $('aiaLog');
        log.scrollTop = log.scrollHeight;
        requestAnimationFrame(() => { log.scrollTop = log.scrollHeight; });
    }
    // รูปในแชทโหลดเสร็จทีหลังทำให้ความสูงเพิ่ม → ถ้าอยู่ล่างสุดอยู่ ให้ตามลงไปด้วย
    $('aiaLog').addEventListener('load', () => { if (stick) toBottom(); }, true);
    // "ติดล่างสุด" เปลี่ยนเฉพาะเมื่อคนเลื่อนเอง (ล้อเมาส์ / นิ้ว / คีย์ / ลากแถบเลื่อน) — การเลื่อนของโปรแกรมเองไม่นับ
    let userScroll = false;
    const mark = () => { userScroll = true; };
    ['wheel', 'touchmove', 'keydown', 'pointerdown'].forEach(ev => $('aiaLog').addEventListener(ev, mark, {passive: true}));
    $('aiaLog').addEventListener('scroll', () => {
        if (!userScroll) return;
        const l = $('aiaLog');
        stick = l.scrollHeight - l.scrollTop - l.clientHeight < 80;
    }, {passive: true});
    ['pointerup', 'touchend'].forEach(ev => document.addEventListener(ev, () => setTimeout(() => { userScroll = false; }, 400), {passive: true}));
    $('aiaLog').addEventListener('wheel', () => { clearTimeout(mark.t); mark.t = setTimeout(() => { userScroll = false; }, 400); }, {passive: true});
    // ความสูงของแชทเปลี่ยน (เปิดหน้าต่าง, ข้อความ/รูปโหลดเสร็จ, ขยายเต็มจอ) → ถ้าติดล่างสุดอยู่ ให้ลงไปล่างสุดเสมอ
    if (window.ResizeObserver) {
        const ro = new ResizeObserver(() => { if (stick && $('aiaPanel').classList.contains('open')) toBottom(); });
        ro.observe($('aiaCol')); ro.observe($('aiaLog'));
    }

    $('aiaFab').addEventListener('click', () => {
        const open = $('aiaPanel').classList.toggle('open');
        if (open) { stick = true; toBottom(); setTimeout(toBottom, 120); refresh(); setTimeout(() => $('aiaInput').focus(), 50); } else clearTimeout(timer);
    });
    $('aiaClose').addEventListener('click', () => { setBig(false); $('aiaPanel').classList.remove('open'); clearTimeout(timer); });
    const grow = () => { const t = $('aiaInput'); t.style.height = 'auto'; t.style.height = Math.min(t.scrollHeight, 160) + 'px'; };
    $('aiaInput').addEventListener('input', grow);
    $('aiaInput').addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); $('aiaForm').requestSubmit(); } });
    $('aiaForm').addEventListener('submit', async e => {
        e.preventDefault();
        const msg = $('aiaInput').value.trim();
        if (!msg && !pendingFiles.length) return;
        stopMic();
        $('aiaInput').value = ''; grow();
        $('aiaSend').disabled = true;
        try {
            let d;
            if (pendingFiles.length) {
                // ไฟล์ + คำสั่ง → ระบบอ่านคำสั่ง ถามกลับถ้าไม่ครบ แล้วส่งงานเข้าฮับเอกสาร
                const fd = new FormData();
                fd.append('message', msg);
                pendingFiles.forEach(f => fd.append('files[]', f));
                const r = await fetch(URL_INTAKE, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: fd });
                d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.message || T.error);
                pendingFiles = []; drawFiles();
            } else {
                d = await api(URL_ASK, { method: 'POST', body: JSON.stringify({ message: msg }) });
            }
            items.push(d.item); online = d.online; render(); schedule();
        } catch (err) {
            if (!$('aiaInput').value.trim()) { $('aiaInput').value = msg; grow(); }   // ส่งไม่สำเร็จ → คืนข้อความให้แก้แล้วส่งใหม่
            (window.appToast ? window.appToast(err.message, 'error') : window.appAlert?.(err.message));
        } finally { $('aiaSend').disabled = false; $('aiaInput').focus(); }
    });
    $('aiaClear').addEventListener('click', async () => {
        const go = window.appConfirm ? await window.appConfirm(T.clearConfirm) : true;
        if (!go) return;
        try { await api(URL_CLEAR, { method: 'POST' }); refresh(); } catch (e) {}
    });
    // ปุ่มใต้คำตอบ: เปิดหน้าต่างเดิมของโปรแกรม (ส่งออกขั้นสูง / ดาวน์โหลดเอกสาร) ด้วยรายชื่อตามที่ AI นับไว้
    $('aiaLog').addEventListener('click', async e => {
        const ans = e.target.closest('[data-aia-ans]');
        if (ans) {
            let value = ans.dataset.value, label = ans.dataset.label;
            if (ans.dataset.sel) {
                const st = comboState[ans.dataset.aiaAns];
                if (!st || !st.value) { const q = $('aiaLog').querySelector(`[data-aia-combo-q="${ans.dataset.aiaAns}"]`); if (q) { q.focus(); openCombo(ans.dataset.aiaAns); } return; }
                value = st.value; label = st.label;
            }
            ans.disabled = true;
            try {
                const d = await api(`${URL_ANS}/${ans.dataset.aiaAns}/answer`, { method: 'POST', body: JSON.stringify({ key: ans.dataset.key, value, label }) });
                items.push(d.item); online = d.online; render(); schedule();
            } catch (err) { (window.appToast ? window.appToast(err.message, 'error') : window.appAlert?.(err.message)); ans.disabled = false; }
            return;
        }
        const sug = e.target.closest('[data-aia-sug]');
        if (sug) { $('aiaInput').value = sug.dataset.aiaSug; grow(); $('aiaForm').requestSubmit(); return; }
        const cp = e.target.closest('[data-aia-copy]');
        if (cp) {
            const it = items.find(i => String(i.id) === cp.dataset.aiaCopy);
            try { await navigator.clipboard.writeText(it ? it.reply : ''); cp.innerHTML = `<i class="bi bi-check2"></i> ${esc(T.copied)}`; } catch (err) {}
            return;
        }
        const b = e.target.closest('[data-aia-export],[data-aia-files]');
        if (!b) return;
        const id = b.dataset.aiaExport || b.dataset.aiaFiles;
        b.disabled = true;
        try {
            const d = await api(`${URL_ITEM}/${id}/ids`);
            if (b.dataset.aiaFiles) {
                if (window.openBulkDownloadModal) window.openBulkDownloadModal(d.ids);
                return;
            }
            const modal = document.getElementById('advancedExportModal');
            if (!modal) return;
            const form = modal.querySelector('form');
            form.reset();
            modal.querySelector('#export_employee_ids').value = JSON.stringify(d.ids);
            modal.querySelector('#export_source_menu').value = 'ai_assistant';
            // ติ๊กหัวข้อที่ AI แนะนำไว้ให้ตามลำดับ (ผู้ใช้เปลี่ยนได้ก่อนกดส่งออก)
            const it = items.find(i => String(i.id) === String(id));
            for (const col of ((it && it.data && it.data.query && it.data.query.columns) || [])) {
                const cb = form.querySelector(`.export-checkbox[value="${CSS.escape(col)}"]`);
                if (cb && !cb.checked && !cb.disabled) cb.click();
            }
            setBig(false);
            document.body.appendChild(modal);
            bootstrap.Modal.getOrCreateInstance(modal).show();
        } catch (err) {
            (window.appToast ? window.appToast(err.message, 'error') : window.appAlert?.(err.message));
        } finally { b.disabled = false; }
    });

    // ขยายเต็มหน้า (ขยายไปทางซ้าย) / ย่อกลับ — คลิกที่ว่างนอกหน้าต่าง = ย่อกลับ (ถ้าขยายอยู่) หรือปิด
    const setBig = on => {
        $('aiaPanel').classList.toggle('big', on);
        $('aiaBackdrop').classList.toggle('show', on);
        $('aiaBig').innerHTML = on ? `<i class="bi bi-fullscreen-exit"></i> <span>${esc(T.small)}</span>` : `<i class="bi bi-arrows-fullscreen"></i> <span>${esc(T.full)}</span>`;
        $('aiaBig').title = on ? T.small : T.full;
    };
    $('aiaBig').addEventListener('click', () => setBig(!$('aiaPanel').classList.contains('big')));
    $('aiaBackdrop').addEventListener('click', () => setBig(false));
    document.addEventListener('mousedown', e => {
        const panel = $('aiaPanel');
        if (!panel.classList.contains('open') || panel.classList.contains('big')) return;
        // คลิกในหน้าต่าง / ปุ่มหุ่นยนต์ / ป๊อปอัพของโปรแกรม (ส่งออกขั้นสูง ฯลฯ) ไม่นับ
        if (e.target.closest('#aiaPanel, #aiaFab, .modal, .swal2-container, .modal-backdrop')) return;
        panel.classList.remove('open'); clearTimeout(timer);
    });

    // พูดแทนพิมพ์ (ระบบรู้จำเสียงของเบราว์เซอร์ Chrome/Edge) — กดเริ่ม กดอีกครั้งเพื่อหยุด แล้วตรวจข้อความก่อนกดส่ง
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    let rec = null, base = '';
    // หยุดฟังทันที และไม่เอาผลที่ยังค้างมาใส่ช่องอีก (ใช้ตอนกดส่ง)
    function stopMic() {
        if (!rec) return;
        rec.onresult = null;
        try { rec.abort(); } catch (e) {}
        base = '';
    }
    $('aiaMic').addEventListener('click', () => {
        if (!SR) { (window.appToast ? window.appToast(T.noMic, 'info') : alert(T.noMic)); return; }
        if (rec) { rec.stop(); return; }
        rec = new SR();
        rec.lang = (document.documentElement.lang || 'th').startsWith('th') ? 'th-TH' : (document.documentElement.lang || 'th-TH');
        rec.interimResults = true; rec.continuous = true;
        base = $('aiaInput').value ? $('aiaInput').value.trim() + ' ' : '';
        rec.onresult = ev => {
            let txt = '';
            for (const r of ev.results) txt += r[0].transcript;
            $('aiaInput').value = base + txt; grow();
        };
        rec.onend = () => { rec = null; $('aiaMic').classList.remove('on'); $('aiaMic').innerHTML = `<i class="bi bi-mic-fill"></i> <span>${esc(T.speak)}</span>`; $('aiaInput').placeholder = PH; $('aiaInput').focus(); };
        rec.onerror = ev => {
            if (ev.error === 'not-allowed' || ev.error === 'service-not-allowed') (window.appAlert ? window.appAlert(T.micDenied) : alert(T.micDenied));
        };
        $('aiaMic').classList.add('on');
        $('aiaMic').innerHTML = `<i class="bi bi-stop-fill"></i> <span>${esc(T.stop)}</span>`;
        $('aiaInput').placeholder = T.listening;
        rec.start();
    });
    const PH = $('aiaInput').placeholder;

    // แนบไฟล์: ปุ่มคลิปหนีบ / ลากมาวางในหน้าต่าง / วางรูปจากคลิปบอร์ด (Ctrl+V)
    function drawFiles() {
        $('aiaFiles').innerHTML = pendingFiles.map((f, i) => `<span class="aia-fchip" title="${esc(f.name)}"><i class="bi bi-file-earmark"></i><span class="aia-fname">${esc(f.name)}</span><button type="button" data-aia-rm="${i}" title="${esc(T.removeFile)}" aria-label="${esc(T.removeFile)}">&times;</button></span>`).join('')
            + (pendingFiles.length > 1 ? `<button type="button" class="aia-fclear" data-aia-rmall="1">${esc(T.removeAll)}</button>` : '');
    }
    function addFiles(list) {
        for (const f of list) {
            if (pendingFiles.length >= 30) { (window.appToast ? window.appToast(T.tooMany, 'warning') : null); break; }
            pendingFiles.push(f);
        }
        drawFiles(); $('aiaInput').focus();
    }
    $('aiaAttach').addEventListener('click', () => $('aiaFileInput').click());
    $('aiaFileInput').addEventListener('change', e => { addFiles(e.target.files); e.target.value = ''; });
    $('aiaFiles').addEventListener('click', e => {
        if (e.target.closest('[data-aia-rmall]')) { pendingFiles = []; drawFiles(); $('aiaInput').focus(); return; }
        const b = e.target.closest('[data-aia-rm]');
        if (b) { pendingFiles.splice(+b.dataset.aiaRm, 1); drawFiles(); $('aiaInput').focus(); }
    });
    const panel = $('aiaPanel');
    ['dragenter', 'dragover'].forEach(ev => panel.addEventListener(ev, e => { if ([...(e.dataTransfer?.types || [])].includes('Files')) { e.preventDefault(); panel.classList.add('drop'); } }));
    ['dragleave', 'drop'].forEach(ev => panel.addEventListener(ev, e => { if (ev === 'dragleave' && panel.contains(e.relatedTarget)) return; panel.classList.remove('drop'); }));
    panel.addEventListener('drop', e => { if (e.dataTransfer?.files?.length) { e.preventDefault(); addFiles(e.dataTransfer.files); } });
    $('aiaInput').addEventListener('paste', e => {
        const fs = [...(e.clipboardData?.files || [])];
        if (fs.length) { e.preventDefault(); addFiles(fs.map((f, i) => f.name && f.name !== 'image.png' ? f : new File([f], `paste-${Date.now()}-${i}.png`, { type: f.type }))); }
    });

    // ไฟสถานะบนปุ่ม: เช็กครั้งแรกตอนเปิดหน้า
    setTimeout(refresh, 1500);
})();
</script>
@endcan
