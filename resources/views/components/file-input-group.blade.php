@props([
    'id',
    'name',
    'label' => null,
    'value' => null, // The file path
    'pdfRoute' => null,
    'description' => null,
    'descriptionValue' => null,
    'required' => false,
    // 'card' = compact attachment card for the attachment grids (see
    // partials/_record_tabs: .att-grid / .att-card). Default = original layout.
    'variant' => 'default',
    'number' => null, // card: number badge shown before the label
    'accept' => 'image/*,application/pdf',
    // card: false = plain file picker only (no camera/scan/edit buttons and no
    // scanner interception) — e.g. the quick per-row attach on the Pro Worker
    // contract list, where the scan flow's extra steps caused lost files.
    'scanner' => true,
    // card: note shown next to a newly chosen file (default: saved on Save).
    'pendingHint' => null,
    // card: show a "Cancel" in the new-file notice (off when the slot has its own Cancel).
    'clearInPending' => true,
])

@php
    // Clean label for javascript string to avoid syntax errors if it contains HTML or quotes
    $cleanLabel = htmlspecialchars(strip_tags($label ?? ''), ENT_QUOTES);
    // preview of the attached file (2026-11-28): image / first page of the PDF — click = viewer
    $fileUrl = $value ? asset('storage/' . $value) : null;
    $fileExt = $value ? strtolower(pathinfo($value, PATHINFO_EXTENSION)) : '';
    $isImg = in_array($fileExt, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true);
@endphp

@if($variant === 'card')
<div class="att-card {{ $value ? 'has-file' : '' }}" @if($value) data-att-existing="{{ $fileUrl }}" @endif data-att-card>
    <div class="att-card-head">
        @if($number !== null)<span class="att-num">{{ $number }}</span>@endif
        @if($description)
            {{-- Renamable slot ("Other Document N"): the title IS the document name.
                 Pencil → type a new name; it is saved in the same description field as before. --}}
            @php $titleValue = trim((string) old($description, $descriptionValue ?? '')); @endphp
            <span class="att-title att-title-editable" data-att-title>
                <label for="{{ $id }}" class="att-title-text" data-att-title-text data-default="{{ strip_tags($label ?? '') }}" title="{{ $titleValue !== '' ? $titleValue : strip_tags($label ?? '') }}">{{ $titleValue !== '' ? $titleValue : strip_tags($label ?? '') }}</label>
                <input type="text" class="form-control form-control-sm att-title-input @error($description) is-invalid @enderror" hidden
                       id="{{ $description }}" name="{{ $description }}" value="{{ $titleValue }}" maxlength="255"
                       placeholder="{{ strip_tags($label ?? '') }}" data-att-title-input>
            </span>
            <button type="button" class="btn att-rename" data-att-rename title="{{ __('Rename document') }}"><i class="bi bi-pencil"></i></button>
        @else
        <label for="{{ $id }}" class="att-title" title="{{ strip_tags($label ?? '') }}">
            {!! $label !!} @if($required)<span class="text-danger">*</span>@endif
        </label>
        @endif
        @if($value)
            <span class="att-status ok"><i class="bi bi-check-circle-fill"></i> {{ __('Attached') }}</span>
        @else
            <span class="att-status none">{{ __('No file') }}</span>
        @endif
    </div>

    @if($value)
        {{-- the pages of the attached file: hover = bigger, click = viewer (2026-11-28) --}}
        <div class="att-preview">
            <x-att-pages :url="$fileUrl" :name="strip_tags($label ?? basename($value))" />
            <div class="att-preview-meta">
                <span class="att-preview-name" title="{{ basename($value) }}">{{ basename($value) }}</span>
                <span data-att-pagecount hidden></span>
                <span class="att-preview-paste" title="{{ __('Click this card and press Ctrl+V (or drop files on it) to add pages after the attached ones') }}"><i class="bi bi-clipboard-plus me-1"></i>{{ __('Ctrl+V = add pages') }}</span>
            </div>
        </div>
    @endif

    <div class="att-card-actions">
        @if($value)
            <a href="#" onclick="event.preventDefault(); viewPDF('{{ asset('storage/' . $value) }}', '{!! $cleanLabel !!}')"
               class="btn att-btn att-btn-view" title="{{ __('View') }}"><i class="bi bi-eye-fill"></i><span>{{ __('View') }}</span></a>
            @if($pdfRoute)
                <a href="{{ $pdfRoute }}" download class="btn att-btn att-btn-pdf" title="PDF"><i class="bi bi-file-earmark-pdf-fill"></i></a>
            @endif
            @if($scanner)
            <button type="button" class="btn att-btn att-btn-edit" title="{{ __('Edit') }}"
                    onclick="document.dispatchEvent(new CustomEvent('open-document-scanner', { detail: { inputId: '{{ $id }}', initialUrl: '{{ asset('storage/' . $value) }}' } }))">
                <i class="bi bi-pencil-square"></i>
            </button>
            @endif
        @endif
        <span class="att-spacer"></span>
        <label for="{{ $id }}" class="btn att-btn att-btn-pick" title="{{ $value ? __('Replace file') : __('Choose file') }}">
            <i class="bi bi-paperclip"></i><span>{{ $value ? __('Replace file') : __('Choose file') }}</span>
        </label>
        @if($scanner)
        <button type="button" class="btn att-btn" title="{{ __('Scan / take photo') }}"
                onclick="document.dispatchEvent(new CustomEvent('open-document-scanner', { detail: { inputId: '{{ $id }}' } }))">
            <i class="bi bi-camera"></i>
        </button>
        @endif
    </div>

    {{-- The real input (same id/name as before) — hidden visually, opened by the label above. --}}
    <input type="file"
           class="visually-hidden att-input @error($name) is-invalid @enderror"
           id="{{ $id }}"
           name="{{ $name }}"
           @if($accept) accept="{{ $accept }}" @endif
           @if($scanner)
           multiple
           onchange="if(window.interceptFileSelect) window.interceptFileSelect(event)"
           @endif
           {{ $attributes }}>

    <div class="att-pending" hidden>
        <i class="bi bi-cloud-arrow-up-fill"></i>
        <span><strong>{{ __('New file') }}:</strong> <span class="att-pending-names"></span>
            <small>({{ $pendingHint ?? __('uploaded when you press Save') }})</small></span>
        @if($clearInPending)
            <button type="button" class="btn btn-link btn-sm p-0 ms-auto text-nowrap att-clear" data-att-clear>{{ __('Cancel') }}</button>
        @endif
    </div>

    @error($name)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror

    @if($description)
        @error($description)
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    @endif

    {{ $slot }}
</div>
@else
<div @if($value) data-att-existing="{{ $fileUrl }}" @endif class="mb-3">
    @if($label)
        <label for="{{ $id }}" class="form-label">
            {!! $label !!}
            @if($required) <span class="text-danger">*</span> @endif
        </label>
    @endif

    @if($value)
        <div class="att-preview mb-2">
            <x-att-pages :url="$fileUrl" :name="strip_tags($label ?? basename($value))" />
        </div>
        <div class="mb-2 d-flex gap-1 flex-wrap">
            <a href="#" onclick="event.preventDefault(); viewPDF('{{ asset('storage/' . $value) }}', '{!! $cleanLabel !!}')" class="btn btn-success btn-sm text-white">
                <i class="bi bi-eye-fill"></i> <span class="d-none d-sm-inline">{{ __('View') }}</span>
            </a>

            @if($pdfRoute)
                <a href="{{ $pdfRoute }}" download class="btn btn-danger btn-sm text-white">
                    <i class="bi bi-file-earmark-pdf-fill"></i> PDF
                </a>
            @endif

            <!-- EDIT BUTTON -->
            <button type="button"
                    class="btn btn-warning btn-sm text-dark"
                    onclick="document.dispatchEvent(new CustomEvent('open-document-scanner', {
                        detail: {
                            inputId: '{{ $id }}',
                            initialUrl: '{{ asset('storage/' . $value) }}'
                        }
                    }))">
                <i class="bi bi-pencil-square"></i> {{ __('Edit') }}
            </button>
        </div>
    @endif

    <div class="input-group input-group-sm">
        <input type="file"
               class="form-control form-control-sm @error($name) is-invalid @enderror"
               id="{{ $id }}"
               name="{{ $name }}"
               accept="image/*,application/pdf"
               multiple
               onchange="if(window.interceptFileSelect) window.interceptFileSelect(event)"
               {{ $attributes }}>

        <button type="button"
                class="btn btn-outline-secondary"
                onclick="document.dispatchEvent(new CustomEvent('open-document-scanner', { detail: { inputId: '{{ $id }}' } }))">
            <i class="bi bi-camera"></i>
        </button>
    </div>

    @error($name)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror

    @if($description)
        <input type="text"
               class="form-control form-control-sm mt-2 @error($description) is-invalid @enderror"
               id="{{ $description }}"
               name="{{ $description }}"
               value="{{ old($description, $descriptionValue ?? '') }}"
               placeholder="{{ __('Specify description...') }}">
        @error($description)
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    @endif
</div>
@endif
