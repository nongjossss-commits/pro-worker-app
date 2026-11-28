{{--
    Attach box (2026-11-28) — thumbnails of the attached files (click = viewer
    with previous / next), add by "choose", drag & drop, or click the box and
    Ctrl+V. Each file is uploaded on its own (public/js/attach-ui.js), so the
    endpoint must answer JSON {files: [{id, name, url, delete_url, is_image}]}
    when asked for JSON, and DELETE {delete_url} → JSON.

    files     — [['id','name','url','delete_url','is_image'], …] already attached
    uploadUrl — where a file is POSTed (null = read only)
    field     — form field name of the file (default files[])
    extra     — other fields sent with every file, e.g. ['channel' => 3, 'kind' => 'slip']
    canDelete — show the (quiet, always-asking) remove button
--}}
@props([
    'files' => [],
    'uploadUrl' => null,
    'field' => 'files[]',
    'extra' => [],
    'canDelete' => false,
    'accept' => 'image/*,application/pdf',
    'addLabel' => null,
    'emptyText' => null,
])
<div {{ $attributes->merge(['class' => 'atb' . ($uploadUrl ? '' : ' is-readonly') . (count($files) ? '' : ' is-empty')]) }}
     data-attach-box data-att-gallery tabindex="0"
     @if($uploadUrl) data-upload-url="{{ $uploadUrl }}" @endif
     data-field="{{ $field }}" data-extra='@json((object) $extra)' data-can-delete="{{ $canDelete ? 1 : 0 }}" data-accept="{{ $accept }}"
     data-empty-text="{{ $emptyText ?? __('No file') }}">
    <div class="atb-grid">
        @foreach($files as $f)
            @php $img = ! empty($f['is_image']); @endphp
            <div class="atb-tile" data-att-view="{{ $f['url'] }}" data-att-name="{{ $f['name'] }}" data-att-image="{{ $img ? 1 : 0 }}" data-file-id="{{ $f['id'] }}" title="{{ $f['name'] }}" tabindex="0">
                @if($img)
                    <img src="{{ $f['url'] }}" alt="" loading="lazy">
                @else
                    <div class="atb-doc" data-pdf-thumb="{{ $f['url'] }}"><i class="bi bi-file-earmark-pdf"></i></div>
                @endif
                {{-- name + remove in one bar under the picture: the magnified copy never covers it (2026-11-28) --}}
                <div class="atb-foot"><span class="atb-name">{{ $f['name'] }}</span>
                @if($canDelete && ! empty($f['delete_url']))
                    <button type="button" class="atb-del" data-att-del="{{ $f['delete_url'] }}" title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}"><i class="bi bi-trash3"></i></button>
                @endif
                </div>
            </div>
        @endforeach
        @if($uploadUrl)
            <label class="atb-add" title="{{ __('Choose files') }}">
                <i class="bi bi-plus-lg"></i><span>{{ $addLabel ?? __('Add files') }}</span>
                <input type="file" class="d-none" accept="{{ $accept }}" multiple>
            </label>
        @endif
    </div>
    @if($uploadUrl)
        <div class="atb-hint"><i class="bi bi-clipboard-plus me-1"></i>{!! __('Click here and press <kbd>Ctrl</kbd>+<kbd>V</kbd> to paste, or drop files here') !!}</div>
    @endif
</div>
