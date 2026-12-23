{{--
    Shared popup helpers — include AFTER sweetalert2 is loaded
    (layouts/app.blade.php, labor/layout.blade.php).

      appConfirm(message, { title, danger, confirmText, cancelText }) -> Promise<boolean>
      appAlert(message, { title, icon })                            -> Promise
      appToast(message, icon = 'success')
      appChoice(html, { title, choices: [{ value, label, hint }], value, confirmText, cancelText }) -> Promise<value|null>
        (pick one of several options — e.g. Advanced Export: one file per employer or one file grouped)

    Declarative confirm — replaces the old inline `return confirm('...')` handlers:
      <form data-confirm="Delete this?" data-confirm-danger> ... </form>
      <button type="submit" data-confirm="Issue this invoice?"> / <a data-confirm="...">

    window.alert() is routed to a themed popup too, so the old plain
    browser alert boxes across the app (and public/js) follow the brand.
    Everything falls back to the native browser dialog if SweetAlert2
    isn't available on the page.
--}}
@php
    // Built here, not inline in @json([...]) — Blade's @json can't parse a
    // multi-line array argument.
    $uiThemeLabels = [
        'ok' => __('OK'),
        'confirm' => __('Confirm'),
        'cancel' => __('Cancel'),
        'delete' => __('Delete'),
        'pleaseConfirm' => __('Please confirm'),
        'confirmDelete' => __('Confirm deletion'),
        'notice' => __('Notice'),
        'error' => __('Error'),
    ];
@endphp
<script>
(function () {
    if (window.appConfirm) return; // included once

    const T = @json($uiThemeLabels);
    const nativeAlert = window.alert.bind(window);
    const nativeConfirm = window.confirm.bind(window);
    const hasSwal = () => typeof window.Swal !== 'undefined' && typeof window.Swal.fire === 'function';

    window.appConfirm = function (message, opts) {
        opts = opts || {};
        if (!hasSwal()) return Promise.resolve(nativeConfirm(message));
        const danger = !!opts.danger;
        return Swal.fire({
            icon: danger ? 'warning' : 'question',
            title: opts.title || (danger ? T.confirmDelete : T.pleaseConfirm),
            text: message,
            showCancelButton: true,
            confirmButtonText: opts.confirmText || (danger ? T.delete : T.confirm),
            cancelButtonText: opts.cancelText || T.cancel,
            reverseButtons: true,
            focusCancel: danger,
            customClass: { popup: danger ? 'app-swal-danger' : '' },
        }).then(function (r) { return !!r.isConfirmed; });
    };

    window.appAlert = function (message, opts) {
        opts = opts || {};
        if (!hasSwal()) { nativeAlert(message); return Promise.resolve(); }
        const text = message == null ? '' : String(message);
        let icon = opts.icon;
        if (!icon) {
            icon = /error|fail|ผิดพลาด|ไม่สามารถ|cannot|can't|missing|not loaded|ไม่รองรับ|ล้มเหลว/i.test(text) ? 'error'
                : /success|saved|สำเร็จ|เรียบร้อย/i.test(text) ? 'success'
                : 'info';
        }
        return Swal.fire({
            icon: icon,
            title: opts.title || (icon === 'error' ? T.error : ''),
            text: text,
            confirmButtonText: T.ok,
        });
    };

    // A SweetAlert opened on top of a Bootstrap modal (e.g. "Rename team" in
    // Manage Team): Bootstrap's focus trap pulls focus back into the modal,
    // so the popup's input gets no cursor and typing lands in the modal's
    // own field instead. Focus moving into a SweetAlert is let through.
    if (!window.__swalFocusGuard) {
        window.__swalFocusGuard = true;
        document.addEventListener('focusin', function (e) {
            if (e.target && e.target.closest && e.target.closest('.swal2-container')) {
                e.stopImmediatePropagation();
            }
        }, true);
    }

    window.appChoice = function (html, opts) {
        opts = opts || {};
        const choices = opts.choices || [];
        if (!hasSwal()) return Promise.resolve(choices.length ? choices[0].value : null);
        const esc = v => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const picked = opts.value != null ? opts.value : (choices[0] && choices[0].value);
        const list = choices.map(function (c, i) {
            return '<label class="app-choice-item d-flex gap-2 align-items-start text-start p-2 mb-2 border rounded" style="cursor:pointer;">'
                + '<input class="form-check-input mt-1 flex-shrink-0" type="radio" name="app-choice" value="' + esc(c.value) + '"' + (c.value === picked ? ' checked' : '') + '>'
                + '<span><span class="fw-semibold d-block">' + esc(c.label) + '</span>'
                + (c.hint ? '<small class="text-muted">' + esc(c.hint) + '</small>' : '') + '</span></label>';
        }).join('');
        return Swal.fire({
            icon: 'question',
            title: opts.title || T.pleaseConfirm,
            html: (html || '') + '<div class="mt-3">' + list + '</div>',
            showCancelButton: true,
            confirmButtonText: opts.confirmText || T.confirm,
            cancelButtonText: opts.cancelText || T.cancel,
            reverseButtons: true,
            preConfirm: function () {
                const r = Swal.getPopup().querySelector('input[name="app-choice"]:checked');
                return r ? r.value : null;
            },
        }).then(function (r) { return r.isConfirmed ? r.value : null; });
    };

    window.appToast = function (message, icon) {
        if (!hasSwal()) { nativeAlert(message); return; }
        Swal.fire({
            // top-centre while a popup is open — top-right sat right on its close (×) button (2026-11-20)
            toast: true, position: document.querySelector('.modal.show') ? 'top' : 'top-end', icon: icon || 'success', title: message,
            showConfirmButton: false, timer: 2500, timerProgressBar: true,
        });
    };

    // Route legacy alert() calls to the themed popup (non-blocking — every
    // call site was checked: none depends on alert() pausing execution).
    window.alert = function (message) {
        if (!hasSwal()) return nativeAlert(message);
        window.appAlert(message);
    };

    function isDanger(el) {
        return el.hasAttribute('data-confirm-danger');
    }

    // <form data-confirm="..."> — ask before submitting.
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm')) return;
        if (form.dataset.confirmed === '1') { delete form.dataset.confirmed; return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        const submitter = e.submitter || null;
        window.appConfirm(form.getAttribute('data-confirm'), { danger: isDanger(form) }).then(function (ok) {
            if (!ok) return;
            form.dataset.confirmed = '1';
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
            } else {
                form.submit();
            }
        });
    }, true);

    // <form data-submit-once> — saving forms that create records (employees…): a second press while the
    // first save is still on its way is ignored, and the buttons show "saving" (2026-12-22, duplicate
    // employees from double clicks / slow internet). Runs after data-confirm / the duplicate check
    // (they cancel the first event and submit again). Buttons come back after 20 s or on Back.
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-submit-once') || e.defaultPrevented) return;
        if (form.dataset.submitting === '1') { e.preventDefault(); return; }
        form.dataset.submitting = '1';
        const buttons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'))
            .concat(form.id ? Array.from(document.querySelectorAll('button[type="submit"][form="' + form.id + '"]')) : []);
        // disable after this tick so the pressed button's own name/value is still sent
        setTimeout(function () {
            buttons.forEach(function (b) {
                b.dataset.submitOnceHtml = b.innerHTML;
                b.disabled = true;
                if (b.tagName === 'BUTTON') b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + (window.__savingLabel || '...');
            });
        }, 0);
        const reset = function () {
            delete form.dataset.submitting;
            buttons.forEach(function (b) { b.disabled = false; if (b.dataset.submitOnceHtml) { b.innerHTML = b.dataset.submitOnceHtml; delete b.dataset.submitOnceHtml; } });
        };
        setTimeout(reset, 20000);
        window.addEventListener('pageshow', function (ev) { if (ev.persisted) reset(); }, { once: true });
    });
    window.__savingLabel = {!! json_encode(__('Saving…')) !!};

    // <button|a data-confirm="..."> — ask before the click goes through
    // (keeps the clicked submit button's name/value, e.g. action_issue=1).
    document.addEventListener('click', function (e) {
        const el = e.target.closest('button[data-confirm], a[data-confirm], input[type="submit"][data-confirm]');
        if (!el) return;
        if (el.dataset.confirmed === '1') { delete el.dataset.confirmed; return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        window.appConfirm(el.getAttribute('data-confirm'), { danger: isDanger(el) }).then(function (ok) {
            if (!ok) return;
            el.dataset.confirmed = '1';
            // The button itself was confirmed — don't ask again for its form.
            if (el.form && el.form.hasAttribute('data-confirm')) el.form.dataset.confirmed = '1';
            el.click();
        });
    }, true);
})();

// Keep the place across a reload (2026-12-23 owner: work must flow — after saving one
// person the screen must not jump back to the top). Prefer updating the page in place;
// where a reload is really needed, call appReloadKeepPlace(): the page comes back at the
// same scroll position (same person on screen).
(function () {
    const KEY = 'pw-keep-place';
    window.appReloadKeepPlace = function () {
        try { sessionStorage.setItem(KEY, JSON.stringify({ path: location.pathname + location.search, y: window.scrollY, t: Date.now() })); } catch (e) { /* private mode */ }
        location.reload();
    };
    let saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); } catch (e) { saved = null; }
    if (saved && saved.path === location.pathname + location.search && Date.now() - saved.t < 60000) {
        const go = () => window.scrollTo(0, saved.y);
        if (document.readyState === 'complete') go(); else window.addEventListener('load', () => { go(); setTimeout(go, 300); });
    }
})();
</script>
