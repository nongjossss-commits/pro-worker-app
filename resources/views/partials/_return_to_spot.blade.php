{{--
    Back to the same spot after a "Manage selected" tool (2026-11-27).

    Tools in the selection bars (Automated PDF, Advanced Edit, …) leave the page
    with a form carrying redirect_url / redirect_to / return_url = this page, and
    send the user back there when done. The page used to come back at the top
    with every employer card closed, so the user had to find and open the card
    again. Now, just before leaving, the spot is remembered (page scroll, the
    open cards, the scroll inside their employee lists, the card at the top of
    the screen); when the user lands back on that same page it re-opens those
    cards, waits for their lists to load and scrolls back to where they were.

    Nothing to do in the menus themselves: any form going to another page with
    one of those fields pointing at this page counts — submitted normally or
    with form.submit() — and so does a link carrying return_url. Only that one
    return is restored (kept for 2 hours); opening the menu normally starts at
    the top as before.
--}}
<script>
(function () {
    const KEY = 'returnSpot';
    const MAX_AGE = 2 * 60 * 60 * 1000;
    const FIELDS = ['redirect_url', 'redirect_to', 'return_url'];

    const here = () => location.origin + location.pathname + location.search;
    const norm = (u) => {
        try { const x = new URL(u, location.href); return x.origin + x.pathname + x.search; } catch (e) { return ''; }
    };
    const store = {
        get() { try { return JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (e) { return null; } },
        set(v) { try { sessionStorage.setItem(KEY, JSON.stringify(v)); } catch (e) { /* private mode — just no restore */ } },
        clear() { try { sessionStorage.removeItem(KEY); } catch (e) { /* ignore */ } },
    };

    // The element with an id nearest the given point, and how far below the top it sits.
    function anchorAt(x, y, within) {
        let el = document.elementFromPoint(x, y);
        while (el && el !== document.body && !(el.id && (!within || within.contains(el)) && el !== within)) el = el.parentElement;
        if (!el || el === document.body || !el.id) return null;
        const top = within ? el.getBoundingClientRect().top - within.getBoundingClientRect().top : el.getBoundingClientRect().top;
        return { id: el.id, offset: Math.round(top) };
    }

    function rememberSpot() {
        const open = [...document.querySelectorAll('.accordion-collapse.show[id], .collapse.show[id]')]
            .filter(el => !el.closest('.modal, .offcanvas, .dropdown-menu, nav, .navbar, #sidebar, .sidebar'))
            .map(el => el.id);
        const frames = [...document.querySelectorAll('.card-scroll-frame')]
            .filter(f => f.scrollTop > 0)
            .map(f => {
                const owner = f.closest('[id]');
                const r = f.getBoundingClientRect();
                return { owner: owner ? owner.id : null, top: f.scrollTop, anchor: anchorAt(r.left + 30, r.top + 12, f) };
            })
            .filter(f => f.owner);
        const at = Date.now();
        store.set({
            url: here(), at, y: Math.round(window.scrollY), open,
            anchor: anchorAt(Math.round(window.innerWidth / 2), 90, null),
            frames,
        });
        // A form answered with a file download never leaves the page — then
        // forget the spot, or a later normal visit would jump around.
        setTimeout(() => {
            const s = store.get();
            if (!leaving && s && s.at === at) store.clear();
        }, 20000);
    }
    let leaving = false;
    window.addEventListener('pagehide', () => { leaving = true; });
    window.rememberReturnSpot = rememberSpot;

    function leavesForATool(form) {
        if (!form || (form.getAttribute('target') || '_self') !== '_self') return false;
        if (norm(form.action || location.href) === here()) return false; // same page: not leaving
        return FIELDS.some(n => {
            const f = form.querySelector('input[name="' + n + '"]');
            return f && norm(f.value) === here();
        });
    }

    // form.submit() fires no submit event — wrap it once.
    const nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
        try { if (leavesForATool(this)) rememberSpot(); } catch (e) { /* never block the tool */ }
        return nativeSubmit.apply(this, arguments);
    };
    document.addEventListener('submit', function (e) {
        try { if (!e.defaultPrevented && leavesForATool(e.target)) rememberSpot(); } catch (err) { /* ignore */ }
    });
    document.addEventListener('click', function (e) {
        const a = e.target.closest && e.target.closest('a[href*="return_url="]');
        if (!a || (a.target && a.target !== '_self')) return;
        try {
            if (norm(new URL(a.href, location.href).searchParams.get('return_url') || '') === here()) rememberSpot();
        } catch (err) { /* ignore */ }
    });

    // ── Coming back ──────────────────────────────────────────────────────
    function restore(spot) {
        const started = Date.now();
        const lists = () => spot.open.map(id => document.getElementById(id)).filter(Boolean);
        // still loading = a spinner is showing (cards carry hidden "saving" spinners too)
        const loading = () => lists().some(el => [...el.querySelectorAll('.spinner-border')].some(s => s.offsetParent !== null));

        // re-open the cards (their own listeners load the employee lists)
        spot.open.forEach(id => {
            const el = document.getElementById(id);
            if (el && !el.classList.contains('show') && window.bootstrap && bootstrap.Collapse) {
                bootstrap.Collapse.getOrCreateInstance(el, { toggle: false }).show();
            }
        });

        function place() {
            const a = spot.anchor && document.getElementById(spot.anchor.id);
            if (a) {
                window.scrollTo({ top: a.getBoundingClientRect().top + window.scrollY - spot.anchor.offset, behavior: 'instant' });
            } else {
                window.scrollTo({ top: spot.y, behavior: 'instant' });
            }
            (spot.frames || []).forEach(f => {
                const owner = document.getElementById(f.owner);
                const frame = owner && (owner.classList.contains('card-scroll-frame') ? owner : owner.querySelector('.card-scroll-frame'));
                if (!frame) return;
                const inner = f.anchor && document.getElementById(f.anchor.id);
                if (inner && frame.contains(inner)) {
                    frame.scrollTop += inner.getBoundingClientRect().top - frame.getBoundingClientRect().top - f.anchor.offset;
                } else {
                    frame.scrollTop = f.top;
                }
            });
        }

        // wait for the lists to load (up to 10 s), let opening animations / the
        // pages' own "scroll the opened card into view" finish, then place twice
        (function wait() {
            if (loading() && Date.now() - started < 10000) { setTimeout(wait, 150); return; }
            setTimeout(place, 450);
            setTimeout(place, 1100);
        })();
    }

    window.addEventListener('load', function () {
        const spot = store.get();
        if (!spot) return;
        if (Date.now() - spot.at > MAX_AGE) { store.clear(); return; }
        if (spot.url !== here()) return; // still on the tool's page — keep it for the way back
        store.clear();
        if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
        setTimeout(() => restore(spot), 200);
    });
})();
</script>
