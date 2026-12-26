{{-- The usual selection toolbar on the expense-claim pages (2026-12-26 owner): tick people
     (expense_claims/_pick, or "all of this claim" in a table header) → bottom-centre toolbar with
     View selected / Select all / Download files (built in) + Advanced Edit / Advanced Export /
     Automated PDF / Save as card images. Same as the other menus (x-bulk-action-bar).
     @include('expense_claims._people_bar') — once per page. --}}
<x-bulk-action-bar id="claim-people-bar">
    @can('edit-employees')
        <li><a class="dropdown-item" href="#" id="cp-bulk-advanced-edit-btn"><i class="bi bi-pencil-square me-2"></i>{{ __('Advanced Edit') }}</a></li>
    @endcan
    <li><a class="dropdown-item" href="#" id="cp-bulk-advanced-export-btn"><i class="bi bi-file-earmark-spreadsheet me-2"></i>{{ __('Advanced Export') }}</a></li>
    <li><a class="dropdown-item" href="#" id="cp-bulk-generate-pdf-btn"><i class="bi bi-file-earmark-pdf me-2"></i>{{ __('Automated PDF') }}</a></li>
    <li><a class="dropdown-item" href="#" id="cp-bulk-card-images-btn"><i class="bi bi-image me-2"></i>{{ __('Save as card images') }}</a></li>
</x-bulk-action-bar>
@unless(auth()->user()->can('edit-employees'))
    {{-- on every page for users who can edit employees (layouts/app) — here for the others --}}
    @include('employees.modals.advanced_export')
@endunless

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selected = () => (window.getGlobalSelectedIds ? window.getGlobalSelectedIds() : []).map(String);
    const none = () => { if (window.appToast) appToast(@js(__('Please select employees first.')), 'danger'); };
    const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
    function postForm(action, name, ids) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = action;
        const t = document.createElement('input');
        t.type = 'hidden'; t.name = '_token'; t.value = csrf();
        form.appendChild(t);
        ids.forEach(id => { const i = document.createElement('input'); i.type = 'hidden'; i.name = name; i.value = id; form.appendChild(i); });
        document.body.appendChild(form);
        form.submit();
    }
    const on = (id, fn) => { const b = document.getElementById(id); if (b) b.addEventListener('click', e => { e.preventDefault(); const ids = selected(); if (!ids.length) return none(); fn(ids); }); };

    on('cp-bulk-advanced-edit-btn', ids => postForm(@js(route('employees.bulk_edit.select_fields')), 'employee_ids[]', ids));
    on('cp-bulk-advanced-export-btn', ids => {
        document.getElementById('export_employee_ids').value = JSON.stringify(ids);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('advancedExportModal')).show();
    });
    on('cp-bulk-generate-pdf-btn', ids => postForm(@js(route('admin.pdf-templates.generate.modal', [], false)), 'employees[]', ids));

    // one card picture per person (the same picture as the card's share button), downloaded one after
    // another — with the request number etc. of the job card they were ticked on
    on('cp-bulk-card-images-btn', async ids => {
        if (!window.ShareCard) return none();
        const data = window.getGlobalSelectedData ? window.getGlobalSelectedData() : [];
        const ctxOf = id => (data.find(d => String(d.id) === String(id)) || {}).request_ctx || '';
        let ok = 0, bad = 0;
        if (window.appToast) appToast(@js(__('Making :n card images…')).replace(':n', ids.length), 'info');
        for (const id of ids) {
            const c = ctxOf(id);
            try {
                const d = await ShareCard.fetch({ type: 'employee', id: String(id), notification: '', context: c, key: 'employee:' + id + '::' + c, name: '' }, true, false);
                const blob = await ShareCard.render(d);
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = 'card-' + String(d.title || id).replace(/[^\w\u0E00-\u0E7F]+/g, '_').replace(/^_|_$/g, '') + '.png';
                document.body.appendChild(a); a.click(); a.remove();
                setTimeout(() => URL.revokeObjectURL(a.href), 8000);
                ok++;
                await new Promise(r => setTimeout(r, 350));   // the browser takes one download at a time
            } catch (e) { bad++; }
        }
        const msg = @js(__('Card images saved: :ok :bad')).replace(':ok', ok).replace(':bad', bad ? '(' + @js(__('failed')) + ' ' + bad + ')' : '');
        if (window.appToast) appToast(msg, bad ? 'warning' : 'success');
    });

    // "all people of this claim" in a table header
    document.addEventListener('change', function (e) {
        const all = e.target.closest('[data-claim-pick-all]');
        if (!all) return;
        const scope = all.closest('table') || document;
        const want = all.checked;   // read once: each change re-syncs this header box (global-selection-updated)
        scope.querySelectorAll('.employee-checkbox').forEach(cb => {
            if (cb.disabled || cb.checked === want) return;
            cb.checked = want;
            cb.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
    // keep each header box in step with its rows
    const syncHeads = () => document.querySelectorAll('[data-claim-pick-all]').forEach(h => {
        const boxes = Array.from((h.closest('table') || document).querySelectorAll('.employee-checkbox'));
        const n = boxes.filter(b => b.checked).length;
        h.checked = boxes.length > 0 && n === boxes.length;
        h.indeterminate = n > 0 && n < boxes.length;
    });
    // the same person on two claims of the page: both boxes show the same tick
    document.addEventListener('change', e => {
        if (!e.target.matches('.employee-checkbox')) return;
        document.querySelectorAll('.employee-checkbox[value="' + CSS.escape(e.target.value) + '"]').forEach(cb => { cb.checked = e.target.checked; });
        setTimeout(syncHeads, 0);
    });
    document.addEventListener('global-selection-updated', syncHeads);
    setTimeout(syncHeads, 0);
});
</script>
@endpush
