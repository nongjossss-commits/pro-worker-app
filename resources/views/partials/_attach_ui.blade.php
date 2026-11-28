{{-- Attach UI (2026-11-28): attach boxes, Ctrl+V / drop into every file field,
     PDF / image previews and a viewer with previous / next — public/js/attach-ui.js --}}
<script>window.AttachUIText = {!! json_encode([
    'uploading' => __('Uploading…'),
    'failed' => __('Not uploaded'),
    'retry' => __('Try again'),
    'dismiss' => __('Dismiss'),
    'removeTitle' => __('Remove this file?'),
    'removeText' => __('The file :name is removed from here. This cannot be undone.'),
    'remove' => __('Remove'),
    'removeThis' => __('Remove this file'),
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
