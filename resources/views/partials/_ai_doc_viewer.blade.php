{{--
    แผงดูเอกสารครึ่งจอ (2026-12-10): คลิกรูปเอกสาร → เปิดใหญ่ทางขวา ดูไปกรอกไป · ✕ ปิด · ← → เลื่อนหน้า · ซูม / หมุน
    ใช้กับลิงก์/รูปที่มี data-aidv="ที่อยู่ไฟล์" (และ data-aidv-label, data-aidv-key)
    ติดตามว่า "ตอนกรอกช่องไหน เปิดดูเอกสารหน้าไหนอยู่" → window.aiDocViewer.seen[ขอบเขต][ช่อง] = key ของหน้านั้น
    (หน้าตรวจส่งไปพร้อมตอนบันทึก ให้ AI รู้ว่าค่าที่คนกรอกมาจากเอกสารหน้าไหน)
--}}
<style>
    #aidv { position: fixed; top: 0; right: 0; bottom: 0; width: 50vw; max-width: 100vw; background: var(--bs-body-bg, #fff); z-index: 1060;
        box-shadow: -6px 0 24px rgba(0,0,0,.18); display: none; flex-direction: column; }
    #aidv.open { display: flex; }
    #aidv .aidv-head { display: flex; align-items: center; gap: 6px; padding: 8px 10px; border-bottom: 1px solid var(--bs-border-color); background: var(--bs-tertiary-bg, #f8f9fa); }
    #aidv .aidv-title { flex: 1; min-width: 0; font-size: 14px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #aidv .aidv-body { flex: 1; overflow: auto; background: #525659; text-align: center; cursor: grab; }
    #aidv .aidv-body img { transform-origin: center center; margin: 12px auto; display: block; box-shadow: 0 2px 10px rgba(0,0,0,.4); background: #fff; }
    #aidv .aidv-hint { font-size: 12px; padding: 4px 10px; color: var(--bs-secondary-color); border-top: 1px solid var(--bs-border-color); }
    body.aidv-open .content-section { margin-right: 50vw; }
    [data-aidv] { cursor: zoom-in; }
    [data-aidv].aidv-on { outline: 3px solid var(--bs-primary); outline-offset: 1px; }
    @media (max-width: 900px) { #aidv { width: 100vw; } body.aidv-open .content-section { margin-right: 0; } }
</style>
<div id="aidv" aria-hidden="true">
    <div class="aidv-head">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-aidv-act="prev" title="{{ __('Previous page') }}"><i class="bi bi-chevron-left"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-aidv-act="next" title="{{ __('Next page') }}"><i class="bi bi-chevron-right"></i></button>
        <div class="aidv-title" id="aidvTitle"></div>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-aidv-act="out" title="{{ __('Zoom out') }}"><i class="bi bi-zoom-out"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-aidv-act="in" title="{{ __('Zoom in') }}"><i class="bi bi-zoom-in"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-aidv-act="rot" title="{{ __('Rotate') }}"><i class="bi bi-arrow-clockwise"></i></button>
        <a class="btn btn-sm btn-outline-secondary" id="aidvOpen" target="_blank" title="{{ __('Open in a new tab') }}"><i class="bi bi-box-arrow-up-right"></i></a>
        <button type="button" class="btn btn-sm btn-danger" data-aidv-act="close" title="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="aidv-body" id="aidvBody"><img id="aidvImg" alt=""></div>
    <div class="aidv-hint">{{ __('Fill in the form on the left while looking at the document. The AI notes which page you were looking at for each field, to learn where the values come from.') }}</div>
</div>
<script>
(function () {
    if (window.aiDocViewer) return;
    const box = document.getElementById('aidv'), img = document.getElementById('aidvImg'), body = document.getElementById('aidvBody');
    let list = [], idx = -1, zoom = 1, rot = 0, cur = null;
    const seen = {};                                   // seen[scope][field] = key ของหน้าที่เปิดดูอยู่ตอนกรอก
    const draw = () => {
        const w = body.clientWidth - 24;
        img.style.width = (w * zoom) + 'px';
        img.style.transform = rot ? `rotate(${rot}deg)` : '';
    };
    const show = (el) => {
        document.querySelectorAll('[data-aidv].aidv-on').forEach(x => x.classList.remove('aidv-on'));
        cur = el; el.classList.add('aidv-on');
        img.src = el.dataset.aidv; document.getElementById('aidvOpen').href = el.dataset.aidv;
        document.getElementById('aidvTitle').textContent = el.dataset.aidvLabel || '';
        zoom = 1; rot = 0; draw(); body.scrollTop = 0;
        box.classList.add('open'); box.setAttribute('aria-hidden', 'false'); document.body.classList.add('aidv-open');
    };
    const close = () => {
        box.classList.remove('open'); box.setAttribute('aria-hidden', 'true'); document.body.classList.remove('aidv-open');
        document.querySelectorAll('[data-aidv].aidv-on').forEach(x => x.classList.remove('aidv-on')); cur = null;
    };
    document.addEventListener('click', e => {
        const el = e.target.closest('[data-aidv]');
        if (el) {
            e.preventDefault();
            if (cur === el) return close();                // คลิกซ้ำ = ปิด
            const scope = el.closest('[data-aidv-scope]');
            list = [...(scope || document).querySelectorAll('[data-aidv]')];
            idx = list.indexOf(el);
            return show(el);
        }
        const act = e.target.closest('[data-aidv-act]')?.dataset.aidvAct;
        if (!act) return;
        if (act === 'close') close();
        if (act === 'prev' && idx > 0) show(list[--idx]);
        if (act === 'next' && idx < list.length - 1) show(list[++idx]);
        if (act === 'in') { zoom = Math.min(4, zoom * 1.25); draw(); }
        if (act === 'out') { zoom = Math.max(0.4, zoom / 1.25); draw(); }
        if (act === 'rot') { rot = (rot + 90) % 360; draw(); }
    });
    document.addEventListener('keydown', e => {
        if (!box.classList.contains('open') || ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;
        if (e.key === 'Escape') close();
        if (e.key === 'ArrowLeft' && idx > 0) show(list[--idx]);
        if (e.key === 'ArrowRight' && idx < list.length - 1) show(list[++idx]);
    });
    body.addEventListener('wheel', e => { if (e.ctrlKey) { e.preventDefault(); zoom = Math.max(0.4, Math.min(4, zoom * (e.deltaY < 0 ? 1.1 : 0.9))); draw(); } }, { passive: false });
    // ลากเพื่อเลื่อนดูตอนซูม
    let drag = null;
    body.addEventListener('mousedown', e => { drag = { x: e.clientX, y: e.clientY, l: body.scrollLeft, t: body.scrollTop }; body.style.cursor = 'grabbing'; e.preventDefault(); });
    window.addEventListener('mouseup', () => { drag = null; body.style.cursor = ''; });
    window.addEventListener('mousemove', e => { if (drag) { body.scrollLeft = drag.l - (e.clientX - drag.x); body.scrollTop = drag.t - (e.clientY - drag.y); } });
    window.addEventListener('resize', () => box.classList.contains('open') && draw());
    // ติดตาม: พิมพ์ในช่องที่มี data-aidv-field ระหว่างเปิดดูหน้าเอกสาร → จำว่าช่องนี้ดูจากหน้าไหน
    document.addEventListener('input', e => {
        const f = e.target.closest('[data-aidv-field]');
        if (!f || !cur) return;
        const scope = f.closest('[data-aidv-scope]')?.dataset.aidvScope || '_';
        (seen[scope] = seen[scope] || {})[f.dataset.aidvField] = cur.dataset.aidvKey || cur.dataset.aidv;
    });
    window.aiDocViewer = { seen, open: show, close };
})();
</script>
