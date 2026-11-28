{{-- Attach UI (2026-11-28): attach boxes, Ctrl+V / drop into every file field,
     PDF / image previews and a viewer with previous / next — public/js/attach-ui.js --}}
<style>
    /* ── attach box ── */
    .atb { position: relative; border: 1.5px dashed var(--bs-border-color); border-radius: .6rem; padding: .5rem; background: var(--bs-body-bg); outline: none; transition: border-color .15s, background .15s; }
    .atb:focus, .atb:focus-within { border-color: var(--bs-primary); background: var(--bs-primary-bg-subtle); }
    .atb.is-drag { border-color: var(--bs-primary); border-style: solid; background: var(--bs-primary-bg-subtle); }
    .atb-grid { display: flex; flex-wrap: wrap; gap: .5rem; }
    .atb-tile, .atb-add { position: relative; width: 92px; height: 112px; border-radius: .5rem; flex: none; }
    .atb-tile { border: 1px solid var(--bs-border-color); background: var(--bs-tertiary-bg); overflow: hidden; cursor: zoom-in; display: flex; flex-direction: column; }
    .atb-tile:hover, .atb-tile:focus { border-color: var(--bs-primary); box-shadow: 0 2px 8px rgba(0,0,0,.12); outline: none; }
    .atb-tile > img, .atb-tile > .atb-doc { flex: 1 1 auto; min-height: 0; width: 100%; object-fit: cover; }
    .atb-doc { display: flex; align-items: center; justify-content: center; background: var(--bs-body-bg); position: relative; overflow: hidden; }
    .atb-doc > i { font-size: 2rem; color: var(--bs-danger); }
    .atb-doc.has-thumb > i { display: none; }
    .att-pdf-canvas { width: 100%; height: 100%; object-fit: cover; object-position: top; display: block; }
    .att-pages { position: absolute; left: 3px; top: 3px; font-size: .62rem; background: rgba(0,0,0,.55); color: #fff; border-radius: .25rem; padding: 0 .25rem; }
    .atb-name { font-size: .66rem; line-height: 1.15; padding: .15rem .3rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--bs-secondary-color); background: var(--bs-body-bg); border-top: 1px solid var(--bs-border-color-translucent); }
    /* remove: small and quiet, only on hover / keyboard focus (always shown, faintly, on touch screens) — and it always asks first */
    .atb-del { position: absolute; right: 3px; bottom: 21px; width: 22px; height: 22px; padding: 0; border: 0; border-radius: .35rem; background: rgba(255,255,255,.92); color: var(--bs-secondary-color); font-size: .7rem; line-height: 22px; opacity: 0; transition: opacity .15s, color .15s; box-shadow: 0 1px 3px rgba(0,0,0,.2); }
    .atb-tile:hover .atb-del, .atb-tile:focus-within .atb-del, .atb-del:focus { opacity: 1; }
    .atb-del:hover { color: var(--bs-danger); }
    @media (hover: none) { .atb-del { opacity: .75; } }
    .atb-tile.is-removing { opacity: .4; pointer-events: none; }
    .atb-tile.is-uploading, .atb-tile.is-failed { cursor: default; }
    .atb-progress { position: absolute; left: 6px; right: 6px; bottom: 24px; height: 4px; border-radius: 2px; background: rgba(0,0,0,.12); overflow: hidden; }
    .atb-progress > div { height: 100%; width: 0; background: var(--bs-primary); transition: width .2s; }
    .atb-state { position: absolute; left: 0; right: 0; top: 4px; text-align: center; font-size: .62rem; color: var(--bs-secondary-color); }
    .atb-tile.is-failed { border-color: var(--bs-danger); }
    .atb-tile.is-failed .atb-state { color: var(--bs-danger); background: rgba(255,255,255,.9); top: 0; padding: 2px; }
    .atb-tile.is-failed .atb-progress { display: none; }
    .atb-add { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .2rem; border: 1.5px dashed var(--bs-border-color); color: var(--bs-secondary-color); cursor: pointer; font-size: .7rem; text-align: center; padding: .3rem; margin: 0; }
    .atb-add:hover { border-color: var(--bs-primary); color: var(--bs-primary); }
    .atb-add > i { font-size: 1.4rem; }
    .atb-hint { font-size: .7rem; color: var(--bs-secondary-color); margin-top: .35rem; }
    .atb-hint kbd { font-size: .65rem; padding: .05rem .25rem; }
    .atb.is-readonly .atb-add, .atb.is-readonly .atb-hint { display: none; }
    .atb.is-readonly.is-empty::after { content: attr(data-empty-text); font-size: .75rem; color: var(--bs-secondary-color); }

    /* ── Ctrl+V / drop for every file field ── */
    .att-armed { outline: 2px dashed rgba(var(--bs-primary-rgb), .45); outline-offset: 2px; border-radius: .5rem; }
    .att-drag-over { outline: 2px solid var(--bs-primary) !important; outline-offset: 2px; background: var(--bs-primary-bg-subtle) !important; border-radius: .5rem; }

    /* ── page pictures of an attached file (x-att-pages) ── */
    .att-preview { display: flex; flex-direction: column; gap: .25rem; min-width: 0; }
    .atp-strip { display: flex; gap: 6px; min-width: 0; min-height: 76px; overflow: hidden; }
    .atp-page { position: relative; flex: none; width: 56px; height: 76px; padding: 0; border: 1px solid var(--bs-border-color); border-radius: .35rem; background: #fff; overflow: hidden; cursor: zoom-in; display: block; }
    .atp-page:hover, .atp-page:focus-visible { border-color: var(--bs-primary); box-shadow: 0 2px 8px rgba(0,0,0,.18); outline: none; }
    .atp-img { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; }
    .atp-img > img { width: 100%; height: 100%; object-fit: cover; object-position: top; display: block; }
    .atp-img > i { font-size: 1.5rem; color: var(--bs-danger); opacity: .7; }
    .atp-placeholder { cursor: default; border-style: dashed; }
    .atp-no { position: absolute; left: 2px; bottom: 2px; font-size: .6rem; line-height: 1.2; background: rgba(0,0,0,.55); color: #fff; border-radius: .2rem; padding: 0 .22rem; }
    .atp-more { position: absolute; inset: 0; background: rgba(15, 23, 42, .6); color: #fff; font-weight: 700; font-size: .95rem; display: flex; align-items: center; justify-content: center; }
    .att-preview-meta { min-width: 0; font-size: .7rem; color: var(--bs-secondary-color); display: flex; flex-wrap: wrap; gap: .1rem .6rem; }
    .att-preview-meta .att-preview-name { max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .att-preview-paste { color: var(--bs-primary); }

    /* mega: the picture under the mouse, about 3× — gone when the mouse leaves */
    .att-mega { position: fixed; z-index: 2100; pointer-events: none; background: #fff; border-radius: .55rem; padding: 4px; box-shadow: 0 14px 44px rgba(0,0,0,.38); opacity: 0; transform: scale(.55); transition: opacity .12s ease, transform .14s ease; }
    .att-mega.show { opacity: 1; transform: scale(1); }
    .att-mega img { display: block; object-fit: contain; background: #fff; border-radius: .3rem; }
    .att-mega-cap { display: block; max-width: 100%; font-size: .72rem; color: #555; padding: 3px 4px 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .att-mega.loading::after { content: ""; position: absolute; right: 10px; top: 10px; width: 16px; height: 16px; border: 2px solid rgba(0,0,0,.15); border-top-color: var(--bs-primary); border-radius: 50%; animation: attSpin .7s linear infinite; }
    @keyframes attSpin { to { transform: rotate(360deg); } }
    /* fan-out: every page of a long file */
    .att-fan { position: fixed; z-index: 2090; display: none; background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: .6rem; padding: .4rem .5rem .5rem; box-shadow: 0 10px 30px rgba(0,0,0,.25); }
    .att-fan.show { display: block; }
    .att-fan-head { font-size: .72rem; color: var(--bs-secondary-color); margin-bottom: .3rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .att-fan-pages { display: flex; flex-wrap: wrap; gap: 6px; max-height: 60vh; overflow: auto; }

    /* employee photos open in the viewer on click */
    [data-photo-view], [data-photo-view] img, img.employee-photo-thumb { cursor: zoom-in; }

    /* ── viewer ── */
    .att-viewer { position: fixed; inset: 0; z-index: 2000; background: rgba(15, 18, 24, .92); display: none; flex-direction: column; }
    .att-viewer.show { display: flex; }
    html.att-viewer-open { overflow: hidden; }
    .att-viewer-bar { display: flex; align-items: center; gap: .75rem; padding: .5rem .9rem; color: #fff; font-size: .9rem; }
    .att-viewer-name { flex: 1 1 auto; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .att-viewer-count { opacity: .75; white-space: nowrap; }
    .att-viewer-btn { color: #fff; background: rgba(255,255,255,.12); border: 0; border-radius: .4rem; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; }
    .att-viewer-btn:hover { background: rgba(255,255,255,.25); color: #fff; }
    .att-viewer-body { flex: 1 1 auto; min-height: 0; display: flex; align-items: center; justify-content: center; padding: 0 3.5rem 1rem; }
    .att-viewer-body img { max-width: 100%; max-height: 100%; object-fit: contain; background: #fff; box-shadow: 0 4px 30px rgba(0,0,0,.5); }
    .att-viewer-body iframe { width: min(1000px, 100%); height: 100%; border: 0; background: #fff; border-radius: .3rem; }
    .att-viewer-nav { position: absolute; top: 50%; transform: translateY(-50%); width: 44px; height: 64px; border: 0; border-radius: .5rem; background: rgba(255,255,255,.12); color: #fff; font-size: 1.4rem; }
    .att-viewer-nav:hover { background: rgba(255,255,255,.25); }
    .att-viewer-nav.prev { left: .5rem; } .att-viewer-nav.next { right: .5rem; }
    @media (max-width: 575.98px) { .att-viewer-body { padding: 0 .25rem .5rem; } .att-viewer-nav { width: 34px; height: 52px; } }
</style>
<script>window.AttachUIText = {!! json_encode([
    'uploading' => __('Uploading…'),
    'failed' => __('Not uploaded'),
    'retry' => __('Try again'),
    'dismiss' => __('Dismiss'),
    'removeTitle' => __('Remove this file?'),
    'removeText' => __('The file :name is removed from here. This cannot be undone.'),
    'remove' => __('Remove'),
    'tooBig' => __(':name is :size — larger than :max, it cannot be uploaded.'),
    'pasted' => __(':n file(s) added to :field'),
    'armed' => __('Press Ctrl+V to paste a file here'),
    'open' => __('Open in a new tab'),
    'close' => __('Close'),
    'of' => __('of'),
    'error' => __('Could not upload the file.'),
    'removeFailed' => __('Could not remove the file.'),
    'pages' => __(':n pages'),
    'download' => __('Download'),
    'added' => __(':n file(s) added to :field — the pages are added after the attached ones'),
], JSON_UNESCAPED_UNICODE) !!};</script>
<script src="{{ asset('js/attach-ui.js') }}?v={{ @filemtime(public_path('js/attach-ui.js')) }}" defer></script>
