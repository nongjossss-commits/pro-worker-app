{{--
    Page pictures of one attached file (2026-11-28) — public/js/attach-ui.js
    fills it: as many pages as the width allows (a longer file ends with "+N"
    and shows every page above it on hover), each picture magnified on hover,
    click = the viewer (no new tab). An image shows itself.
--}}
@props(['url', 'name' => null])
@php
    // same-site path: an absolute URL built from APP_URL may name another host
    // than the one in the browser, and pdf.js may then not read the file
    $path = parse_url($url, PHP_URL_PATH) ?? '';
    // "//storage/…" (APP_URL ending in "/") is read by the browser as a host named "storage"
    $path = preg_replace('#/{2,}#', '/', $path);
    $query = parse_url($url, PHP_URL_QUERY);
    $url = $path . ($query ? '?' . $query : '');
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $kind = $ext === 'pdf' ? 'pdf' : (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true) ? 'image' : 'file');
@endphp
<div {{ $attributes->merge(['class' => 'atp-strip']) }} data-att-pages="{{ $url }}" data-att-kind="{{ $kind }}" data-att-name="{{ $name ?? basename(parse_url($url, PHP_URL_PATH) ?? '') }}">
    <span class="atp-page atp-placeholder"><span class="atp-img"><i class="bi bi-file-earmark-{{ $kind === 'pdf' ? 'pdf' : ($kind === 'image' ? 'image' : 'text') }}"></i></span></span>
</div>
