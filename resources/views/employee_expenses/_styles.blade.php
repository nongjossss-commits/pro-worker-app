{{-- Styles of the work-expense popup / thumbnails (employee_expenses/_global), in <head> so a QR /
     slip picture is small from the first paint instead of flashing full size (2026-11-28). --}}
<style>
    .xp-btn .xp-count { font-size: .65rem; }
    .xp-thumbs { display: flex; flex-wrap: wrap; gap: .4rem; }
    .xp-thumb { position: relative; width: 84px; height: 84px; border: 1px solid var(--bs-border-color); border-radius: .4rem; overflow: hidden; background: var(--bs-tertiary-bg); display: flex; align-items: center; justify-content: center; font-size: .65rem; text-align: center; }
    .xp-thumb img { width: 100%; height: 100%; object-fit: cover; }
    /* remove: quiet until pointed at (2026-11-28) — a saved file is only marked, with ↺ to keep it */
    .xp-thumb .xp-x { position: absolute; top: 2px; right: 2px; border: 0; border-radius: 50%; width: 20px; height: 20px; line-height: 18px; padding: 0; background: rgba(255, 255, 255, .9); color: var(--bs-secondary-color); font-size: .7rem; box-shadow: 0 1px 3px rgba(0,0,0,.25); opacity: .55; transition: opacity .15s, color .15s, background .15s; }
    .xp-thumb:hover .xp-x, .xp-thumb .xp-x:focus { opacity: 1; }
    .xp-thumb .xp-x:hover { background: var(--bs-danger); color: #fff; }
    .xp-thumb[data-att-view] { cursor: zoom-in; }
    .xp-thumb.has-thumb > i { display: none; }
    .xp-thumb .xp-kind { position: absolute; left: 0; right: 0; bottom: 0; font-size: .6rem; text-align: center; background: rgba(0,0,0,.55); color: #fff; }
    /* expense button: one badge per status — not claimed / on a claim / paid (2026-11-28) */
    .xp-btn .xp-st { font-size: .65rem; margin-left: .15rem; }
    .xp-btn.xp-all-paid { border-color: var(--bs-success); color: var(--bs-success); }
    .xp-btn.xp-all-paid:hover { background: var(--bs-success); color: #fff; }
    .xp-thumb.is-removed { opacity: .35; }
    .xp-drop { border: 2px dashed var(--bs-border-color); border-radius: .5rem; padding: .6rem; background: var(--bs-body-bg); }
    .xp-drop.is-over, .xp-drop:focus-within { border-color: var(--bs-warning); }
    .xp-card { border: 1px solid var(--bs-border-color); border-radius: .6rem; padding: .75rem; margin-bottom: .75rem; background: var(--bs-body-bg); }
    .xp-card.is-locked { background: var(--bs-tertiary-bg); }
    .xp-line-row input[type=number] { max-width: 140px; }
    .xp-filtered { display: none !important; }
</style>
