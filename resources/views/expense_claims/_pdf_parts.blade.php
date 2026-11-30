{{--
    "Documents in the file" (2026-11-30): pressing View PDF / PDF / ZIP of an expense claim
    first asks what to put in besides the summary page — only what is ticked goes in.
    Works on any form with data-pdf-parts (it stops the submit, asks, adds parts[] +
    parts_set, then lets the background download / view handler send it).
    The last choice is remembered in this browser.
--}}
<div class="modal fade" id="claimPdfPartsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-ui-checks me-1"></i>{{ __('Documents to put in the file') }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body">
                <div class="small text-body-secondary mb-2"><i class="bi bi-info-circle me-1"></i>{{ __('The summary page is always included. Anything not ticked is left out of the file.') }}</div>
                @foreach([
                    'evidence' => ['bi-images', __('Proof-of-work documents')],
                    'qr' => ['bi-qr-code', __('QR / payment channels')],
                    'slips' => ['bi-receipt', __('Transfer slips / proof of payment')],
                    'receipts' => ['bi-receipt-cutoff', __('Receipts from the payee\'s system')],
                    'approval' => ['bi-pen', __('Signed approval document')],
                ] as $key => [$icon, $label])
                    <div class="form-check py-1">
                        <input class="form-check-input" type="checkbox" value="{{ $key }}" id="claimPart_{{ $key }}" data-claim-part checked>
                        <label class="form-check-label" for="claimPart_{{ $key }}"><i class="bi {{ $icon }} me-1 text-body-secondary"></i>{{ $label }}</label>
                    </div>
                @endforeach
                <div class="mt-2 small">
                    <a href="#" class="me-3" data-claim-parts-all>{{ __('Tick all') }}</a>
                    <a href="#" data-claim-parts-none>{{ __('Untick all') }}</a>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="button" class="btn btn-primary btn-sm" data-claim-parts-go><i class="bi bi-check2 me-1"></i>{{ __('Continue') }}</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const KEY = 'claimPdfParts';
    const modalEl = document.getElementById('claimPdfPartsModal');
    if (!modalEl || modalEl.dataset.ready) return;
    modalEl.dataset.ready = '1';
    const boxes = () => Array.from(modalEl.querySelectorAll('[data-claim-part]'));
    let pending = null;

    try {
        const saved = JSON.parse(localStorage.getItem(KEY) || 'null');
        if (Array.isArray(saved)) boxes().forEach(b => { b.checked = saved.includes(b.value); });
    } catch (e) { /* no storage: everything ticked */ }

    // capture phase: runs before the download / view handlers (they listen on bubbling)
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-pdf-parts')) return;
        if (form.dataset.partsChosen === '1') { delete form.dataset.partsChosen; return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        pending = form;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }, true);

    modalEl.querySelector('[data-claim-parts-all]').addEventListener('click', e => { e.preventDefault(); boxes().forEach(b => b.checked = true); });
    modalEl.querySelector('[data-claim-parts-none]').addEventListener('click', e => { e.preventDefault(); boxes().forEach(b => b.checked = false); });

    modalEl.querySelector('[data-claim-parts-go]').addEventListener('click', function () {
        if (!pending) return;
        const form = pending;
        pending = null;
        const picked = boxes().filter(b => b.checked).map(b => b.value);
        try { localStorage.setItem(KEY, JSON.stringify(picked)); } catch (e) {}
        form.querySelectorAll('input[data-part-field]').forEach(i => i.remove());
        const add = (name, value) => {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = name; i.value = value; i.setAttribute('data-part-field', '');
            form.appendChild(i);
        };
        add('parts_set', '1');
        picked.forEach(v => add('parts[]', v));
        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        form.dataset.partsChosen = '1';
        if (form.requestSubmit) form.requestSubmit(); else form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
    });
})();
</script>
@endpush
