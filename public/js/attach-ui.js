/*
 * Attach UI (2026-11-28) — one way of attaching files across the program:
 *
 *  1. Attach boxes  <div data-attach-box data-upload-url=… data-field="files[]" data-extra='{…}'>
 *     Thumbnails of what is attached; add by "choose", drag & drop, or click
 *     the box and press Ctrl+V (a screenshot / copied file). Every file is
 *     sent in its own request (with a progress bar), so many slips never
 *     exceed what one request can carry, and one failed file does not lose
 *     the others (it can be sent again). Remove = a small, quiet button that
 *     always asks first.
 *
 *  2. Ctrl+V / drop for EVERY file field — attachment cards of employees and
 *     employers and any plain file input: click the card / field, press
 *     Ctrl+V (or drop files on it) and the files go into that field exactly
 *     as if they were chosen (scanner, "new file" notice … all as usual).
 *
 *  3. Previews — [data-pdf-thumb="url"] draws the first page of a PDF (pdf.js,
 *     loaded by the document scanner) when it scrolls into view;
 *     [data-att-view] in a [data-att-gallery] opens a viewer with
 *     previous / next through the files of that box.
 *
 * Texts: window.AttachUIText (layout).
 */
(function () {
    'use strict';
    const T = Object.assign({
        uploading: 'Uploading…', failed: 'Not uploaded', retry: 'Try again', dismiss: 'Dismiss',
        removeTitle: 'Remove this file?', removeText: 'The file :name is removed from here.', remove: 'Remove',
        tooBig: ':name is :size — larger than :max, it cannot be uploaded.',
        notReady: 'The picture was empty or could not be read (:n) — wait a moment and press Ctrl+V again, or attach the file.', pasted: ':n file(s) added to :field',
        armed: 'Ctrl+V to paste a file here', open: 'Open in a new tab', close: 'Close', of: 'of',
        error: 'Could not upload the file.', removeFailed: 'Could not remove the file.',
        pages: ':n pages', download: 'Download', removeThis: 'Remove this file', added: ':n file(s) added to :field — the pages are added after the attached ones',
    }, window.AttachUIText || {});
    const fill = (s, m) => Object.keys(m).reduce((t, k) => t.split(':' + k).join(m[k]), s);
    const mb = b => (b / 1048576).toFixed(b >= 10485760 ? 0 : 1) + ' MB';
    const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    /** A pasted screenshot is called "image.png" — give it a name that says when. */
    function nameFile(f) {
        if (!/^image\.(png|jpe?g|gif|webp)$/i.test(f.name)) return f;
        const d = new Date(), p = n => String(n).padStart(2, '0');
        const name = 'pasted-' + d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds()) + '.' + f.name.split('.').pop();
        try { return new File([f], name, { type: f.type, lastModified: f.lastModified }); } catch (e) { return f; }
    }
    function filesOf(dt) {
        if (!dt) return [];
        let files = Array.from(dt.files || []);
        if (!files.length && dt.items) {
            files = Array.from(dt.items).filter(i => i.kind === 'file').map(i => i.getAsFile()).filter(Boolean);
        }
        return files.map(nameFile);
    }
    /**
     * A picture from the clipboard / a drop is checked before it is sent (2026-12-23):
     * Windows screen clipping (Print Screen → crop → Ctrl+V) can hand over an EMPTY
     * picture when pasted before the clip is ready — the server then refused it
     * ("must be a file of type … png"). Empty or unreadable → not sent, a clear
     * message instead; a readable picture in a kind the server does not take
     * (bmp, tiff …) is turned into PNG.
     */
    function checkImage(f) {
        if (!/^image\//i.test(f.type || '')) return Promise.resolve({ file: f, ok: true });
        if (!f.size) return Promise.resolve({ file: f, ok: false });
        if (!window.createImageBitmap) return Promise.resolve({ file: f, ok: true });
        const usual = /^image\/(png|jpe?g|webp|gif)$/i.test(f.type);
        return createImageBitmap(f).then(bmp => {
            const w = bmp.width;   // read before close(): a closed bitmap reports 0
            if (usual || !w) { if (bmp.close) bmp.close(); return { file: f, ok: w > 0 }; }
            const c = document.createElement('canvas');
            c.width = bmp.width; c.height = bmp.height;
            c.getContext('2d').drawImage(bmp, 0, 0);
            if (bmp.close) bmp.close();
            return new Promise(res => c.toBlob(b => res(b
                ? { file: new File([b], f.name.replace(/\.[^.]+$/, '') + '.png', { type: 'image/png' }), ok: true }
                : { file: f, ok: false }), 'image/png'));
        }).catch(() => ({ file: f, ok: false }));
    }
    function prepFiles(files) {
        return Promise.all(files.map(checkImage)).then(rs => {
            const bad = rs.filter(r => !r.ok).length;
            if (bad) {
                const msg = fill(T.notReady, { n: bad });
                if (window.appAlert) appAlert(msg, { icon: 'warning' }); else alert(msg);
            }
            return rs.filter(r => r.ok).map(r => r.file);
        });
    }
    function accepts(accept, f) {
        if (!accept) return true;
        return accept.split(',').map(s => s.trim().toLowerCase()).some(a => {
            if (!a) return false;
            if (a.startsWith('.')) return f.name.toLowerCase().endsWith(a);
            if (a.endsWith('/*')) return (f.type || '').toLowerCase().startsWith(a.slice(0, -1));
            return (f.type || '').toLowerCase() === a;
        });
    }
    function tooBig(f) {
        const L = window.UploadLimits || {};
        if (L.file && f.size > L.file) {
            const msg = fill(T.tooBig, { name: f.name, size: mb(f.size), max: mb(L.file) });
            if (window.appAlert) appAlert(msg, { icon: 'warning' }); else alert(msg);
            return true;
        }
        return false;
    }
    const isPdfName = n => /\.pdf($|\?)/i.test(n || '');

    // ── 3. previews ──────────────────────────────────────────────────────────
    // Page pictures of attached files (pdf.js, loaded by the document scanner),
    // rendered once and kept: a strip of pages on each attachment
    // ([data-att-pages]), a magnified copy on hover ("mega", ~3× — gone when
    // the mouse leaves), every page of a long file fanned out above the strip,
    // and the viewer (no new tab) on click.
    const HOVER = window.matchMedia ? window.matchMedia('(hover: hover) and (pointer: fine)').matches : true;
    const WORKER = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    const pdfReady = () => {
        if (typeof window.pdfjsLib === 'undefined') return false;
        try { if (!pdfjsLib.GlobalWorkerOptions.workerSrc) pdfjsLib.GlobalWorkerOptions.workerSrc = WORKER; } catch (e) { /* ignore */ }
        return true;
    };
    const waitPdf = () => new Promise(res => { const tick = () => (pdfReady() ? res() : setTimeout(tick, 400)); tick(); });
    // "//storage/…" (APP_URL ending in "/") would be read as a host named
    // "storage" — keep such links on this site
    const fixUrl = u => (typeof u === 'string' && /^\/\/+(storage|files|private)\//.test(u) ? u.replace(/^\/+/, '/') : u);
    window.attFixUrl = fixUrl;
    const docs = new Map();      // url → Promise<PDFDocumentProxy>
    function getDoc(url) {
        url = fixUrl(url);
        if (!docs.has(url)) {
            const p = waitPdf().then(() => pdfjsLib.getDocument({ url: url, withCredentials: true }).promise);
            p.catch(() => docs.delete(url));
            docs.set(url, p);
            if (docs.size > 40) { // keep memory in check: forget the oldest
                const k = docs.keys().next().value;
                const old = docs.get(k);
                docs.delete(k);
                old.then(d => d.destroy()).catch(() => {});
            }
        }
        return docs.get(url);
    }
    const images = new Map();    // "url#page@width" → Promise<dataURL>
    const queue = [];
    let busy = 0;
    function pump() {
        while (busy < 2 && queue.length) {
            const job = queue.shift();
            busy++;
            job().catch(() => {}).finally(() => { busy--; pump(); });
        }
    }
    function pageImage(url, n, width) {
        const w = Math.min(1600, Math.ceil(width / 60) * 60);
        const key = url + '#' + n + '@' + w;
        if (!images.has(key)) {
            const p = new Promise((res, rej) => {
                queue.push(() => getDoc(url).then(doc => doc.getPage(n)).then(page => {
                    const vp = page.getViewport({ scale: w / page.getViewport({ scale: 1 }).width });
                    const c = document.createElement('canvas');
                    c.width = Math.round(vp.width);
                    c.height = Math.round(vp.height);
                    return page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise.then(() => {
                        res(c.toDataURL('image/jpeg', 0.86));
                        c.width = c.height = 0;
                    });
                }).catch(rej));
                pump();
            });
            p.catch(() => images.delete(key));
            images.set(key, p);
        }
        return images.get(key);
    }
    const DPR = Math.min(2, window.devicePixelRatio || 1);

    // Small single thumbnails ([data-pdf-thumb]: attach boxes, expense thumbnails) — first page.
    function drawPdfThumb(el) {
        if (el.dataset.thumbDone) return;
        el.dataset.thumbDone = '1';
        const url = el.dataset.pdfThumb;
        pageImage(url, 1, Math.max(el.clientWidth, 90) * DPR).then(src => {
            el.querySelectorAll('.att-pdf-canvas').forEach(x => x.remove());
            const img = document.createElement('img');
            img.className = 'att-pdf-canvas';
            img.src = src;
            img.alt = '';
            el.prepend(img);
            el.classList.add('has-thumb');
            return getDoc(url).then(doc => {
                if (doc.numPages > 1 && !el.querySelector('.att-pages')) {
                    const b = document.createElement('span');
                    b.className = 'att-pages';
                    b.textContent = doc.numPages + ' p';
                    el.appendChild(b);
                }
            });
        }).catch(() => { /* keep the PDF icon */ });
    }

    // Page strips: as many pages as the width allows; a longer file ends with "+N".
    const TW = 56, GAP = 6;
    function pageBtn(url, n, name, total, more) {
        return '<button type="button" class="atp-page" data-att-view="' + esc(url) + '" data-att-page="' + n + '" data-att-name="' + esc(name) + '" data-att-image="0"' +
            ' data-att-total="' + total + '" title="' + esc(name) + (total > 1 ? ' — ' + n + '/' + total : '') + '">' +
            '<span class="atp-img"><i class="bi bi-file-earmark-pdf"></i></span>' +
            (total > 1 ? '<span class="atp-no">' + n + '</span>' : '') +
            (more ? '<span class="atp-more">+' + more + '</span>' : '') + '</button>';
    }
    function fillPages(root, url) {
        root.querySelectorAll('.atp-page').forEach(b => {
            if (b.dataset.filled) return;
            b.dataset.filled = '1';
            pageImage(url, +b.dataset.attPage, TW * DPR * 1.6).then(src => {
                const box = b.querySelector('.atp-img');
                box.innerHTML = '<img src="' + src + '" alt="">';
            }).catch(() => { b.dataset.filled = ''; });
        });
    }
    function layoutStrip(strip) {
        const url = fixUrl(strip.dataset.attPages), kind = strip.dataset.attKind, name = strip.dataset.attName || '';
        if (!url || strip.clientWidth === 0) return;
        if (kind === 'image') {
            if (!strip.dataset.sig) {
                strip.dataset.sig = 'img';
                strip.innerHTML = '<button type="button" class="atp-page is-image" data-att-view="' + esc(url) + '" data-att-name="' + esc(name) + '" data-att-image="1" title="' + esc(name) + '">' +
                    '<span class="atp-img"><img src="' + esc(url) + '" alt="" loading="lazy"></span></button>';
            }
            return;
        }
        if (kind !== 'pdf') {
            if (!strip.dataset.sig) {
                strip.dataset.sig = 'file';
                strip.innerHTML = '<button type="button" class="atp-page" data-att-view="' + esc(url) + '" data-att-name="' + esc(name) + '" data-att-image="0" title="' + esc(name) + '"><span class="atp-img"><i class="bi bi-file-earmark-text"></i></span></button>';
            }
            return;
        }
        getDoc(url).then(doc => {
            const total = doc.numPages;
            const fit = Math.max(1, Math.floor((strip.clientWidth + GAP) / (TW + GAP)));
            const show = Math.min(total, fit);
            const sig = show + '/' + total;
            if (strip.dataset.sig === sig) return;
            strip.dataset.sig = sig;
            strip.dataset.pages = total;
            let html = '';
            for (let n = 1; n <= show; n++) html += pageBtn(url, n, name, total, total > show && n === show ? total - show : 0);
            strip.innerHTML = html;
            strip.classList.toggle('has-more', total > show);
            const count = (strip.closest('.att-preview, .pv-file') || strip.parentElement).querySelector('[data-att-pagecount]');
            if (count) { count.textContent = fill(T.pages, { n: total }); count.hidden = false; }
            fillPages(strip, url);
        }).catch(() => {
            // try again a little later (slow server / file just saved), twice at most
            const tries = +(strip.dataset.tries || 0);
            if (tries < 2) {
                strip.dataset.tries = tries + 1;
                setTimeout(() => { if (strip.dataset.sig === 'err') strip.dataset.sig = ''; layoutStrip(strip); }, 2500 * (tries + 1));
            }
            if (strip.dataset.sig === 'err') return;
            strip.dataset.sig = 'err';
            strip.innerHTML = '<button type="button" class="atp-page" data-att-view="' + esc(url) + '" data-att-name="' + esc(name) + '" data-att-image="0" title="' + esc(name) + '"><span class="atp-img"><i class="bi bi-file-earmark-pdf"></i></span></button>';
        });
    }
    const ro = 'ResizeObserver' in window ? new ResizeObserver(entries => entries.forEach(e => layoutStrip(e.target))) : null;
    const io = 'IntersectionObserver' in window ? new IntersectionObserver(entries => {
        entries.forEach(e => {
            if (!e.isIntersecting) return;
            io.unobserve(e.target);
            if (e.target.hasAttribute('data-att-pages')) { layoutStrip(e.target); if (ro) ro.observe(e.target); } else drawPdfThumb(e.target);
        });
    }, { rootMargin: '300px' }) : null;
    function scanThumbs(root) {
        (root || document).querySelectorAll('[data-pdf-thumb]:not([data-thumb-done]), [data-att-pages]:not([data-strip-seen])').forEach(el => {
            if (el.hasAttribute('data-att-pages')) el.dataset.stripSeen = '1'; else if (!io) { drawPdfThumb(el); return; }
            if (io) io.observe(el); else { layoutStrip(el); if (ro) ro.observe(el); }
        });
    }

    // Mega: a bigger copy of the picture under the mouse (about 6×, never full screen).
    let mega = null, megaFor = null, megaTimer = null;
    function megaEl() {
        if (!mega) {
            mega = document.createElement('div');
            mega.className = 'att-mega';
            mega.innerHTML = '<img alt=""><span class="att-mega-cap"></span>';
            document.body.appendChild(mega);
        }
        return mega;
    }
    function placeMega(el) {
        const m = megaEl(), img = m.querySelector('img');
        const r = el.getBoundingClientRect();
        const vw = window.innerWidth, vh = window.innerHeight, pad = 8;
        const ratio = img.naturalWidth ? img.naturalHeight / img.naturalWidth : 1.414;
        // about 6× the small picture (2× the first version, 2026-11-28) — big enough
        // to read the document without opening it, never more than the screen
        let w = Math.max(r.width * 6, 460);
        let h = w * ratio;
        const maxH = vh * 0.9, maxW = vw * 0.7;
        if (h > maxH) { h = maxH; w = h / ratio; }
        if (w > maxW) { w = maxW; h = w * ratio; }
        img.style.width = Math.round(w) + 'px';
        img.style.height = Math.round(h) + 'px';
        const total = h + 22;
        let left, top;
        const fanBox = el.closest('.att-fan');
        if (fanBox) { // from the fan-out: above it, else below it
            const fr = fanBox.getBoundingClientRect();
            left = r.left + r.width / 2 - w / 2;
            top = fr.top - total - 6 >= pad ? fr.top - total - 6 : fr.bottom + 6;
        } else if (el.closest('[data-att-pages].has-more')) { // the fan-out is above: below the strip
            left = r.left + r.width / 2 - w / 2;
            top = r.bottom + 6;
        } else if (el.classList.contains('atb-tile')) { // beside the tile, never on it: its remove button stays in sight (2026-11-28)
            left = r.right + 10 + w <= vw - pad ? r.right + 10 : (r.left - 10 - w >= pad ? r.left - 10 - w : r.left + r.width / 2 - w / 2);
            top = r.top + r.height / 2 - total / 2;
        } else { // grows out of the picture itself
            left = r.left + r.width / 2 - w / 2;
            top = r.top + r.height / 2 - total / 2;
        }
        left = Math.max(pad, Math.min(left, vw - w - pad));
        top = Math.max(pad, Math.min(top, vh - total - pad));
        m.style.left = Math.round(left) + 'px';
        m.style.top = Math.round(top) + 'px';
    }
    function showMega(el) {
        const m = megaEl(), img = m.querySelector('img');
        megaFor = el;
        const n = +el.dataset.attPage || 1, total = +el.dataset.attTotal || 0;
        m.querySelector('.att-mega-cap').textContent = (el.dataset.attName || '') + (total > 1 ? ' — ' + n + '/' + total : '');
        const own = el.querySelector('img');
        const isImg = el.dataset.attImage === '1' || (!isPdfName(el.dataset.attView) && /\.(png|jpe?g|gif|webp|bmp)($|\?)/i.test(el.dataset.attView || ''));
        img.onload = () => { if (megaFor === el) { m.classList.remove('loading'); placeMega(el); } };
        if (isImg) {
            img.src = (own && own.src) || fixUrl(el.dataset.attView);
        } else {
            if (own) img.src = own.src; // the small one at once, the sharp one when ready
            m.classList.add('loading');
            pageImage(el.dataset.attView, n, 1000 * DPR).then(src => { if (megaFor === el) img.src = src; }).catch(() => m.classList.remove('loading'));
        }
        placeMega(el);
        m.classList.add('show');
    }
    function hideMega() {
        megaFor = null;
        if (mega) mega.classList.remove('show', 'loading');
    }

    // Fan-out: every page of a long file, above its strip — point at one to magnify it.
    let fan = null, fanStrip = null, fanTimer = null;
    function openFan(strip) {
        if (fanStrip === strip && fan && fan.classList.contains('show')) return;
        if (!fan) {
            fan = document.createElement('div');
            fan.className = 'att-fan';
            document.body.appendChild(fan);
        }
        fanStrip = strip;
        const url = fixUrl(strip.dataset.attPages), name = strip.dataset.attName || '', total = +strip.dataset.pages || 0;
        let html = '';
        for (let n = 1; n <= total; n++) html += pageBtn(url, n, name, total, 0);
        fan.innerHTML = '<div class="att-fan-head">' + esc(name) + ' · ' + esc(fill(T.pages, { n: total })) + '</div><div class="att-fan-pages">' + html + '</div>';
        fan.classList.add('show');
        const r = strip.getBoundingClientRect();
        const vw = window.innerWidth, pad = 8;
        fan.style.maxWidth = Math.min(vw - 2 * pad, 8 * (TW + GAP) + 24) + 'px';
        const fr = fan.getBoundingClientRect();
        let left = Math.max(pad, Math.min(r.left, vw - fr.width - pad));
        let top = r.top - fr.height - 6;
        if (top < pad) top = r.bottom + 6;
        fan.style.left = Math.round(left) + 'px';
        fan.style.top = Math.round(top) + 'px';
        fillPages(fan, url);
    }
    function closeFan() {
        fanStrip = null;
        if (fan) fan.classList.remove('show');
    }
    if (HOVER) {
        document.addEventListener('mouseover', function (e) {
            const t = e.target;
            if (!t.closest) return;
            if (fan && fan.contains(t)) clearTimeout(fanTimer);
            if (t.closest('.atb-foot')) { clearTimeout(megaTimer); hideMega(); return; } // the bar with the remove button: no picture over it
            const el = t.closest('[data-att-view]');
            if (!el || el.closest('.att-viewer') || el.classList.contains('is-uploading')) return;
            clearTimeout(megaTimer);
            const strip = el.closest('[data-att-pages]');
            if (strip && strip.classList.contains('has-more')) { clearTimeout(fanTimer); openFan(strip); }
            if (megaFor === el) return;
            megaTimer = setTimeout(() => showMega(el), megaFor ? 0 : 120);
        });
        document.addEventListener('mouseout', function (e) {
            const t = e.target, to = e.relatedTarget;
            if (!t.closest) return;
            const el = t.closest('[data-att-view]');
            if (el && !(to && el.contains(to))) { clearTimeout(megaTimer); megaTimer = setTimeout(hideMega, 70); }
            if (fan && fan.classList.contains('show') && !(to && (fan.contains(to) || (fanStrip && fanStrip.contains(to))))) {
                if ((fanStrip && fanStrip.contains(t)) || fan.contains(t)) { clearTimeout(fanTimer); fanTimer = setTimeout(closeFan, 280); }
            }
        });
        window.addEventListener('scroll', () => { hideMega(); closeFan(); }, true);
    }

    // Viewer: previous / next through the files of one box / form / preview (no new tab).
    let viewer = null, vItems = [], vIndex = 0;
    function buildViewer() {
        viewer = document.createElement('div');
        viewer.className = 'att-viewer';
        viewer.innerHTML =
            '<div class="att-viewer-bar"><span class="att-viewer-name"></span><span class="att-viewer-count"></span>' +
            '<button type="button" class="att-viewer-btn att-viewer-del" hidden title="' + esc(T.removeThis) + '"><i class="bi bi-trash3"></i><span>' + esc(T.remove) + '</span></button>' +
            '<a class="att-viewer-btn att-viewer-download" download title="' + esc(T.download) + '"><i class="bi bi-download"></i></a>' +
            '<a class="att-viewer-btn att-viewer-open" target="_blank" rel="noopener" title="' + esc(T.open) + '"><i class="bi bi-box-arrow-up-right"></i></a>' +
            '<button type="button" class="att-viewer-btn att-viewer-close" title="' + esc(T.close) + '"><i class="bi bi-x-lg"></i></button></div>' +
            '<div class="att-viewer-body"></div>' +
            '<button type="button" class="att-viewer-nav prev"><i class="bi bi-chevron-left"></i></button>' +
            '<button type="button" class="att-viewer-nav next"><i class="bi bi-chevron-right"></i></button>';
        document.body.appendChild(viewer);
        viewer.querySelector('.att-viewer-close').onclick = closeViewer;
        viewer.querySelector('.att-viewer-del').onclick = () => {
            const it = vItems[vIndex];
            if (!it || !it.tile || !it.tile.isConnected) return;
            closeViewer(); // the question comes up on the page itself
            removeTile(it.tile);
        };
        viewer.querySelector('.prev').onclick = () => showItem(vIndex - 1);
        viewer.querySelector('.next').onclick = () => showItem(vIndex + 1);
        viewer.addEventListener('click', e => { if (e.target === viewer || e.target.classList.contains('att-viewer-body')) closeViewer(); });
        document.addEventListener('keydown', e => {
            if (!viewer.classList.contains('show')) return;
            if (e.key === 'Escape') { e.stopPropagation(); closeViewer(); }
            if (e.key === 'ArrowLeft') showItem(vIndex - 1);
            if (e.key === 'ArrowRight') showItem(vIndex + 1);
        }, true);
    }
    function showItem(i, page) {
        if (!vItems.length) return;
        vIndex = (i + vItems.length) % vItems.length;
        const it = vItems[vIndex];
        const body = viewer.querySelector('.att-viewer-body');
        body.innerHTML = it.image
            ? '<img src="' + esc(it.url) + '" alt="">'
            : '<iframe src="' + esc(it.url) + (page > 1 ? '#page=' + page : '') + '" title="' + esc(it.name) + '"></iframe>';
        viewer.querySelector('.att-viewer-name').textContent = it.name || '';
        viewer.querySelector('.att-viewer-count').textContent = vItems.length > 1 ? (vIndex + 1) + ' ' + T.of + ' ' + vItems.length : '';
        viewer.querySelector('.att-viewer-open').href = it.url;
        viewer.querySelector('.att-viewer-download').href = it.url;
        viewer.querySelectorAll('.att-viewer-nav').forEach(b => { b.hidden = vItems.length < 2; });
        viewer.querySelector('.att-viewer-del').hidden = !(it.tile && it.tile.isConnected && it.tile.querySelector('[data-att-del]'));
    }
    function closeViewer() {
        viewer.classList.remove('show');
        viewer.querySelector('.att-viewer-body').innerHTML = '';
        document.documentElement.classList.remove('att-viewer-open');
    }
    window.openAttachViewer = function (items, index, page) {
        if (!viewer) buildViewer();
        hideMega();
        closeFan();
        vItems = items.map(it => Object.assign({}, it, { url: fixUrl(it.url) }));
        viewer.classList.add('show');
        document.documentElement.classList.add('att-viewer-open');
        showItem(index || 0, page || 1);
    };
    // Employee photos on cards / profile headers: click = the picture in the viewer
    // (no new tab); right-click on it still copies / saves it (2026-11-28).
    const PLACEHOLDER = /placehold\.co|default-profile|ui-avatars/i;
    document.addEventListener('click', function (e) {
        const el = e.target.closest && e.target.closest('[data-photo-view], img.employee-photo-thumb');
        if (!el || el.closest('.att-viewer') || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        const img = el.tagName === 'IMG' ? el : el.querySelector('img');
        const url = (el.tagName === 'A' && el.getAttribute('href')) || (img && img.currentSrc) || (img && img.src);
        if (!url || PLACEHOLDER.test(url)) return;
        e.preventDefault();
        e.stopPropagation();
        let name = el.dataset.attName || (img && img.dataset.attName) || '';
        if (!name) {
            const card = el.closest('.card, .list-group-item, [class*="card"]');
            const title = card && card.querySelector('h5, h6, .fw-bold, strong');
            name = title ? title.textContent.trim().replace(/\s+/g, ' ').slice(0, 80) : '';
        }
        window.openAttachViewer([{ url: url.replace(/\?t=\d+$/, ''), name: name, image: true }], 0);
    }, true);
    document.addEventListener('click', function (e) {
        const t = e.target.closest && e.target.closest('[data-att-view]');
        if (!t || e.target.closest('[data-att-del]') || t.closest('.att-viewer')) return;
        e.preventDefault();
        e.stopPropagation();
        const from = fan && fan.contains(t) && fanStrip ? fanStrip : t;
        const gallery = from.closest('[data-att-gallery]') || from.closest('.pv-files') || from.closest('form') || from.closest('.att-grid') || from.parentElement;
        const seen = new Map();
        Array.from(gallery.querySelectorAll('[data-att-view]')).forEach(x => {
            const url = x.dataset.attView;
            if (seen.has(url)) return;
            seen.set(url, { url: url, name: x.dataset.attName || '', image: x.dataset.attImage === '1' || (!isPdfName(url) && /\.(png|jpe?g|gif|webp|bmp)($|\?)/i.test(url)), tile: x.classList.contains('atb-tile') ? x : null });
        });
        if (!seen.has(t.dataset.attView)) seen.set(t.dataset.attView, { url: t.dataset.attView, name: t.dataset.attName || '', image: t.dataset.attImage === '1' });
        const items = Array.from(seen.values());
        window.openAttachViewer(items, items.findIndex(x => x.url === t.dataset.attView), +t.dataset.attPage || 1);
    }, true);

    // ── 1. attach boxes ─────────────────────────────────────────────────────
    function tileHtml(f, canDelete) {
        const img = !!f.is_image;
        return '<div class="atb-tile" data-att-view="' + esc(f.url) + '" data-att-name="' + esc(f.name) + '" data-att-image="' + (img ? 1 : 0) + '" data-file-id="' + esc(f.id) + '" title="' + esc(f.name) + '" tabindex="0">' +
            (img ? '<img src="' + esc(f.url) + '" alt="" loading="lazy">'
                 : '<div class="atb-doc" data-pdf-thumb="' + esc(f.url) + '"><i class="bi bi-file-earmark-pdf"></i></div>') +
            '<div class="atb-foot"><span class="atb-name">' + esc(f.name) + '</span>' +
            (canDelete && f.delete_url ? '<button type="button" class="atb-del" data-att-del="' + esc(f.delete_url) + '" title="' + esc(T.remove) + '" aria-label="' + esc(T.remove) + '"><i class="bi bi-trash3"></i></button>' : '') +
            '</div></div>';
    }
    function refreshBox(box) {
        const n = box.querySelectorAll('.atb-tile[data-file-id]').length;
        box.classList.toggle('is-empty', n === 0);
        const wrap = box.closest('[data-attach-wrap]') || box;
        wrap.querySelectorAll('[data-attach-count]').forEach(el => {
            el.textContent = n || el.dataset.emptyText || '0';
            el.classList.toggle('bg-success', n > 0);
            el.classList.toggle('bg-warning', n === 0);
            el.classList.toggle('text-dark', n === 0);
        });
        wrap.classList.toggle('atb-has-files', n > 0);
        box.dispatchEvent(new CustomEvent('attach-box:changed', { bubbles: true, detail: { count: n } }));
    }
    function upload(box, file) {
        const grid = box.querySelector('.atb-grid');
        const add = grid.querySelector('.atb-add');
        const tile = document.createElement('div');
        tile.className = 'atb-tile is-uploading';
        tile.title = file.name;
        tile.innerHTML = '<div class="atb-doc"><i class="bi bi-cloud-arrow-up"></i></div><div class="atb-foot"><span class="atb-name">' + esc(file.name) + '</span></div>' +
            '<div class="atb-progress"><div></div></div><span class="atb-state">' + esc(T.uploading) + '</span>';
        if (file.type.startsWith('image/')) {
            const u = URL.createObjectURL(file);
            tile.querySelector('.atb-doc').outerHTML = '<img src="' + u + '" alt="">';
        }
        grid.insertBefore(tile, add);

        const fd = new FormData();
        fd.append(box.dataset.field || 'files[]', file);
        try { const extra = JSON.parse(box.dataset.extra || '{}'); Object.keys(extra).forEach(k => fd.append(k, extra[k])); } catch (e) { /* none */ }
        const xhr = new XMLHttpRequest();
        xhr.open('POST', box.dataset.uploadUrl);
        xhr.setRequestHeader('X-CSRF-TOKEN', csrf());
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.onprogress = e => { if (e.lengthComputable) tile.querySelector('.atb-progress > div').style.width = Math.round(e.loaded / e.total * 100) + '%'; };
        const fail = msg => {
            tile.classList.remove('is-uploading');
            tile.classList.add('is-failed');
            tile.querySelector('.atb-state').innerHTML = esc(T.failed) +
                ' <button type="button" class="btn btn-link btn-sm p-0 atb-retry">' + esc(T.retry) + '</button> · <button type="button" class="btn btn-link btn-sm p-0 atb-dismiss">' + esc(T.dismiss) + '</button>';
            tile.title = msg || T.error;
            tile.querySelector('.atb-retry').onclick = () => { tile.remove(); upload(box, file); };
            tile.querySelector('.atb-dismiss').onclick = () => tile.remove();
        };
        xhr.onload = () => {
            let data = null;
            try { data = JSON.parse(xhr.responseText); } catch (e) { /* not json */ }
            if (xhr.status >= 200 && xhr.status < 300 && data && data.files && data.files.length) {
                const holder = document.createElement('div');
                holder.innerHTML = data.files.map(f => tileHtml(f, box.dataset.canDelete === '1')).join('');
                Array.from(holder.children).forEach(c => grid.insertBefore(c, tile));
                tile.remove();
                scanThumbs(box);
                refreshBox(box);
            } else {
                let msg = (data && (data.message || (data.errors && Object.values(data.errors).flat().join(' ')))) || T.error;
                if (xhr.status === 413) msg = fill(T.tooBig, { name: file.name, size: mb(file.size), max: '—' });
                fail(msg);
                if (window.appToast) appToast(file.name + ': ' + msg, 'error');
            }
        };
        xhr.onerror = () => fail(T.error);
        xhr.send(fd);
    }
    function addFiles(box, files) {
        prepFiles(files).then(ok => sendFiles(box, ok));
    }
    function sendFiles(box, files) {
        files = files.filter(f => accepts(box.dataset.accept, f) && !tooBig(f));
        // one at a time keeps the server and a slow connection happy
        let chain = Promise.resolve();
        files.forEach(f => { chain = chain.then(() => new Promise(res => { upload(box, f); setTimeout(res, 150); })); });
    }
    function initBox(box) {
        if (box.dataset.atbReady) return;
        box.dataset.atbReady = '1';
        const input = box.querySelector('.atb-add input[type=file]');
        if (input) input.addEventListener('change', () => { addFiles(box, Array.from(input.files || []).map(nameFile)); input.value = ''; });
        box.addEventListener('paste', e => {
            const files = filesOf(e.clipboardData);
            if (!files.length) return;
            e.preventDefault();
            e.stopPropagation();
            addFiles(box, files);
        });
        box.addEventListener('dragover', e => { e.preventDefault(); box.classList.add('is-drag'); });
        box.addEventListener('dragleave', e => { if (!box.contains(e.relatedTarget)) box.classList.remove('is-drag'); });
        box.addEventListener('drop', e => { e.preventDefault(); e.stopPropagation(); box.classList.remove('is-drag'); addFiles(box, filesOf(e.dataTransfer)); });
        box.addEventListener('click', e => { if (!e.target.closest('.atb-tile, .atb-add, a, button, input')) box.focus(); });
        refreshBox(box);
    }
    // Remove: quiet button, always asks first.
    document.addEventListener('click', function (e) {
        const b = e.target.closest && e.target.closest('[data-att-del]');
        if (!b) return;
        e.preventDefault();
        e.stopPropagation();
        removeTile(b.closest('.atb-tile') || b, b);
    });
    function removeTile(tile, b) {
        b = b || tile.querySelector('[data-att-del]');
        if (!b || tile.classList.contains('is-removing')) return;
        hideMega();
        const box = b.closest('[data-attach-box]');
        const name = tile.dataset.attName || '';
        const ask = window.appConfirm ? appConfirm(fill(T.removeText, { name: '"' + name + '"' }), { danger: true, title: T.removeTitle, confirmText: T.remove }) : Promise.resolve(confirm(T.removeTitle));
        ask.then(ok => {
            if (!ok) return;
            tile.classList.add('is-removing');
            fetch(b.dataset.attDel, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(() => { tile.remove(); if (box) refreshBox(box); })
                .catch(() => { tile.classList.remove('is-removing'); if (window.appToast) appToast(T.removeFailed, 'error'); });
        });
    }

    // ── 2. Ctrl+V / drop for every file field ────────────────────────────────
    let armed = null; // { input, zone }
    const ZONE = '[data-att-card], .input-group, .form-group, .mb-3, .mb-2, td, [class*="col-"]';
    const OWN = '[data-attach-box], .xp-drop, [data-no-global-paste]';
    function zoneFor(el) {
        if (!el || !el.closest || el.closest(OWN)) return null;
        if (el.matches && el.matches('input[type=file]')) return { input: el, zone: el.closest('[data-att-card]') || el.parentElement };
        let z = el.closest(ZONE);
        for (let i = 0; z && i < 4; i++, z = z.parentElement && z.parentElement.closest(ZONE)) {
            const inputs = Array.from(z.querySelectorAll('input[type=file]')).filter(x => !x.disabled && !x.closest(OWN));
            if (inputs.length === 1) return { input: inputs[0], zone: z.matches('[data-att-card]') ? z : (inputs[0].closest('[data-att-card]') || z) };
            if (inputs.length > 1) return null;
        }
        return null;
    }
    function disarm() {
        if (armed && armed.zone) armed.zone.classList.remove('att-armed');
        armed = null;
    }
    document.addEventListener('pointerdown', function (e) {
        const z = zoneFor(e.target);
        if (armed && (!z || z.input !== armed.input)) disarm();
        if (z) { armed = z; z.zone.classList.add('att-armed'); z.zone.setAttribute('data-att-armed-hint', T.armed); }
    }, true);
    document.addEventListener('focusin', function (e) {
        if (e.target.matches && e.target.matches('input[type=file]') && !e.target.closest(OWN)) {
            const z = zoneFor(e.target);
            if (z) { disarm(); armed = z; z.zone.classList.add('att-armed'); }
        }
    });
    let lastAdded = false;
    function putInto(input, files) {
        files = files.filter(f => accepts(input.getAttribute('accept'), f) && !tooBig(f));
        if (!files.length) return false;
        // A scanner slot that already holds a file (saved, or chosen and not saved yet):
        // ADD the new files after its pages instead of replacing it (2026-11-28) —
        // the document check window opens with the old pages + the new ones.
        const card = input.closest('[data-att-card], [data-att-existing]');
        const scanner = typeof window.interceptFileSelect === 'function' && /interceptFileSelect/.test(input.getAttribute('onchange') || '');
        if (scanner && input.id) {
            const pending = Array.from(input.files || []);
            const existing = !pending.length && card ? (card.dataset.attExisting || '') : '';
            if (pending.length || existing) {
                document.dispatchEvent(new CustomEvent('open-document-scanner', { detail: { inputId: input.id, files: pending.concat(files), initialUrl: existing || null } }));
                lastAdded = true;
                return files.length;
            }
        }
        lastAdded = false;
        const dt = new DataTransfer();
        if (input.multiple) {
            Array.from(input.files || []).forEach(f => dt.items.add(f));
            files.forEach(f => dt.items.add(f));
        } else {
            dt.items.add(files[0]);
        }
        input.files = dt.files;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        return files.length;
    }
    document.addEventListener('paste', function (e) {
        if (e.defaultPrevented || !armed || !document.contains(armed.input) || armed.input.disabled) return;
        const t = e.target;
        // typing into a text field of the card (e.g. renaming) → normal paste
        if (t && t.matches && t.matches('input:not([type=file]), textarea, [contenteditable="true"]') && !(e.clipboardData && e.clipboardData.files && e.clipboardData.files.length)) return;
        const files = filesOf(e.clipboardData);
        if (!files.length) return;
        e.preventDefault();
        const target = armed;
        prepFiles(files).then(ok => {   // empty / unreadable clipboard picture → not put in (2026-12-23)
            if (!ok.length) return;
            const n = putInto(target.input, ok);
            if (n && window.appToast) {
                const lab = target.zone.querySelector('.att-title, label, .form-label');
                appToast(fill(lastAdded ? T.added : T.pasted, { n: n, field: lab ? lab.textContent.trim().replace(/\s+/g, ' ').slice(0, 60) : '' }), 'success');
            }
        });
    });
    document.addEventListener('dragover', function (e) {
        if (!e.dataTransfer || !Array.from(e.dataTransfer.types || []).includes('Files')) return;
        const z = zoneFor(e.target);
        document.querySelectorAll('.att-drag-over').forEach(x => { if (!z || x !== z.zone) x.classList.remove('att-drag-over'); });
        if (!z) return;
        e.preventDefault();
        z.zone.classList.add('att-drag-over');
    });
    document.addEventListener('drop', function (e) {
        document.querySelectorAll('.att-drag-over').forEach(x => x.classList.remove('att-drag-over'));
        if (e.defaultPrevented) return;
        const z = zoneFor(e.target);
        if (!z) return;
        const files = filesOf(e.dataTransfer);
        if (!files.length) return;
        e.preventDefault();
        prepFiles(files).then(ok => { if (ok.length) putInto(z.input, ok); });
    });

    function init(root) {
        (root || document).querySelectorAll('[data-attach-box]').forEach(initBox);
        scanThumbs(root);
    }
    window.AttachUI = { init: init, scanThumbs: scanThumbs };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => init()); else init();
    // content loaded later (modals, panels) — pick up new boxes and thumbnails
    if ('MutationObserver' in window) {
        let t = null;
        new MutationObserver(() => { clearTimeout(t); t = setTimeout(() => init(), 120); })
            .observe(document.documentElement, { childList: true, subtree: true });
    }
})();
