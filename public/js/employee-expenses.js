/*
 * Work expenses on job cards + expense claims (2026-11-27).
 * - .js-expense-btn on a card (x-expense-button) → that card's popup
 * - .js-expense-bulk / .js-expense-claim in a selection bar → bulk popup /
 *   claim popup for the ticked employees (window.getGlobalSelectedIds)
 * - the number on each card button is fetched in batches
 * Popup bodies come from the server (Blade) and use the Alpine components
 * below (expenseForm, expenseBulk, expenseClaim).
 */
(function () {
    if (window.__expensesLoaded) return;
    window.__expensesLoaded = true;
    const CFG = window.EXPENSE_CFG || { urls: {}, text: {} };
    const T = (k) => (CFG.text && CFG.text[k]) || k;

    const modalEl = () => document.getElementById('expenseModal');
    let lastCard = null;

    function toast(msg, icon) {
        if (typeof window.appToast === 'function') window.appToast(msg, icon || 'success');
    }
    function alertError(msg) {
        if (typeof window.appAlert === 'function') window.appAlert(msg, { icon: 'error' });
        else window.alert(msg);
    }
    function csrf() {
        return CFG.csrf || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    }
    async function errorText(res) {
        let data = {};
        try { data = await res.json(); } catch (e) { /* not json */ }
        if (data.errors) return Object.values(data.errors).flat().join('\n');
        return data.message || (T('error') + ' (HTTP ' + res.status + ')');
    }

    function show(title, html) {
        const el = modalEl();
        if (!el) return;
        el.querySelector('#expenseModalTitle').innerHTML = '<i class="bi bi-receipt-cutoff me-2 text-warning"></i>' + title;
        const body = el.querySelector('#expenseModalBody');
        if (window.Alpine && body.firstElementChild) { try { Alpine.destroyTree(body); } catch (e) { /* ignore */ } }
        body.innerHTML = html;
        if (window.Alpine) Alpine.initTree(body);
        // the popup is last in the page so it opens above other popups
        document.body.appendChild(el);
        // opened on top of another popup (e.g. the finance Payment History): pause
        // that one's focus trap, or nothing could be typed in this one (2026-11-28)
        const under = [...document.querySelectorAll('.modal.show')].filter(m => m !== el)
            .map(m => bootstrap.Modal.getInstance(m)).filter(i => i && i._focustrap);
        under.forEach(i => { try { i._focustrap.deactivate(); } catch (e) { /* ignore */ } });
        if (under.length) {
            el.addEventListener('hidden.bs.modal', () => {
                under.forEach(i => { try { if (i._isShown) i._focustrap.activate(); } catch (e) { /* ignore */ } });
                // Bootstrap removes body.modal-open when any popup closes — the one underneath is still open
                if (document.querySelector('.modal.show')) document.body.classList.add('modal-open');
            }, { once: true });
        }
        bootstrap.Modal.getOrCreateInstance(el).show();
    }
    function loading(title) {
        show(title, '<div class="text-center py-5"><div class="spinner-border text-warning"></div></div>');
    }

    async function postHtml(url, params) {
        const fd = new FormData();
        Object.entries(params).forEach(([k, v]) => (Array.isArray(v) ? v.forEach(x => fd.append(k + '[]', x)) : fd.append(k, v)));
        const res = await fetch(url, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(await errorText(res));
        return res.text();
    }

    // ── a card's popup ────────────────────────────────────────────────────
    async function openCard(btn) {
        lastCard = btn;
        loading(T('title'));
        try {
            const q = new URLSearchParams({ employee_id: btn.dataset.employeeId, context_type: btn.dataset.contextType, context_id: btn.dataset.contextId });
            const res = await fetch(CFG.urls.panel + '?' + q, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error(await errorText(res));
            show(T('title'), await res.text());
        } catch (e) {
            show(T('title'), '<div class="alert alert-danger">' + (e.message || T('loadError')) + '</div>');
        }
    }
    // something was saved / deleted: pages that list expenses (Expense Claims) refresh (2026-12-04)
    function changed() {
        window.__expensesChanged = true;
        document.dispatchEvent(new CustomEvent('expenses-changed'));
    }
    window.expenseReloadCard = function () {
        changed();
        if (lastCard && document.body.contains(lastCard)) openCard(lastCard);
        else if (modalEl()) bootstrap.Modal.getOrCreateInstance(modalEl()).hide();
        recount(true);
    };

    async function confirmDelete(text, title) {
        if (typeof window.appConfirm === 'function') {
            return window.appConfirm(text || T('deleteManyText'), { title: title || T('deleteManyTitle'), confirmText: T('delete'), cancelText: T('cancel'), danger: true });
        }
        return false;
    }
    /** Delete expenses (single or group members) — not on a claim yet (2026-12-04). */
    window.expenseDeleteMany = async function (ids, text) {
        ids = (ids || []).map(Number).filter(Boolean);
        if (!ids.length || !(await confirmDelete(text))) return null;
        const fd = new FormData();
        ids.forEach(id => fd.append('expense_ids[]', id));
        try {
            const data = await send(CFG.urls.destroyMany, fd);
            toast(data.message, data.locked && data.locked.length ? 'warning' : 'success');
            window.expenseReloadCard();
            return data;
        } catch (err) { alertError(err.message); return null; }
    };
    /** Delete a whole group (2026-12-04). */
    window.expenseDeleteGroup = async function (groupId, text) {
        if (!groupId || !(await confirmDelete(text))) return null;
        try {
            const data = await send(CFG.urls.destroyGroup.replace(':id', groupId), new FormData());
            toast(data.message, data.locked && data.locked.length ? 'warning' : 'success');
            window.expenseReloadCard();
            return data;
        } catch (err) { alertError(err.message); return null; }
    };

    // ── selection bar: bulk (shared channel) / claim ─────────────────────
    function selectedIds() {
        return (window.getGlobalSelectedIds ? window.getGlobalSelectedIds() : []).map(String);
    }
    async function openBulk(link) {
        const ids = selectedIds();
        if (!ids.length) { alertError(T('selectFirst')); return; }
        lastCard = null; // opened from the selection bar, not from a card
        loading(T('bulkTitle'));
        try {
            show(T('bulkTitle'), await postHtml(CFG.urls.bulkForm, { menu: link.dataset.menu, tab: link.dataset.tab, employee_ids: ids }));
        } catch (e) {
            show(T('bulkTitle'), '<div class="alert alert-danger">' + e.message + '</div>');
        }
    }
    async function openClaim() {
        const ids = selectedIds();
        if (!ids.length) { alertError(T('selectFirst')); return; }
        lastCard = null;
        loading(T('claimTitle'));
        try {
            show(T('claimTitle'), await postHtml(CFG.urls.prepare, { employee_ids: ids }));
        } catch (e) {
            show(T('claimTitle'), '<div class="alert alert-danger">' + e.message + '</div>');
        }
    }

    document.addEventListener('click', function (e) {
        const card = e.target.closest('.js-expense-btn');
        if (card) { e.preventDefault(); openCard(card); return; }
        const bulk = e.target.closest('.js-expense-bulk');
        if (bulk) { e.preventDefault(); openBulk(bulk); return; }
        const claim = e.target.closest('.js-expense-claim');
        if (claim) { e.preventDefault(); openClaim(); return; }
        // the ticked employees' expenses on the Expense Claims page, ticked (2026-12-04)
        const go = e.target.closest('.js-expense-goto-claims');
        if (go) {
            e.preventDefault();
            const ids = selectedIds();
            if (!ids.length) { alertError(T('selectFirst')); return; }
            const url = new URL(go.dataset.url, window.location.origin);
            ids.slice(0, 300).forEach(id => url.searchParams.append('wemp[]', id));
            window.location.href = url.toString();
        }
    });

    // ── numbers on the card buttons (batched) ────────────────────────────
    let timer = null;
    function keyOf(b) { return b.dataset.contextType + ':' + b.dataset.contextId + ':' + b.dataset.employeeId; }
    function recount(all) {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const btns = [...document.querySelectorAll('.js-expense-btn' + (all ? '' : ':not([data-xp-counted])'))];
            if (!btns.length || !CFG.urls.counts) return;
            btns.forEach(b => b.setAttribute('data-xp-counted', '1'));
            const cards = btns.map(b => ({ employee_id: b.dataset.employeeId, context_type: b.dataset.contextType, context_id: b.dataset.contextId }));
            try {
                const res = await fetch(CFG.urls.counts, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ cards }),
                });
                if (!res.ok) return;
                const data = await res.json();
                const money = v => Number(v || 0).toLocaleString('th-TH', { minimumFractionDigits: 2 }) + ' ฿';
                const T = CFG.statusText || {};
                btns.forEach(b => {
                    const c = data[keyOf(b)] || { count: 0, open: 0, wait: 0, paid: 0 };
                    // where the money is, per card (2026-11-28) — also read by the filter
                    b.setAttribute('data-xp-has', c.count > 0 ? '1' : '0');
                    b.setAttribute('data-xp-open', c.open || 0);
                    b.setAttribute('data-xp-wait', c.wait || 0);
                    b.setAttribute('data-xp-paid', c.paid || 0);
                    const set = (sel, n, text) => { const el = b.querySelector(sel); if (!el) return; el.textContent = text; el.classList.toggle('d-none', !n); };
                    set('.xp-count', 0, '');
                    set('.xp-st-open', c.open, c.open);
                    set('.xp-st-wait', c.wait, c.wait);
                    set('.xp-st-paid', c.paid, '\u2713' + c.paid);
                    const allPaid = c.count > 0 && c.paid === c.count;
                    b.classList.toggle('btn-warning', c.open > 0);
                    b.classList.toggle('btn-outline-warning', !(c.open > 0) && !allPaid);
                    b.classList.toggle('xp-all-paid', allPaid);
                    b.title = c.count
                        ? [(T.title || 'Work expenses') + ': ' + c.count + ' \u00b7 ' + money(c.total),
                           (T.open || 'Not claimed yet') + ': ' + c.open + ' \u00b7 ' + money(c.open_total),
                           (T.wait || 'On a claim, not paid yet') + ': ' + c.wait + ' \u00b7 ' + money(c.wait_total),
                           (T.paid || 'Paid') + ': ' + c.paid + ' \u00b7 ' + money(c.paid_total)].join('\n')
                        : (T.title || 'Work expenses');
                });
            } catch (e) { /* the button still works without its number */ }
            applyFilter();
        }, 250);
    }

    // ── filter the cards: all / expenses recorded / none yet (2026-11-28) ──
    const FKEY = 'xpFilter';
    function filterMode() { try { return sessionStorage.getItem(FKEY) || 'all'; } catch (e) { return 'all'; } }
    // a card can match several: e.g. one paid + one not claimed → "open" and "partly" (2026-11-28)
    const TESTS = {
        all: () => true,
        has: x => x.has,
        none: x => !x.has,
        open: x => x.open > 0,
        wait: x => x.wait > 0,
        partly: x => x.paid > 0 && (x.open + x.wait) > 0,
        paid: x => x.has && x.paid > 0 && x.open + x.wait === 0,
    };
    function applyFilter() {
        let mode = filterMode();
        if (!TESTS[mode]) mode = 'all';
        const n = { has: 0, none: 0, open: 0, wait: 0, partly: 0, paid: 0 };
        document.querySelectorAll('.js-expense-btn[data-xp-has]').forEach(b => {
            const card = b.closest('.item-card-outer, .employee-card-outer');
            if (!card) return;
            const x = { has: b.getAttribute('data-xp-has') === '1', open: +b.getAttribute('data-xp-open') || 0, wait: +b.getAttribute('data-xp-wait') || 0, paid: +b.getAttribute('data-xp-paid') || 0 };
            Object.keys(n).forEach(k => { if (TESTS[k](x)) n[k]++; });
            card.classList.toggle('xp-filtered', !TESTS[mode](x));
        });
        Object.keys(n).forEach(k => document.querySelectorAll('.js-xp-n-' + k).forEach(el => { el.textContent = n[k]; }));
        document.querySelectorAll('.js-xp-filter').forEach(el => el.classList.toggle('active', el.dataset.xpFilter === mode));
    }
    document.addEventListener('click', function (e) {
        const f = e.target.closest('.js-xp-filter');
        if (!f) return;
        try { sessionStorage.setItem(FKEY, f.dataset.xpFilter); } catch (err) { /* ignore */ }
        applyFilter();
    });
    document.addEventListener('DOMContentLoaded', applyFilter);
    new MutationObserver(muts => {
        if (muts.some(m => [...m.addedNodes].some(n => n.nodeType === 1 && (n.matches?.('.js-expense-btn') || n.querySelector?.('.js-expense-btn'))))) recount(false);
    }).observe(document.documentElement, { childList: true, subtree: true });
    document.addEventListener('DOMContentLoaded', () => recount(false));
    recount(false);

    // ── shared bits for the forms ─────────────────────────────────────────
    function fileItem(file) {
        return { file, name: file.name, url: file.type.startsWith('image/') ? URL.createObjectURL(file) : null };
    }
    function money(n) {
        return Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    async function send(url, fd) {
        fd.append('_token', csrf());
        const res = await fetch(url, { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(await errorText(res));
        return res.json();
    }
    function cleanLines(lines) {
        return lines.filter(l => String(l.description || '').trim() !== '' && Number(l.amount) > 0);
    }

    /** One card: list + add / edit form. */
    window.expenseForm = function (init) {
        return {
            ctx: init.ctx,
            canRecord: !!init.canRecord,
            editingId: null,
            lines: [{ description: '', amount: '' }],
            note: '',
            channelMode: init.channels.length ? 'existing' : 'new',
            channelId: init.channels.length ? String(init.channels[0].id) : '',
            channels: init.channels,
            channel: { kind: 'qr', payee_name: '', bank_name: '', account_number: '', note: '' },
            channelFiles: [],
            evidence: [],
            existingFiles: [],
            removeFiles: [],
            saving: false,
            showForm: !init.hasExpenses,
            money,
            get total() { return cleanLines(this.lines).reduce((s, l) => s + Number(l.amount), 0); },
            addLine() { this.lines.push({ description: '', amount: '' }); },
            removeLine(i) { this.lines.splice(i, 1); if (!this.lines.length) this.addLine(); },
            addFiles(list, files) { [...files].forEach(f => this[list].push(fileItem(f))); },
            dropFiles(list, ev) { this.addFiles(list, ev.dataTransfer.files); },
            pasteFiles(list, ev) {
                const files = [...(ev.clipboardData?.items || [])].filter(i => i.kind === 'file').map(i => i.getAsFile()).filter(Boolean);
                if (files.length) { ev.preventDefault(); this.addFiles(list, files); }
            },
            dropFile(list, i) { this[list].splice(i, 1); },
            toggleRemove(id) {
                const i = this.removeFiles.indexOf(id);
                i === -1 ? this.removeFiles.push(id) : this.removeFiles.splice(i, 1);
            },
            startNew() {
                this.editingId = null;
                this.lines = [{ description: '', amount: '' }];
                this.note = '';
                this.channelMode = this.channels.length ? 'existing' : 'new';
                this.channelId = this.channels.length ? String(this.channels[0].id) : '';
                this.channelFiles = []; this.evidence = []; this.existingFiles = []; this.removeFiles = [];
                this.showForm = true;
                this.$nextTick(() => this.$refs.form?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            },
            startEdit(e) {
                this.editingId = e.id;
                this.lines = e.lines.map(l => ({ description: l.description, amount: l.amount }));
                this.note = e.note || '';
                this.channelMode = e.payment_channel_id ? 'keep' : 'none';
                this.channelFiles = []; this.evidence = []; this.removeFiles = [];
                this.existingFiles = e.files;
                this.showForm = true;
                this.$nextTick(() => this.$refs.form?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            },
            async save() {
                const lines = cleanLines(this.lines);
                if (!lines.length) { alertError(T('needLine')); return; }
                const fd = new FormData();
                if (!this.editingId) {
                    fd.append('employee_id', this.ctx.employee_id);
                    fd.append('context_type', this.ctx.type);
                    fd.append('context_id', this.ctx.id);
                }
                lines.forEach((l, i) => { fd.append(`lines[${i}][description]`, l.description.trim()); fd.append(`lines[${i}][amount]`, l.amount); });
                fd.append('note', this.note || '');
                fd.append('channel_mode', this.channelMode);
                if (this.channelMode === 'existing') fd.append('channel_id', this.channelId);
                if (this.channelMode === 'new') {
                    fd.append('channel_kind', this.channel.kind);
                    ['payee_name', 'bank_name', 'account_number'].forEach(k => fd.append(k, this.channel[k] || ''));
                    fd.append('channel_note', this.channel.note || '');
                    this.channelFiles.forEach(f => fd.append('channel_files[]', f.file, f.name));
                }
                this.evidence.forEach(f => fd.append('evidence[]', f.file, f.name));
                this.removeFiles.forEach(id => fd.append('remove_files[]', id));
                this.saving = true;
                try {
                    const url = this.editingId ? CFG.urls.update.replace(':id', this.editingId) : CFG.urls.store;
                    const data = await send(url, fd);
                    toast(data.message || T('saved'));
                    window.expenseReloadCard();
                } catch (err) {
                    alertError(err.message);
                } finally {
                    this.saving = false;
                }
            },
            async remove(e) {
                const ok = typeof window.appConfirm === 'function'
                    ? await window.appConfirm(T('deleteText'), { title: T('deleteTitle'), confirmText: T('delete'), cancelText: T('cancel'), danger: true })
                    : window.confirm(T('deleteTitle'));
                if (!ok) return;
                try {
                    const fd = new FormData();
                    fd.append('_method', 'DELETE');
                    const data = await send(CFG.urls.update.replace(':id', e.id), fd);
                    toast(data.message);
                    window.expenseReloadCard();
                } catch (err) {
                    alertError(err.message);
                }
            },
        };
    };

    /** Open a group (selection bar or a card) — carries on where it was left. */
    window.expenseOpenGroup = async function (groupId, menu, tab, ids) {
        loading(T('bulkTitle'));
        try {
            show(T('bulkTitle'), await postHtml(CFG.urls.bulkForm, { menu, tab, group_id: groupId, employee_ids: ids || [] }));
        } catch (e) {
            show(T('bulkTitle'), '<div class="alert alert-danger">' + e.message + '</div>');
        }
    };

    /**
     * Selection bar group: a table — tick per person which items they pay
     * (amount per person; empty = the item's default), ONE shared channel or
     * "later", proof per person. Saved as one expense per member (in_group).
     */
    window.expenseBulk = function (init) {
        const lines = init.lines.length ? init.lines.map(l => ({ description: l.description, amount: String(l.amount) })) : [{ description: '', amount: '' }];
        const people = init.people.map(p => ({
            ...p,
            newFiles: [],
            // a member: their own items; someone new: every item ticked at its default amount
            cells: lines.map(l => {
                if (p.member) {
                    const has = Object.prototype.hasOwnProperty.call(p.items || {}, l.description);
                    const amt = has ? Number(p.items[l.description]) : null;
                    return { on: has, amount: has && amt !== Number(l.amount) ? String(amt) : '' };
                }
                return { on: true, amount: '' };
            }),
        }));
        return {
            menu: init.menu, tab: init.tab, selected: init.selected || [],
            groupId: init.groupId, groupLocked: !!init.groupLocked,
            lines, people,
            note: '',
            channelMode: init.channelMode,
            channelSpecified: !!init.channelSpecified,
            channel: init.channel || { kind: 'qr', payee_name: '', bank_name: '', account_number: '', note: '' },
            oldChannelFiles: init.channelFiles || [],
            removeChannelFiles: [],
            channelFiles: [],
            removeFiles: [],
            saving: false,
            money,
            cellAmount(p, i) {
                const c = p.cells[i];
                if (!c || !c.on) return 0;
                const own = String(c.amount ?? '').trim();
                return Number(own !== '' ? own : this.lines[i].amount) || 0;
            },
            personTotal(p) {
                if (!p.ok || !p.in) return 0;
                return this.lines.reduce((s, l, i) => s + this.cellAmount(p, i), 0);
            },
            columnTotal(i) { return this.people.filter(p => p.ok && p.in).reduce((s, p) => s + this.cellAmount(p, i), 0); },
            get grand() { return this.people.reduce((s, p) => s + this.personTotal(p), 0); },
            get inCount() { return this.people.filter(p => p.ok && p.in && this.personTotal(p) > 0).length; },
            addLine() {
                this.lines.push({ description: '', amount: '' });
                this.people.forEach(p => p.cells.push({ on: p.ok && p.in, amount: '' }));
            },
            removeLine(i) {
                if (this.lines.length === 1) { this.lines[0] = { description: '', amount: '' }; return; }
                this.lines.splice(i, 1);
                this.people.forEach(p => p.cells.splice(i, 1));
            },
            tickColumn(i) {
                const open = this.people.filter(p => p.ok && p.in);
                const allOn = open.every(p => p.cells[i].on);
                open.forEach(p => { p.cells[i].on = !allOn; });
            },
            addEvidence(p, files) { [...files].forEach(f => p.newFiles.push(fileItem(f))); },
            pasteEvidence(p, ev) {
                const files = [...(ev.clipboardData?.items || [])].filter(i => i.kind === 'file').map(i => i.getAsFile()).filter(Boolean);
                if (files.length) { ev.preventDefault(); this.addEvidence(p, files); }
            },
            toggleRemove(id) { const i = this.removeFiles.indexOf(id); i === -1 ? this.removeFiles.push(id) : this.removeFiles.splice(i, 1); },
            toggleChannelFile(idx) { const i = this.removeChannelFiles.indexOf(idx); i === -1 ? this.removeChannelFiles.push(idx) : this.removeChannelFiles.splice(i, 1); },
            addChannelFiles(files) { [...files].forEach(f => this.channelFiles.push(fileItem(f))); },
            pasteChannel(ev) {
                const files = [...(ev.clipboardData?.items || [])].filter(i => i.kind === 'file').map(i => i.getAsFile()).filter(Boolean);
                if (files.length) { ev.preventDefault(); this.addChannelFiles(files); }
            },
            openGroup(id) { window.expenseOpenGroup(id, this.menu, this.tab, this.selected); },
            async save() {
                const named = this.lines.map((l, i) => ({ l, i })).filter(x => String(x.l.description || '').trim() !== '');
                if (!named.length || !this.inCount) { alertError(T('needLine')); return; }
                const fd = new FormData();
                fd.append('menu', this.menu);
                fd.append('tab', this.tab);
                if (this.groupId) fd.append('group_id', this.groupId);
                named.forEach((x, k) => {
                    fd.append(`lines[${k}][description]`, x.l.description.trim());
                    fd.append(`lines[${k}][amount]`, x.l.amount || 0);
                });
                this.people.filter(p => p.ok).forEach((p, j) => {
                    fd.append(`people[${j}][id]`, p.id);
                    fd.append(`people[${j}][in]`, p.in ? 1 : 0);
                    named.forEach((x, k) => {
                        const amt = p.in ? this.cellAmount(p, x.i) : 0;
                        fd.append(`people[${j}][cells][${k}]`, amt > 0 ? amt : '');
                    });
                    p.newFiles.forEach(f => fd.append(`evidence[${p.id}][]`, f.file, f.name));
                });
                fd.append('note', this.note || '');
                fd.append('channel_mode', this.groupLocked ? 'keep' : this.channelMode);
                if (this.channelMode === 'set') {
                    fd.append('channel_kind', this.channel.kind || 'qr');
                    ['payee_name', 'bank_name', 'account_number'].forEach(k => fd.append(k, this.channel[k] || ''));
                    fd.append('channel_note', this.channel.note || '');
                    this.channelFiles.forEach(f => fd.append('channel_files[]', f.file, f.name));
                    this.removeChannelFiles.forEach(i => fd.append('remove_channel_files[]', i));
                }
                this.removeFiles.forEach(id => fd.append('remove_files[]', id));
                this.saving = true;
                try {
                    const data = await send(CFG.urls.bulk, fd);
                    changed();
                    bootstrap.Modal.getOrCreateInstance(modalEl()).hide();
                    toast(data.message);
                    if (data.skipped && data.skipped.length && typeof window.appAlert === 'function') {
                        window.appAlert(T('skipped') + '\n' + data.skipped.join(', '), { icon: 'info' });
                    }
                    recount(true);
                } catch (err) {
                    alertError(err.message);
                } finally {
                    this.saving = false;
                }
            },
        };
    };

    /** Selection bar: tick open expenses → one claim. */
    window.expenseClaim = function (init) {
        return {
            items: init.items, // [{id, total}]
            picked: init.items.map(i => i.id),
            note: '',
            saving: false,
            done: null,
            money,
            get total() { return this.items.filter(i => this.picked.includes(i.id)).reduce((s, i) => s + Number(i.total), 0); },
            toggleAll(on) { this.picked = on ? this.items.map(i => i.id) : []; },
            async save() {
                if (!this.picked.length) return;
                const fd = new FormData();
                this.picked.forEach(id => fd.append('expense_ids[]', id));
                fd.append('note', this.note || '');
                this.saving = true;
                try {
                    const data = await send(CFG.urls.claimStore, fd);
                    changed();
                    this.done = data;
                    recount(true);
                } catch (err) {
                    alertError(err.message);
                } finally {
                    this.saving = false;
                }
            },
        };
    };
})();
