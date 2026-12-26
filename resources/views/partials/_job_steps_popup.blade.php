{{-- Point at a status badge on an employee card (.resolution-badge — Employees, Notifications, employer
     cards, history …) → a long popup with that job card's steps: ticked ones in the colour the job card
     shows, the rest empty (2026-12-26 owner). A quick look without opening the menu; the badge still opens
     the job card when clicked.
     The badge's own link names the card (Employee::getActiveWorkflowsAttribute):
       ?item={production item}&highlight_employee_id={employee}            → Workflow / Pre-Production
       /production/{registration|renewal}/{tab}/operations?highlight_employee_id={employee} → Resolution tab
     Data: GET /job-card-steps/{employee}?ctx=item:{id}|tab:{id} (JobCardStepsController) — asked only after the
     pointer rests 0.35 s on a badge, and kept 30 s, so moving the mouse across a page of cards costs nothing. --}}
<style>
    .jcs-pop { position: fixed; z-index: 1085; max-width: min(560px, calc(100vw - 16px)); min-width: 260px;
        background: var(--bs-body-bg); color: var(--bs-body-color); border: 1px solid var(--bs-border-color);
        border-radius: .75rem; box-shadow: 0 .5rem 1.5rem rgba(0,0,0,.18); padding: .6rem .75rem; font-size: .82rem; }
    .jcs-pop .jcs-head { display: flex; align-items: center; gap: .5rem; margin-bottom: .45rem; font-weight: 600; }
    .jcs-pop .jcs-head .jcs-title { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .jcs-pop .jcs-count { margin-left: auto; white-space: nowrap; font-weight: 500; color: var(--bs-secondary-color); }
    .jcs-pop .jcs-steps { display: flex; flex-wrap: wrap; gap: .3rem; }
    .jcs-pop .jcs-step { border-radius: 50rem; padding: .15rem .65rem; font-size: .78rem; border: 1px solid transparent; }
    .jcs-pop .jcs-step.is-todo { background: var(--bs-tertiary-bg); color: var(--bs-secondary-color); border-color: var(--bs-border-color); }
    .jcs-pop .jcs-note { color: var(--bs-secondary-color); margin-top: .35rem; }
</style>
<script>
(function () {
    const T = {
        count: @js(__(':done of :total steps ticked')),
        none: @js(__('No step ticked yet')),
        empty: @js(__('This job card has no steps yet')),
        failed: @js(__('Could not load the steps')),
        loading: @js(__('Loading...')),
    };
    const BS = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];
    const cache = new Map();   // key -> {at, p: Promise}
    let pop = null, timer = null, hideTimer = null, current = null;

    function esc(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }

    // which job card a badge points at — from its own link
    function cardOf(a) {
        let u;
        try { u = new URL(a.getAttribute('href') || '', location.href); } catch (e) { return null; }
        const emp = u.searchParams.get('highlight_employee_id');
        if (!emp || !/^\d+$/.test(emp)) return null;
        const item = u.searchParams.get('item');
        if (item && /^\d+$/.test(item)) return { emp, ctx: 'item:' + item };
        const m = u.pathname.match(/\/production\/(?:registration|renewal)\/(\d+)\/operations/);
        return m ? { emp, ctx: 'tab:' + m[1] } : null;
    }

    function load(c) {
        const k = c.emp + '|' + c.ctx;
        const hit = cache.get(k);
        if (hit && Date.now() - hit.at < 30000) return hit.p;
        const p = fetch('/job-card-steps/' + c.emp + '?ctx=' + encodeURIComponent(c.ctx), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin'
        }).then(r => r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status)));
        p.catch(() => cache.delete(k));
        cache.set(k, { at: Date.now(), p });
        return p;
    }

    function chip(s) {
        if (!s.done) return '<span class="jcs-step is-todo">' + esc(s.name) + '</span>';
        const c = String(s.color || '');
        const icon = ' <i class="bi bi-check-circle-fill ms-1"></i>';
        if (/^#[0-9a-f]{3,8}$/i.test(c)) return '<span class="jcs-step text-white" style="background:' + c + ';border-color:' + c + '">' + esc(s.name) + icon + '</span>';
        return '<span class="jcs-step text-bg-' + (BS.includes(c) ? c : 'primary') + '">' + esc(s.name) + icon + '</span>';
    }

    function headHtml(a, d) {
        const icon = a.querySelector('i.bi') ? a.querySelector('i.bi').outerHTML : '';
        const title = d && d.title ? d.title : (a.dataset.jcsTitle || a.textContent.trim());
        const count = d && d.total ? '<span class="jcs-count">' + esc(T.count.replace(':done', d.done).replace(':total', d.total)) + '</span>' : '';
        return '<div class="jcs-head">' + icon + '<span class="jcs-title">' + esc((d && d.menu ? d.menu + ' · ' : '') + title) + '</span>' + count + '</div>';
    }

    function place(a) {
        const r = a.getBoundingClientRect(), pw = pop.offsetWidth, ph = pop.offsetHeight, m = 8;
        let left = Math.min(Math.max(m, r.left + r.width / 2 - pw / 2), window.innerWidth - pw - m);
        let top = r.bottom + 6;
        if (top + ph > window.innerHeight - m) top = Math.max(m, r.top - ph - 6);
        pop.style.left = left + 'px';
        pop.style.top = top + 'px';
    }

    function show(a, html) {
        if (!pop) {
            pop = document.createElement('div');
            pop.className = 'jcs-pop';
            pop.setAttribute('role', 'tooltip');
            pop.addEventListener('pointerenter', () => clearTimeout(hideTimer));
            pop.addEventListener('pointerleave', hideSoon);
            document.body.appendChild(pop);
        }
        pop.innerHTML = html;
        pop.style.display = 'block';
        place(a);
    }

    function hide() {
        clearTimeout(timer); clearTimeout(hideTimer);
        if (pop) pop.style.display = 'none';
        if (current && current.dataset.jcsTitle !== undefined) { current.setAttribute('title', current.dataset.jcsTitle); delete current.dataset.jcsTitle; }
        current = null;
    }
    function hideSoon() { clearTimeout(hideTimer); hideTimer = setTimeout(hide, 180); }

    function open(a, c) {
        show(a, headHtml(a, null) + '<div class="jcs-note">' + esc(T.loading) + '</div>');
        load(c).then(d => {
            if (current !== a) return;
            let body;
            if (!d.total) body = '<div class="jcs-note">' + esc(T.empty) + '</div>';
            else body = '<div class="jcs-steps">' + d.steps.map(chip).join('') + '</div>' + (d.done ? '' : '<div class="jcs-note">' + esc(T.none) + '</div>');
            show(a, headHtml(a, d) + body);
        }).catch(() => { if (current === a) show(a, headHtml(a, null) + '<div class="jcs-note text-danger">' + esc(T.failed) + '</div>'); });
    }

    document.addEventListener('pointerover', function (e) {
        if (e.pointerType && e.pointerType !== 'mouse') return;   // touch: the badge just opens the job card
        const a = e.target.closest && e.target.closest('a.resolution-badge');
        if (!a) return;
        if (a === current) { clearTimeout(hideTimer); return; }
        const c = cardOf(a);
        if (!c) return;
        hide();
        current = a;
        // our popup instead of the browser's small tooltip
        if (a.hasAttribute('title')) { a.dataset.jcsTitle = a.getAttribute('title'); a.removeAttribute('title'); }
        timer = setTimeout(() => open(a, c), 350);
    });
    document.addEventListener('pointerout', function (e) {
        const a = e.target.closest && e.target.closest('a.resolution-badge');
        if (!a || a !== current || a.contains(e.relatedTarget)) return;
        clearTimeout(timer);
        if (pop && pop.style.display === 'block') hideSoon(); else hide();
    });
    window.addEventListener('scroll', hide, true);
    document.addEventListener('click', e => { if (e.target.closest && e.target.closest('a.resolution-badge')) hide(); });
})();
</script>
