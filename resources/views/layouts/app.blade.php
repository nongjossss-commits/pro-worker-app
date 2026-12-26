<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('partials._theme_init')

    {{-- Alpine's `x-cloak` attribute relies on this rule to actually hide
         anything before Alpine boots (it's loaded via `defer` below, so the
         browser can parse/paint the raw server-rendered HTML first) — several
         views already use x-cloak expecting this, but the rule never existed
         anywhere in the project, so every one of those was a silent no-op
         (a flash of the uncloaked content) until now. --}}
    <style>[x-cloak] { display: none !important; }</style>

    <script>
        // Mark every same-origin fetch() as an AJAX request (matching what
        // jQuery's $.ajax already does automatically) — without this, a
        // background fetch() (e.g. the chat widget's new-message poll,
        // every 10s on every page) that happens to run right as the
        // session has expired isn't recognized by Laravel as an AJAX call,
        // so it gets treated like a real page visit: the raw JSON
        // endpoint's own URL gets remembered as "where the user was
        // headed", and the next successful login sends them straight to
        // it — a blank page showing raw JSON text — instead of back to a
        // real page. Setting this header up front, before any other
        // script runs, makes every fetch() call in the app correctly
        // self-identify as AJAX, so its URL is never saved for a
        // post-login redirect in the first place. Placed here (must run
        // before any other <script>, including the Tailwind CDN tag
        // below) rather than only patching individual fetch() call sites,
        // so this protects every current and future one at once.
        (function () {
            var originalFetch = window.fetch;
            window.fetch = function (resource, options) {
                options = options || {};
                // Resolve the actual URL regardless of how the caller passed
                // it in — a plain string, a Request object (e.g. libraries
                // that build `new Request(url, ...)` internally), or a URL
                // object. BUG FIX: the old `typeof resource === 'string' ?
                // resource : ''` fell through to '' for Request/URL objects,
                // and isSameOrigin's `url === ''` clause then treated that
                // as same-origin — so every fetch() using a Request/URL
                // object, even to a completely different host, silently got
                // X-Requested-With added. That extra header turns an
                // otherwise "simple" cross-origin GET into one requiring a
                // CORS preflight, which a third-party host may not allow —
                // this is exactly what broke @imgly/background-removal's
                // model fetch from staticimgly.com (reported as "Background
                // removal failed on both GPU and CPU").
                var url;
                if (typeof resource === 'string') {
                    url = resource;
                } else if (typeof Request !== 'undefined' && resource instanceof Request) {
                    url = resource.url;
                } else if (typeof URL !== 'undefined' && resource instanceof URL) {
                    url = resource.href;
                } else {
                    url = null; // Unrecognized shape — do NOT assume same-origin.
                }
                var isSameOrigin = url !== null && (url === '' || (url.startsWith('/') && !url.startsWith('//')) || url.startsWith(window.location.origin));
                if (isSameOrigin) {
                    var headers = new Headers(options.headers || {});
                    if (!headers.has('X-Requested-With')) {
                        headers.set('X-Requested-With', 'XMLHttpRequest');
                    }
                    options = Object.assign({}, options, { headers: headers });
                }
                return originalFetch(resource, options);
            };
        })();
    </script>

    <title>@yield('title', 'Company Records')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

    <!-- Flatpickr CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />

    @php $brand = \App\Services\BrandService::current(); @endphp

    <!-- PWA Manifest & Meta Tags -->
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="{{ $brand['primary_color'] }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="PWL System">
    <link rel="apple-touch-icon" href="{{ asset('images/icons/icon-192x192.png') }}">

    {{-- Tailwind utilities: prebuilt file linked at the end of <head> (was the Play CDN — see below). --}}

    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    {{-- Brand color overrides — set per-installation via Super Admin → Branding. --}}
    <style>
        :root {
            --bs-primary: {{ $brand['primary_color'] }};
            --bs-primary-rgb: {{ \App\Services\BrandService::hexToRgb($brand['primary_color']) }};
            --bs-primary-dark: {{ \App\Services\BrandService::darken($brand['primary_color'], 0.12) }};
            --bs-primary-light: {{ $brand['accent_color'] }};
            --brand-sidebar-bg: {{ $brand['sidebar_color'] }};
            --brand-accent: {{ $brand['accent_color'] }};
            --bs-body-font-family: 'Inter', 'Sarabun', sans-serif;
            --bs-body-bg: #f8fafc; /* Fallback color */
            --bs-border-color: #e2e8f0;
        }
        /* Apply sidebar background from brand setting. The sidebar uses
           Bootstrap's offcanvas — overriding --bs-offcanvas-bg keeps the
           drawer animations intact while picking up the chosen color. */
        #sidebar.offcanvas { --bs-offcanvas-bg: var(--brand-sidebar-bg); }

        body {
            font-size: 1rem;
            line-height: 1.6;
            background-color: var(--bs-body-bg);
            background-image: radial-gradient(var(--bs-border-color) 1px, transparent 1px);
            background-size: 1.5rem 1.5rem;
            background-attachment: fixed;
        }

        .main-layout {
            display: flex;
            min-height: 100vh;
        }

        #sidebar {
            width: 260px;
            background-color: #ffffff;
            box-shadow: 0 1px 3px rgba(0,0,0,.05);
            /* padding: 1.5rem; <-- REMOVED */
            --bs-offcanvas-width: 260px; /* <-- ADDED */
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
        }

        #sidebar .navbar-brand {
            font-weight: 700;
            color: var(--bs-primary);
            margin-bottom: 1.5rem;
            text-align: center;
            font-size: 1.5rem;
            text-decoration: none;
        }

        #sidebar .list-group-item {
            border: none;
            padding: 0.75rem 1rem;
            margin-bottom: 0.5rem;
            border-radius: 0.5rem;
            font-weight: 600;
            color: #475569;
            transition: background-color 0.2s ease-in-out, color 0.2s ease-in-out;
            font-size: 0.95rem;
        }

        #sidebar .list-group-item.active {
            background-color: var(--bs-primary-light);
            color: #ffffff;
            background-image: linear-gradient(to right, var(--bs-primary-light), var(--bs-primary));
            box-shadow: 0 4px 6px -1px rgba(249, 115, 22, 0.2), 0 2px 4px -2px rgba(249, 115, 22, 0.2);
        }

        #sidebar .list-group-item:hover:not(.active) {
            background-color: #f1f5f9;
            color: #1e293b;
        }

        #main-content {
            flex-grow: 1;
            padding: 2.5rem;
            overflow-y: auto;
        }

        .content-section {
            background-color: #ffffff;
            border-radius: 0.75rem;
            border: 1px solid var(--bs-border-color);
            box-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.07), 0 1px 2px -1px rgb(0 0 0 / 0.07);
            padding: 2rem;
        }
        .table thead {
            --bs-table-bg: #f8fafc;
            color: #64748b;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.05em;
            font-weight: 600;
        }
        /* Highlight Animation for Employee Card */
        @keyframes highlightPulse {
            0% {
                box-shadow: 0 0 0 0 rgba(249, 115, 22, 0.7);
                border-color: #f97316;
                background-color: #fff7ed;
                transform: scale(1.02);
            }
            50% {
                box-shadow: 0 0 0 10px rgba(249, 115, 22, 0);
                border-color: #f97316;
                background-color: #fff7ed;
                transform: scale(1.02);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(249, 115, 22, 0);
                border-color: #f97316;
                background-color: #fff7ed;
                transform: scale(1.02);
            }
        }

        .employee-card.highlight {
            animation: highlightPulse 2s ease-out infinite;
            border: 2px solid #f97316 !important;
            background-color: #fff7ed !important;
            z-index: 10;
        }

        /* Drag-and-drop reorder in the Selected Items modal */
        .selected-item-card { transition: box-shadow 0.15s, transform 0.15s; }
        .selected-item-card:active { cursor: grabbing; }
        .selected-item-card.drag-over-before {
            box-shadow: 0 -4px 0 0 #0dcaf0, 0 0.125rem 0.25rem rgba(0,0,0,.075) !important;
        }
        .selected-item-card.drag-over-after {
            box-shadow: 0 4px 0 0 #0dcaf0, 0 0.125rem 0.25rem rgba(0,0,0,.075) !important;
        }
        .modal-backdrop.fade.show{
            display: none;
        }
        .modal.fade.show{
            background: rgba(0, 0, 0, 0.6);
        }
        /* Restore padding to the new offcanvas body */
        #sidebar .offcanvas-body {
            padding: 1.5rem;
        }
        /* Reduce main content padding on mobile view */
        @media (max-width: 991.98px) {
            #main-content {
                padding: 1.5rem;
            }
        }

        /* Page "back to top" buttons: small and slightly see-through so they
           don't cover page content; the right one sits above the chat
           launcher (60px at bottom-right) instead of underneath it. */
        .scroll-to-top {
            position: fixed;
            bottom: 16px;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background-color: var(--bs-primary);
            color: #ffffff;
            text-align: center;
            line-height: 38px;
            font-size: 18px;
            cursor: pointer;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s, visibility 0.3s, transform 0.3s;
            transform: translateY(20px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        .scroll-to-top.left {
            left: 16px;
        }
        .scroll-to-top.right {
            right: 31px;
            bottom: 92px;
        }
        .scroll-to-top.show {
            opacity: .8;
            visibility: visible;
            transform: translateY(0);
        }
        .scroll-to-top:hover {
            opacity: 1;
            background-color: var(--bs-primary-dark);
        }

        /* Drawer Handle */
        .drawer-handle {
            position: fixed;
            left: 0;
            top: 50%;
            transform: translateY(-50%) translateX(-100%); /* Initially hidden off-screen */
            width: 12px;
            height: 50vh;
            background-color: var(--bs-primary);
            border-top-right-radius: 8px;
            border-bottom-right-radius: 8px;
            cursor: pointer;
            z-index: 999;
            transition: transform 0.3s ease, width 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 2px 0 5px rgba(0,0,0,0.1);
            opacity: 0.8;
        }
        .drawer-handle.show {
            transform: translateY(-50%) translateX(0); /* Slide in */
        }
        .drawer-handle:hover {
            width: 16px;
            opacity: 1;
        }
        .drawer-handle i {
            color: white;
            font-size: 10px;
        }

        .form-check-input {
            border: 2px solid #0d6efd !important;
        }

        /* ─── Pulse animation (GPU-accelerated, replaces animate__pulse) ─── */
        @keyframes calBadgePulse {
            0%, 100% { transform: scale(1); }
            50%       { transform: scale(1.25); }
        }
        .cal-badge-pulse {
            display: inline-block;
            animation: calBadgePulse 2s ease-in-out infinite;
            will-change: transform;
        }

        /* ═══════════════════════════════════════════════════════════
           Responsive — Mobile & Tablet
           รองรับการแสดงผลบนมือถือและแท็บเล็ตทุกขนาด
           ปรับปรุง: 2026 | ยึดหลักนี้สำหรับฟีเจอร์ใหม่ทุกชิ้น
           ═══════════════════════════════════════════════════════════ */

        /* ─── ป้องกัน horizontal scroll ทั้งหน้า ─── */
        @media (max-width: 767.98px) {
            body, .main-layout { overflow-x: hidden; }
            #main-content { max-width: 100%; overflow-x: hidden; }
        }

        /* ─── Main content: ลด padding บนมือถือขนาดเล็ก ─── */
        @media (max-width: 575.98px) {
            #main-content { padding: 0.6rem; }
        }

        /* ─── Typography: ตัวอักษรเล็กลงบนมือถือ ─── */
        @media (max-width: 575.98px) {
            h1, h2, .h1, .h2 { font-size: 1.25rem !important; }
            h3, .h3           { font-size: 1.1rem  !important; }
            .display-4        { font-size: 2rem    !important; }
            .fs-5             { font-size: 1rem    !important; }
        }

        /* ─── Employee Card (partials/_employee_card): mobile layout ─── */
        /* บัตรลูกจ้างบน mobile: ปุ่มจะย้ายไปอยู่แถวใหม่ใต้ข้อมูล */
        @media (max-width: 767.98px) {
            .employee-card .card-body {
                flex-wrap: wrap;
                align-items: flex-start !important;
                gap: 0.25rem;
            }
            .employee-card .employee-info {
                flex: 1 1 0;
                min-width: 0;
                font-size: 0.85rem;
            }
            .employee-card .employee-info .employee-name-en {
                font-size: 0.9rem;
                font-weight: 600;
                display: block;
                word-break: break-word;
            }
            .employee-card .employee-info .employer-name { font-size: 0.78rem; }
            .employee-card .employee-info .document-details { font-size: 0.72rem; line-height: 1.45; }
            /* ทีม tag: เปลี่ยนจาก position-absolute เป็น relative บน mobile */
            .employee-card .employee-info > .position-absolute {
                position: relative !important;
                top: auto !important; right: auto !important;
                max-width: 100%; margin-bottom: 0.25rem;
                flex-wrap: wrap;
            }
            /* ปุ่ม action: ย้ายมาแถวใหม่ชิดขวา + ลอยเหนือ overlay */
            .employee-card .employee-actions {
                width: 100%;
                margin-top: 0.25rem;
                display: flex !important;
                justify-content: flex-end;
                flex-wrap: wrap;
                gap: 0.3rem !important;
                padding-left: 3.5rem; /* เยื้องผ่านรูปภาพ */
                position: relative;   /* สร้าง stacking context */
                z-index: 15;          /* เหนือ overlay (z-index: 10) */
            }
            .employee-card .employee-actions .btn { padding: 0.2rem 0.45rem; font-size: 0.78rem; }

            /* overlay badge: ย้ายไปด้านล่างการ์ด ไม่บดบังชื่อลูกจ้าง ไม่บดบังปุ่ม action */
            .employee-card .position-absolute.top-0.start-0.w-100.h-100 {
                align-items: flex-end !important;
                padding-bottom: 3rem;  /* เว้นพื้นที่ให้แถวปุ่ม action */
                padding-left: 0.5rem;
                padding-right: 0.5rem;
            }
            /* overlay badge text: เล็กลงบน mobile */
            .employee-card .position-absolute.top-0.start-0.w-100.h-100 a.badge {
                font-size: 0.72rem !important;
                padding: 0.25em 0.5em !important;
                max-width: 85% !important;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
        }

        /* ─── "Completed Work History" popup (Workflow / Registration / Renewal):
               almost the whole screen, so the employee tiles get the room ─── */
        .modal-dialog.history-modal-wide {
            max-width: calc(100vw - 1.5rem);
            height: calc(100vh - 1.5rem);
            margin: .75rem auto;
        }
        .modal-dialog.history-modal-wide .modal-content { height: 100%; }

        /* ─── Modal: ขยายเต็มจอบน mobile ─── */
        @media (max-width: 767.98px) {
            .modal-dialog.modal-xl,
            .modal-dialog.modal-lg { margin: 0.4rem; max-width: calc(100vw - 0.8rem); }
            .modal-xl .modal-body, .modal-lg .modal-body { padding: 0.6rem; }
        }
        @media (max-width: 575.98px) {
            .modal-dialog { margin: 0.25rem; max-width: calc(100vw - 0.5rem); }
        }

        /* ─── Bulk Action Bar: ปรับขนาดบน mobile ─── */
        @media (max-width: 767.98px) {
            #bulkActionBar,
            #bulk-action-bar-notifications,
            .bulk-action-bar[style*="position: fixed"] {
                width: calc(100vw - 1.5rem) !important;
                min-width: unset !important;
                left: 50% !important;
                transform: translateX(-50%) !important;
                flex-wrap: wrap;
                gap: 0.4rem !important;
                padding: 0.5rem 0.75rem !important;
            }
        }

        /* ─── Workflow Appointment Popup Cards: mobile ─── */
        @media (max-width: 575.98px) {
            /* Toolbar: wrap ปุ่มลงบรรทัดใหม่ */
            #wf-appt-toolbar {
                flex-wrap: wrap !important;
                gap: 0.3rem !important;
                padding: 0.5rem !important;
            }
            #wf-appt-toolbar .btn { font-size: 0.78rem; padding: 0.25rem 0.5rem; }
            #wf-appt-toolbar .input-group { flex: 1 1 100% !important; min-width: 0 !important; }

            /* การ์ดนัดหมาย: ปุ่มย้ายมาแถวใหม่ */
            .wf-appt-card-item .card-body { padding: 0.5rem 0.6rem 0.5rem 1.2rem !important; }
            .wf-appt-card-item .d-flex.align-items-start.gap-3 { flex-wrap: wrap; gap: 0.4rem !important; }
            .wf-appt-card-item .flex-grow-1 { min-width: 0; font-size: 0.82rem; }
            /* ปุ่มขวาของการ์ด → เปลี่ยนเป็นแถวแนวนอน */
            .wf-appt-card-item .flex-shrink-0.d-flex.flex-column.gap-2.align-items-end {
                width: 100%;
                flex-direction: row !important;
                justify-content: flex-end;
                flex-wrap: wrap;
                gap: 0.3rem !important;
                margin-top: 0.25rem;
            }
            .wf-appt-card-item .btn { font-size: 0.78rem; padding: 0.2rem 0.5rem; }
        }

        /* ─── Production / Workflow Index: Employer Card Header ─── */
        @media (max-width: 991.98px) {
            .production-order-card .card-header .row.align-items-xl-center { gap: 0.5rem; }
            /* ปุ่ม action ด้านขวา: wrap บน tablet/mobile */
            .production-order-card .card-header .col-12.col-xl { text-align: left !important; }
            .production-order-card .card-header .d-flex.align-items-center.justify-content-xl-end {
                justify-content: flex-start !important;
                flex-wrap: wrap;
            }
            /* Stats badges container: wrap ได้บน tablet/mobile */
            .production-order-card .card-header .d-flex.align-items-center.gap-2.me-xl-3 {
                flex-wrap: wrap;
            }
            /* แต่ละ badge: ลด min-width ให้หดได้ */
            .production-order-card .card-header [style*="min-width: 8"],
            .production-order-card .card-header [style*="min-width: 9"] {
                min-width: 60px !important;
                padding-left: 0.4rem !important;
                padding-right: 0.4rem !important;
            }
        }
        @media (max-width: 575.98px) {
            .production-order-card .card-header { padding: 0.6rem 0.75rem; }
            .production-order-card .card-header h5 { font-size: 0.95rem; }
            /* ลำดับที่ด้านซ้าย: เล็กลง */
            .employer-sequence-number { font-size: 1.8rem !important; min-width: 36px !important; }
        }

        /* ═══════════════════════════════════════════════════════════
           Workflow Item Cards + Registration/Renewal Operations Cards
           — Mobile & Tablet Layout Fix (< 1200px) —
           Root cause: ข้อมูลส่วนต่างๆ (appointment, credentials, remarks)
           อยู่ใน d-flex ไม่มี flex-wrap → ล้นหน้าจอบน mobile/tablet
           ═══════════════════════════════════════════════════════════ */

        /* ── ใช้กับทั้ง mobile + tablet (< 1200px) ── */
        @media (max-width: 1199.98px) {

            /* 1. container หลักที่เก็บทุกส่วน: ให้ wrap ได้ */
            .item-card-outer .card-body .d-flex.w-100,
            .employee-card-wrapper .card-body .d-flex.w-100 {
                flex-wrap: wrap !important;
                align-items: flex-start !important;
            }

            /* 2. ส่วน appointment / credentials / remarks:
                  ให้แต่ละส่วนขึ้นบรรทัดใหม่ (full width ภายใน container) */
            .item-card-outer .ms-md-4,
            .item-card-outer .ms-md-2,
            .employee-card-wrapper .ms-md-2,
            .employee-card-wrapper .ms-md-4 {
                flex-basis: 100% !important;
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                margin-left: 0 !important;
            }

            /* 3. panels ที่มี min-width inline (เฉพาะใน .card): ให้หดได้ */
            .item-card-outer .card [style*="min-width:"],
            .employee-card-wrapper .card [style*="min-width:"] {
                min-width: 0 !important;
                max-width: 100% !important;
                width: 100% !important;
            }

            /* 4. step pills: wrap ได้ */
            [id^="steps-container-"] .d-flex { flex-wrap: wrap; gap: 0.25rem !important; }

            /* 5. floating edit popup: ป้องกันหลุดขอบจอ */
            .item-card-outer .position-absolute[style*="z-index: 1060"],
            .employee-card-wrapper .position-absolute[style*="z-index: 1060"] {
                position: fixed !important;
                left: 0.5rem !important;
                right: 0.5rem !important;
                min-width: 0 !important;
                max-width: calc(100vw - 1rem) !important;
            }
        }

        /* ── เฉพาะ tablet: ปรับ layout action buttons + info ── */
        @media (min-width: 768px) and (max-width: 1199.98px) {
            /* action buttons column: ไม่เล็กเกินไปบน tablet */
            .item-card-outer .d-flex.gap-2.flex-wrap.justify-content-end.align-items-center,
            .employee-card-wrapper .d-flex.gap-2.flex-wrap.justify-content-end {
                justify-content: flex-start !important;
                margin-top: 0.5rem;
            }
            /* step pills: เล็กลงนิดหน่อยบน tablet */
            [id^="steps-container-"] .btn.btn-sm { font-size: 0.75rem !important; padding: 0.2rem 0.5rem !important; }
            /* ปุ่มกลุ่ม: wrap ได้ */
            .item-card-outer .d-flex.gap-1,
            .employee-card-wrapper .d-flex.gap-1 { flex-wrap: wrap; }
        }

        /* ── เฉพาะ mobile (< 768px): ลดขนาดเพิ่มเติม ── */
        @media (max-width: 767.98px) {
            /* ลด padding การ์ด */
            .item-card-outer .card-body,
            .employee-card-wrapper .card-body { padding: 0.6rem 0.75rem !important; }

            /* sequence number: เล็กลง */
            .item-sequence-number,
            .employee-card-outer > .employee-sequence-number {
                min-width: 20px !important;
                font-size: 1rem !important;
            }

            /* ปุ่ม action: เล็กลงบน mobile */
            .item-card-outer .btn,
            .employee-card-wrapper .btn { font-size: 0.78rem; padding: 0.25rem 0.5rem; }
            .item-card-outer .btn-group .btn,
            .employee-card-wrapper .btn-group .btn { font-size: 0.78rem; padding: 0.25rem 0.5rem; }

            /* step pills: เล็กลง */
            [id^="steps-container-"] .btn.btn-sm {
                font-size: 0.72rem !important;
                padding: 0.2rem 0.5rem !important;
            }

            /* ปุ่มกลุ่มย่อย: wrap ได้ */
            .item-card-outer .d-flex.gap-1,
            .employee-card-wrapper .d-flex.gap-1 { flex-wrap: wrap; }

            /* badge text: เล็กลง */
            .item-card-outer .badge,
            .employee-card-wrapper .badge { font-size: 0.7rem; }
        }

        /* ─── Scoreboard Cards: 2 คอลัมน์บน mobile ─── */
        @media (max-width: 575.98px) {
            .row-cols-1.row-cols-md-3.row-cols-xl-5 > *,
            .row-cols-1.row-cols-md-3.row-cols-xl-6 > * { flex: 0 0 50%; max-width: 50%; }
        }

        /* ─── Input groups & filters: full width บน mobile ─── */
        @media (max-width: 575.98px) {
            .input-group { min-width: 0 !important; width: 100% !important; }
            /* ช่องค้นหาใน header */
            form .input-group[style*="max-width"] { max-width: 100% !important; }
        }

        /* ─── Navigation Tabs: scroll ─── */
        .nav.nav-pills.overflow-auto { scrollbar-width: thin; }
        .nav.nav-pills.overflow-auto::-webkit-scrollbar { height: 4px; }
        .nav.nav-pills.overflow-auto::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 2px; }

        /* ─── Sticky toolbar (production operations): mobile ─── */
        @media (max-width: 575.98px) {
            .sticky-top.bg-white.border-bottom { flex-wrap: wrap; gap: 0.3rem; padding: 0.4rem !important; }
        }

        /* ─── Workflow Kanban Board: horizontal scroll บน mobile ─── */
        @media (max-width: 767.98px) {
            /* ถ้าหน้า workflow มี container แนวนอน ให้ scroll ได้ */
            .kanban-board, [class*="kanban"] {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
        }

        /* ─── Tables: เพิ่ม horizontal scroll อัตโนมัติ ─── */
        @media (max-width: 767.98px) {
            .table-responsive { -webkit-overflow-scrolling: touch; }
        }

        /* ─── Button groups in cards: wrap ─── */
        @media (max-width: 575.98px) {
            .d-flex.gap-2.flex-wrap { gap: 0.35rem !important; }
            .btn-group .btn, .d-flex.gap-2 .btn { white-space: nowrap; }
        }

        /* ─── Finance Modal: scroll on mobile ─── */
        @media (max-width: 767.98px) {
            [id^="finance-modal-body-"] { overflow-x: auto; }
        }

        /* ─── Overlay badges บน employee card: แท็บเล็ต (768-1199px) ย้ายลงด้านล่าง ─── */
        @media (min-width: 768px) and (max-width: 1199.98px) {
            .employee-card .position-absolute.top-0.start-0.w-100.h-100 {
                align-items: flex-end !important;
                padding-bottom: 0.75rem;
                padding-left: 0.5rem;
                padding-right: 0.5rem;
            }
            .employee-card .position-absolute.top-0.start-0.w-100.h-100 a.badge {
                font-size: 0.78rem !important;
                max-width: 90% !important;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
        }

        /* ─── Overlay badges บน employee card: เล็กลงบน mobile เล็ก ─── */
        @media (max-width: 575.98px) {
            .employee-card .position-absolute.top-0.start-0.w-100.h-100 a.badge {
                font-size: 0.72rem !important;
                padding: 0.3em 0.5em !important;
                max-width: 95% !important;
            }
        }

        /* ─── Highlight animation เมื่อนำทาง GPS ไปยังการ์ดลูกจ้าง ─── */
        @keyframes highlightNavigatePulse {
            0%   { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0.8); background-color: rgba(59, 130, 246, 0.12); }
            60%  { box-shadow: 0 0 0 16px rgba(59, 130, 246, 0); background-color: rgba(59, 130, 246, 0.06); }
            100% { box-shadow: 0 0 0 0 rgba(59, 130, 246, 0);   background-color: transparent; }
        }
        .highlight-navigate {
            animation: highlightNavigatePulse 1.2s ease-out 3 !important;
            border: 2px solid #3b82f6 !important;
            border-radius: 0.5rem;
        }

        /* ─── Registration/Renewal employee card: mobile — รูปบน ชื่อล่าง ─── */
        @media (max-width: 767.98px) {
            /* avatar + info: เรียงจากบนลงล่าง */
            .employee-card-wrapper [id^="info-container-"] {
                flex-direction: column !important;
                align-items: center !important;
                text-align: center;
                width: 100%;
            }
            /* info text: เต็มความกว้าง */
            .employee-card-wrapper [id^="info-container-"] > div:not(.avatar-container) {
                width: 100%;
            }
            /* sections ต่างๆ (outsource, appointment ฯลฯ): เต็มความกว้าง */
            .employee-card-wrapper .card-body .d-flex.flex-column.flex-md-row > .d-flex.align-items-start.gap-3.w-100 {
                flex-direction: column !important;
            }
            .employee-card-wrapper .ms-md-2,
            .employee-card-wrapper .ms-md-4 {
                margin-left: 0 !important;
                width: 100% !important;
            }
        }
        /* tablet: เหมือน mobile */
        @media (min-width: 768px) and (max-width: 1199.98px) {
            .employee-card-wrapper [id^="info-container-"] {
                flex-direction: column !important;
                align-items: center !important;
                text-align: center;
                width: 100%;
            }
            .employee-card-wrapper [id^="info-container-"] > div:not(.avatar-container) {
                width: 100%;
            }
        }

        /* ─── Long work cards (Workflow / Pre-Production / มติจดทะเบียน / มติต่ออายุ):
               the photo keeps its 50×50 size on a narrow or zoomed-in screen —
               the text beside it wraps instead of squeezing the photo away. ─── */
        [id^="info-container-"] > .avatar-container { flex: 0 0 auto; }
        [id^="info-container-"] > .avatar-container > .rounded-circle {
            width: 50px !important; height: 50px !important; min-width: 50px; max-width: none; flex-shrink: 0;
        }
        [id^="info-container-"] > div:not(.avatar-container) { min-width: 0; overflow-wrap: anywhere; }

        /* ─── Dashboard appointment card: mobile — text ใช้พื้นที่เต็ม ─── */
        @media (max-width: 767.98px) {
            .appt-card-item .card-body > .d-flex.align-items-start.gap-3 {
                flex-wrap: wrap !important;
            }
            /* info text: เต็มความกว้าง */
            .appt-card-item .card-body > .d-flex > .flex-grow-1 {
                flex-basis: 100% !important;
                width: 100% !important;
                order: 2;
                margin-top: 0.5rem;
            }
            /* action buttons: เต็มความกว้าง ไปอยู่ด้านล่าง */
            .appt-card-item .card-body > .d-flex > .flex-shrink-0.d-flex.flex-column {
                flex-basis: 100% !important;
                flex-direction: row !important;
                justify-content: flex-end;
                order: 3;
                margin-top: 0.5rem;
            }
        }

        /* ─── Workflow Progress card header: ปุ่มตั้งค่า wrap บน tablet/mobile ─── */
        @media (max-width: 991.98px) {
            .card-body.p-4 > .d-flex.justify-content-between.align-items-center.mb-4 {
                flex-wrap: wrap;
                row-gap: 0.5rem;
            }
            .card-body.p-4 > .d-flex.justify-content-between.align-items-center.mb-4 .card-title {
                width: 100%;
            }
            .card-body.p-4 > .d-flex.justify-content-between.align-items-center.mb-4 > .d-flex.gap-2 {
                flex-wrap: wrap;
                gap: 0.35rem !important;
            }
            .card-body.p-4 > .d-flex.justify-content-between.align-items-center.mb-4 > .d-flex.gap-2 .btn {
                font-size: 0.78rem;
                padding: 0.2rem 0.5rem;
            }
        }

        /* ─── Registration/Renewal employer card: stats badges + ปุ่ม wrap บน mobile/tablet ─── */
        @media (max-width: 991.98px) {
            .employer-card-container .card-header .d-flex.align-items-center.gap-2.me-xl-3 {
                flex-wrap: wrap;
                gap: 0.25rem !important;
            }
            .employer-card-container .card-header .d-flex.align-items-center.gap-2.me-xl-3 [style*="min-width:"] {
                min-width: 0 !important;
                flex: 1 1 auto;
            }
            .employer-card-container .card-header .d-flex.align-items-center.justify-content-xl-end {
                flex-wrap: wrap;
                gap: 0.3rem !important;
            }
            .employer-card-container .card-header .d-flex.align-items-center.justify-content-xl-end .btn {
                font-size: 0.78rem;
                padding: 0.2rem 0.45rem;
            }
        }

        /* ═══ Resolution / Workflow Badges — uniform size with auto-shrink text ═══ */
        .resolution-badge {
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            text-align: center;
            width: 240px;
            min-height: 42px;
            max-height: 42px;
            line-height: 1.15;
            padding: 4px 10px;
            font-size: 13px;
            white-space: normal !important;
            overflow: hidden;
            word-break: break-word;
            box-sizing: border-box;
        }
        .resolution-badge > i {
            flex-shrink: 0;
            margin-right: 4px;
        }
        .resolution-badge .rb-text {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.15;
        }
        /* Mobile */
        @media (max-width: 576px) {
            .resolution-badge {
                width: 200px;
                min-height: 38px;
                max-height: 38px;
                font-size: 12px;
                padding: 3px 8px;
            }
        }
    </style>
    @include('partials._ui_theme_styles')
    <link rel="stylesheet" href="{{ asset('css/theme-dark.css') }}?v={{ @filemtime(public_path('css/theme-dark.css')) }}">
    {{-- Phones: list tables shown as cards (public/js/mobile-table-cards.js) --}}
    <link rel="stylesheet" href="{{ asset('css/mobile-table-cards.css') }}?v={{ @filemtime(public_path('css/mobile-table-cards.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/mobile-fit.css') }}?v={{ @filemtime(public_path('css/mobile-fit.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/large-modals.css') }}?v={{ @filemtime(public_path('css/large-modals.css')) }}">
    @auth
        {{-- Card / record-tab CSS before the content, so lists don't first draw in the old row layout. --}}
        @include('partials._record_tabs', ['part' => 'styles'])
        @include('partials._employee_tiles', ['part' => 'styles'])
        @include('partials._long_card_style')
    @endauth

    {{-- Tailwind utilities for the components that use them (document scanner …), prebuilt
         from resources/tailwind-static/input.css. Replaces the Tailwind Play CDN, which compiled
         CSS in every browser and re-scanned the whole page on each change (made the big Workflow /
         resolution pages lag). Kept last in <head>, where the CDN put its styles, so it wins over
         Bootstrap exactly as before. --}}
    <link rel="stylesheet" href="{{ asset('css/tailwind-utilities.css') }}?v={{ @filemtime(public_path('css/tailwind-utilities.css')) }}">
    @include('partials._attach_ui_styles')
    @include('employee_expenses._styles')
</head>
<body>

    <div class="main-layout">
        <aside id="sidebar" class="offcanvas offcanvas-start" tabindex="-1" aria-labelledby="sidebarLabel">
            <div class="offcanvas-header">
                <h5 class="offcanvas-title" id="sidebarLabel">
                    <a href="{{ route('dashboard') }}" class="d-flex align-items-center gap-2 text-decoration-none text-reset">
                        <img src="{{ \App\Services\BrandService::logoUrl() }}" alt="Logo" style="height: 40px; width: auto;"> {{ $brand['short_name'] }}
                    </a>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close"></button>
            </div>
            <div class="offcanvas-body d-flex flex-column p-0">
            <a class="navbar-brand d-flex flex-column align-items-center mb-4 mt-3" href="{{ route('dashboard') }}">
                <img src="{{ \App\Services\BrandService::logoUrl() }}" alt="{{ $brand['app_name'] }}" class="mb-2" style="height: 130px; width: auto; max-width: 100%; border: none;">
                <span style="line-height: 1.2;">{{ $brand['app_name'] }}</span>
            </a>
            <div class="list-group" id="main-nav">
                @include('partials.sidebar-menu')
            </div>
            </div>
        </aside>

        <main id="main-content" style="position: relative; z-index: 1;">
            {{-- Contract status banner: shown when read-only, in grace period, or approaching expiry --}}
            <x-contract-status-banner />

            {{-- Top bar — .app-topbar styles in public/css/mobile-fit.css: never wider than
                 the screen; labels collapse to icons on smaller screens (.tb-label). --}}
            <div class="d-flex justify-content-between align-items-center mb-3 app-topbar">
                <div class="d-flex align-items-center gap-2 app-topbar-group">
                    <button class="btn btn-primary" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar">
                        <i class="bi bi-list"></i>
                    </button>

                    {{-- Download Center Button (Fixed for better visibility) --}}
                    <button class="btn btn-outline-secondary" onclick="openDownloadCenter()" title="Download Center" aria-label="Download Center">
                        <i class="bi bi-cloud-download-fill me-1"></i> <span class="tb-label">Download Center</span>
                    </button>

                    {{-- Drag to Split Button --}}
                    <a href="{{ request()->fullUrl() }}"
                       class="btn btn-outline-secondary d-none d-md-block ms-2"
                       draggable="true"
                       ondragstart="event.dataTransfer.setData('text/plain', this.href); event.dataTransfer.setData('text/uri-list', this.href);"
                       title="ลากเพื่อแยกหน้าจอ (Drag to Split)">
                        <i class="bi bi-grid-3x2-gap-fill me-1"></i> <span class="tb-label">ลากเพื่อแยก</span>
                    </a>

                    <x-job-check-widget />

                    {{-- Combined appointment calendar: the popup shown after login, on
                         demand from every menu (same permission as the popup itself). --}}
                    @can('edit-employees')
                    <button type="button" id="appointmentCalendarBtn" class="btn btn-outline-secondary d-flex align-items-center ms-2"
                            data-bs-toggle="modal" data-bs-target="#appointmentReminderModal"
                            title="{{ __('Appointment Calendar') }}" aria-label="{{ __('Appointment Calendar') }}">
                        <i class="bi bi-calendar-event me-1"></i> <span class="tb-label">{{ __('Appointment Calendar') }}</span>
                    </button>
                    @endcan
                    {{-- executive approval inbox — only for people allowed to approve something (2026-12-21) --}}
                    {{-- + accounting staff who receive online approvals / payments (2026-12-23) --}}
                    @if(auth()->check() && \App\Services\Approvals\ApprovalInbox::canOpen(auth()->user()))
                        @php
                            $approvalCount = \App\Services\Approvals\ApprovalInbox::total(auth()->user());
                            $isApprover = \App\Services\Approvals\ApprovalInbox::canApproveAny(auth()->user());
                            $isFinance = \App\Services\Approvals\FinanceFollowUp::canReceive(auth()->user());
                            $inboxLabel = $isApprover && $isFinance ? __('Work inbox')
                                : ($isApprover ? __('Approval inbox') : ($isFinance ? __('Accounting box') : __('Returned for fixing')));   // + ตีกลับรอแก้ไข (2026-12-23)
                        @endphp
                        <a href="{{ route('approvals.index') }}" id="approvalInboxBtn" class="btn btn-outline-success d-flex align-items-center ms-2 position-relative"
                           data-count-url="{{ route('approvals.count') }}" title="{{ $inboxLabel }}" aria-label="{{ $inboxLabel }}">
                            <i class="bi bi-inbox-fill me-1"></i> <span class="tb-label">{{ $inboxLabel }}</span>
                            <span class="badge rounded-pill bg-danger ms-1" data-approval-badge @if(! $approvalCount) style="display:none" @endif>{{ $approvalCount }}</span>
                        </a>
                        <script>
                            (function () {
                                var btn = document.getElementById('approvalInboxBtn');
                                if (!btn) return;
                                var badge = btn.querySelector('[data-approval-badge]');
                                setInterval(function () {
                                    if (document.hidden) return;
                                    fetch(btn.dataset.countUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                                        .then(function (r) { return r.ok ? r.json() : null; })
                                        .then(function (d) { if (!d) return; badge.textContent = d.count; badge.style.display = d.count ? '' : 'none'; })
                                        .catch(function () {});
                                }, 60000);
                            })();
                        </script>
                    @endif
                    @if(auth()->check() && auth()->user()->can('move-attachments'))
                        <x-bulk-move-attachments-modal />
                    @endif
                </div>

                <div class="d-flex align-items-center ms-auto gap-2 app-topbar-group">
                    {{-- Per-page User Manual button — pages render <x-help-button>
                         which pushes its trigger into this stack so the button
                         lives in the navbar next to the language switcher. --}}
                    @stack('navbar-help')

                    <div class="dropdown">
                        <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="{{ __('Language') }}" aria-label="{{ __('Language') }}">
                            <i class="bi bi-translate me-1 tb-lang-icon"></i>
                            @switch(app()->getLocale())
                                @case('th') 🇹🇭 <span class="tb-lang-name">ไทย</span> @break
                                @case('zh') 🇨🇳 <span class="tb-lang-name">中文</span> @break
                                @case('my') 🇲🇲 <span class="tb-lang-name">မြန်မာ</span> @break
                                @default 🇺🇸 <span class="tb-lang-name">English</span>
                            @endswitch
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="{{ route('lang.switch', 'th') }}">🇹🇭 ไทย (Thai)</a></li>
                            <li><a class="dropdown-item" href="{{ route('lang.switch', 'en') }}">🇺🇸 English</a></li>
                            <li><a class="dropdown-item" href="{{ route('lang.switch', 'zh') }}">🇨🇳 中文 (Chinese)</a></li>
                            <li><a class="dropdown-item" href="{{ route('lang.switch', 'my') }}">🇲🇲 မြန်မာ (Myanmar)</a></li>
                        </ul>
                    </div>

                    @include('partials._theme_switcher')

                    <!-- User Dropdown (Top Right) -->
                    <div class="dropdown">
                        <button class="btn btn-outline-secondary dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle"></i>
                            <span class="d-none d-md-inline tb-user-name">{{ Auth::user()->name ?? __('User') }}</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li>
                                <form method="POST" action="{{ route('logout') }}" class="d-inline" id="logout-form">
                                    @csrf
                                    <a href="{{ route('logout') }}" class="dropdown-item text-danger" id="btn-logout">
                                        <i class="bi bi-box-arrow-right me-2"></i>{{ __('Logout') }}
                                    </a>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            @yield('debug-tracker')
            @if (session('success'))
                <div class="alert alert-success">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="alert alert-danger">
                    {{ session('error') }}
                </div>
            @endif

            @if (session('danger'))
                <div class="alert alert-danger">
                    {{ session('danger') }}
                </div>
            @endif

            @if (session('warning'))
                <div class="alert alert-warning">
                    {{ session('warning') }}
                </div>
            @endif

            @if (session('duplicate_error'))
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        Swal.fire({
                            title: '{{ __("Duplicate Employee") }}',
                            text: @js((string) session('duplicate_error')), {{-- employee names: JS-escaped (security audit 2026-12-01) --}}
                            icon: 'warning',
                            confirmButtonText: '{{ __("OK") }}',
                            confirmButtonColor: '#F97316'
                        });
                    });
                </script>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>

        {{-- Page-level modals (render นอก <main> เพื่อหลีกเลี่ยง overflow/z-index issues) --}}
        @stack('page-modals')

        {{-- Notification Modals --}}
        <div class="modal fade" id="renewNotificationModal" tabindex="-1" aria-labelledby="renewModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form id="renew-form" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="renewModalLabel">{{ __('Renew Notification') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            {{-- Dynamic Content Area --}}

                            {{-- Field for Pink Card Number (Only for pink_card_missing) --}}
                            <div class="mb-3 d-none" id="pink_card_number_group">
                                <label for="pink_card_number" class="form-label">เลขบัตรชมพู <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="pink_card_number" name="pink_card_number">
                            </div>

                            {{-- Field for Expiry Date (Hidden for missing data types) --}}
                            <div class="mb-3" id="new_due_date_group">
                                <label for="new_due_date" class="form-label">{{ __('Select new expiry date') }}: <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="new_due_date" name="new_due_date">
                            </div>

                            {{-- File Attachment --}}
                            <div class="mb-3">
                                <label for="attachment" class="form-label" id="attachment_label">{{ __('Attach document (if any)') }}:</label>
                                <input type="file" class="form-control" id="attachment" name="attachment" accept=".pdf,.jpg,.jpeg,.png" multiple onchange="if(window.interceptFileSelect) window.interceptFileSelect(event)">
                                <div class="form-text text-muted" id="attachment_help"></div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="cancelNotificationModal" tabindex="-1" aria-labelledby="cancelModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form id="cancel-form" method="POST">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="cancelModalLabel">{{ __('Confirm Cancellation') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>{{ __('Are you sure you want to cancel this notification?') }}</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                            <button type="submit" class="btn btn-danger">{{ __('Confirm Cancel') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Job Owner Management Modal --}}
    <div class="modal fade" id="jobOwnerModal" tabindex="-1" aria-labelledby="jobOwnerModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="jobOwnerModalLabel">{{ __('Manage Job Owners') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    {{-- List of current owners --}}
                    <h5>{{ __('All Job Owners') }}</h5>
                    <ul class="list-group mb-3" id="jobOwnerList">
                        {{-- Owners will be loaded here via JS --}}
                        <li class="list-group-item text-muted">{{ __('Loading...') }}</li>
                    </ul>

                    <hr>

                    {{-- Add new owner form --}}
                    <h6>{{ __('Add New Job Owner') }}</h6>
                    <div class="input-group">
                        <input type="text" id="newJobOwnerName" class="form-control" placeholder="{{ __('Job Owner Name') }}">
                        <button class="btn btn-primary" type="button" id="saveNewJobOwnerBtn">{{ __('Save') }}</button>
                    </div>
                    <div id="jobOwnerError" class="text-danger small mt-1" style="display: none;"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- START: Delete Address Confirmation Modal --}}
<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-labelledby="deleteConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteConfirmModalLabel">{{ __('Confirm Deletion') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                {{ __('Are you sure you want to delete this address?') }}
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">{{ __('Delete') }}</button>
            </div>
        </div>
    </div>
</div>
{{-- END: Delete Address Confirmation Modal --}}

    @can('edit-employees')
    {{-- Combined Appointment Reminder Calendar — pops up once right after
         login (see AuthenticatedSessionController + the trigger script
         below). Same hand-rolled Alpine calendar-grid pattern as the
         per-module ones in production/registration|renewal/index.blade.php
         and workflow/index.blade.php, just pointed at the combined
         appointments.calendar/appointments.by-date endpoints instead of a
         single module's. --}}
    {{-- Phone / tablet (2026-10-30): the dialog was 68% of the screen there too,
         so the calendar spilled out and the list header was squeezed — below
         992px it now uses the screen width, the calendar gets smaller day boxes,
         and the headers wrap. Computers keep the 68% dialog as before. --}}
    <style>
        .appt-reminder-dialog { max-width: 68%; }
        /* Scrolling must stay inside the appointments list only — the calendar
           column must never move (2026-12-04). modal-dialog-scrollable makes
           .modal-body itself the scroll container by default, which dragged
           BOTH columns along together; here only the list's own .card-body
           (already overflow-auto) scrolls — see the 2026-12-08 note below.
           (.modal-body keeps Bootstrap's overflow only as a fallback for a
           window shorter than the calendar itself.)
           Desktop only (>=992px, the breakpoint the 2 columns sit side by
           side at) — below that the columns stack and the mobile rules below
           already switch them to natural height, so the whole body scrolling
           as one is still the right behaviour there. */
        @media (min-width: 992px) {
            /* 2026-12-08 (owner): the calendar keeps its own natural size (never
               stretched to the popup's height) and the popup is only as tall as the
               calendar. The appointments card is taken out of the flow (absolute,
               filling its column), so the row's height comes from the calendar alone
               and the card's own .card-body is the only thing that scrolls. */
            /* Popup uses the whole window height so the list shows as many cards as
               fit; the calendar column stays at its natural size (top-aligned). The row
               never shrinks below the calendar — on a window shorter than that the body
               scrolls as before (fallback). */
            #appointmentReminderModal .modal-content { height: 100%; }
            #appointmentReminderModal .modal-body { display: flex; flex-direction: column; }
            #appointmentReminderModal .appt-cal-row { flex: 1 0 auto; flex-wrap: nowrap; }
            #appointmentReminderModal .appt-cal-row > [class*="col-"] { height: auto !important; }
            #appointmentReminderModal .appt-cal-row > [class*="col-"]:first-child { align-self: flex-start; }
            #appointmentReminderModal .appt-cal-row > [class*="col-"]:last-child { position: relative; }
            #appointmentReminderModal .appt-cal-row > [class*="col-"]:last-child > .card {
                position: absolute; top: 0; bottom: 0;
                left: calc(var(--bs-gutter-x) * .5); right: calc(var(--bs-gutter-x) * .5);
                min-height: 0;
            }
            #appointmentReminderModal .appt-cal-row .card-body.overflow-auto { min-height: 0 !important; flex: 1 1 auto; }
        }
        /* Combined calendar cards: details | time + buttons (fixed right column) */
        #reminderDayAppointmentsContent .appt-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .5rem 1rem; align-items: start; }
        #reminderDayAppointmentsContent .appt-side { display: flex; flex-direction: column; align-items: flex-end; gap: .4rem; }
        #reminderDayAppointmentsContent .appt-time { font-size: .8rem; font-weight: 600; color: var(--bs-secondary-color); white-space: nowrap; }
        #reminderDayAppointmentsContent .appt-actions,
        #reminderDayAppointmentsContent .appt-links { display: flex; justify-content: flex-end; align-items: center; gap: .35rem; flex-wrap: nowrap; }
        #reminderDayAppointmentsContent .appt-side .btn { white-space: nowrap; }
        @media (max-width: 575.98px) {
            #reminderDayAppointmentsContent .appt-row { grid-template-columns: minmax(0, 1fr); }
            #reminderDayAppointmentsContent .appt-side { align-items: flex-start; }
            #reminderDayAppointmentsContent .appt-actions, #reminderDayAppointmentsContent .appt-links { justify-content: flex-start; flex-wrap: wrap; }
        }
        #reminderDayAppointmentsContent .appt-when-done { display: none; }
        #reminderDayAppointmentsContent .appointment-card.is-done { opacity: .6; }
        #reminderDayAppointmentsContent .appointment-card.is-done .appt-when-done { display: inline-flex; }
        #reminderDayAppointmentsContent .appointment-card.is-done .appt-when-open { display: none; }
        @media (max-width: 991.98px) {
            .appt-reminder-dialog { max-width: none; width: auto; margin: .75rem; }
            #appointmentReminderModal .modal-body { padding: .75rem !important; }
            #appointmentReminderModal .appt-cal-row { --bs-gutter-x: .75rem; --bs-gutter-y: .75rem; }
            #appointmentReminderModal .appt-cal-row > [class*="col-"] { height: auto !important; }
            #appointmentReminderModal .appt-cal-head { flex-wrap: wrap; gap: .5rem; padding: .75rem !important; }
            #appointmentReminderModal .appt-cal-nav { width: 100%; justify-content: space-between; }
            #appointmentReminderModal .appt-cal-nav > span { min-width: 0 !important; flex: 1 1 auto; }
            #appointmentReminderModal .appt-cal-body { padding: .5rem !important; }
            #appointmentReminderModal .appt-cal-dow { font-size: .7rem !important; }
            #appointmentReminderModal .appt-cal-grid { gap: 3px !important; }
            #appointmentReminderModal .appt-cal-day { padding: .3rem .1rem !important; min-height: 2.6rem; min-width: 0; justify-content: flex-start !important; }
            #appointmentReminderModal .appt-cal-day > span:first-child { font-size: .95rem !important; line-height: 1.2; }
            #appointmentReminderModal .appt-cal-day .badge { font-size: .65rem !important; margin-top: .15rem !important; }
            #appointmentReminderModal .appt-list-head { flex-wrap: wrap; gap: .5rem; padding: .75rem !important; }
            #appointmentReminderModal .appt-list-head > h6 { flex: 1 1 100%; }
            #appointmentReminderModal .appt-list-head > .input-group { max-width: none !important; flex: 1 1 100%; }
        }
        @media (max-width: 575.98px) {
            .appt-reminder-dialog { margin: .5rem; }
        }
    </style>
    <div class="modal fade" id="appointmentReminderModal" tabindex="-1" aria-labelledby="appointmentReminderModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable appt-reminder-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white border-0">
                    <h5 class="modal-title fw-bold" id="appointmentReminderModalLabel">
                        <i class="bi bi-calendar-event me-2"></i>{{ __('Appointment Calendar (All Menus)') }}
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4" x-data="combinedCalendarApp()">
                    <div class="row g-4 h-100 appt-cal-row">
                        {{-- Left: Monthly Calendar --}}
                        <div class="col-lg-5 col-xl-4 h-100 d-flex flex-column">
                            <div class="card border-0 shadow-sm flex-grow-1 d-flex flex-column">
                                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center border-bottom-0 appt-cal-head">
                                    <h6 class="fw-bold text-dark mb-0"><i class="bi bi-calendar-month me-2"></i>{{ __('Monthly Overview') }}</h6>
                                    <div class="d-flex align-items-center gap-2 appt-cal-nav">
                                        <button class="btn btn-sm btn-light border" @click="prevMonth()"><i class="bi bi-chevron-left"></i></button>
                                        <span class="fw-bold text-uppercase" style="min-width: 120px; text-align: center;" x-text="monthNames[month] + ' ' + year"></span>
                                        <button class="btn btn-sm btn-light border" @click="nextMonth()"><i class="bi bi-chevron-right"></i></button>
                                    </div>
                                </div>
                                <div class="card-body p-3 flex-grow-1 d-flex flex-column appt-cal-body">
                                    <div class="d-grid text-center mb-2 appt-cal-dow" style="grid-template-columns: repeat(7, 1fr); font-size: 0.8rem; font-weight: bold; color: #6c757d;">
                                        <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
                                    </div>
                                    <div class="d-grid flex-grow-1 appt-cal-grid" style="grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 5px; min-height: 0;">
                                        <template x-for="day in days" :key="day.dateStr">
                                            <div
                                                class="border rounded p-2 d-flex flex-column align-items-center justify-content-between position-relative cursor-pointer h-100 appt-cal-day"
                                                :class="{
                                                    'bg-light text-muted': !day.isCurrentMonth,
                                                    'bg-white': day.isCurrentMonth,
                                                    'border-primary bg-primary bg-opacity-10 shadow-sm': day.dateStr === selectedDate,
                                                    'border-info bg-info bg-opacity-10': day.isToday && day.dateStr !== selectedDate
                                                }"
                                                @click="selectDay(day.dateStr)"
                                            >
                                                <span class="fw-bold" style="font-size: 1.1rem;" x-text="day.dayNum"></span>
                                                <template x-if="counts[day.dateStr]">
                                                    <span class="badge bg-danger rounded-pill mt-1" style="font-size: 0.75rem;" x-text="counts[day.dateStr]"></span>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Right: Appointments List --}}
                        <div class="col-lg-7 col-xl-8 h-100 d-flex flex-column">
                            <div class="card border-0 shadow-sm flex-grow-1 d-flex flex-column">
                                <div class="card-header bg-white py-3 border-bottom-0 d-flex justify-content-between align-items-center appt-list-head">
                                    <h6 class="fw-bold text-primary mb-0">
                                        <i class="bi bi-list-check me-2"></i>
                                        <template x-if="!isSearchActive()">
                                            <span>{{ __('Appointments for') }}: <span class="text-dark" x-text="selectedDateFormatted"></span></span>
                                        </template>
                                        <template x-if="isSearchActive()">
                                            <span>{{ __('Search results for') }}: <span class="text-dark" x-text="searchQuery"></span>
                                                <template x-if="selectedDate"><small class="text-muted"> ({{ __('within') }} <span x-text="selectedDateFormatted"></span>)</small></template>
                                            </span>
                                        </template>
                                    </h6>
                                    <div class="input-group" style="max-width: 280px;">
                                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                                        <input type="text" class="form-control border-start-0 bg-light" placeholder="{{ __('Search employer, employee, passport, ID no., province / place...') }}" title="{{ __('Type a province (e.g. Nonthaburi, จ.นนทบุรี, กทม) to see everyone with an appointment there') }}" x-model="searchQuery">
                                    </div>
                                </div>
                                {{-- Selection toolbar — static markup (not part of the
                                     AJAX-swapped day list), so its listeners are wired
                                     once at page load and don't depend on the fetched
                                     partial's own <script> executing (innerHTML-inserted
                                     <script> tags don't auto-run). The checkboxes/preview
                                     buttons inside the swapped content still work because
                                     they're handled by the existing document.body-level
                                     delegated listeners (see layouts/_app_scripts.blade.php). --}}
                                {{-- "Select all" for the cards shown; the tools appear in a floating
                                     bar at the bottom centre once someone is ticked — same as the
                                     other menus (2026-11-19). The bar (#apptBulkBar) is moved to
                                     <body> on load so it sits above this popup. --}}
                                @can('edit-employees')
                                <div class="px-3 py-2 bg-white border-bottom d-flex align-items-center gap-2 flex-wrap">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" id="reminderSelectAllCb">
                                        <label class="form-check-label fw-bold small" for="reminderSelectAllCb">
                                            {{ __('Select All') }} (<span id="reminderSelectedCount">0</span>)
                                        </label>
                                    </div>
                                </div>
                                @endcan
                                <div class="card-body p-0 overflow-auto bg-light position-relative" style="min-height: 300px;">
                                    <div x-show="isLoading" class="position-absolute w-100 h-100 bg-white bg-opacity-75" style="z-index: 10;">
                                        <div class="w-100 h-100 d-flex justify-content-center align-items-center">
                                            <div class="spinner-border text-primary" role="status"></div>
                                        </div>
                                    </div>
                                    <div id="reminderDayAppointmentsContent" class="p-3">
                                        <div x-show="!isLoading && !appointmentsLoaded" class="text-center py-5 text-muted">
                                            <i class="bi bi-calendar-x fs-1 opacity-25"></i>
                                            <p class="mt-2">{{ __('Select a date to view appointments.') }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Combined calendar: floating selection bar (bottom centre, like the other menus' bars) --}}
    @can('edit-employees')
    <div id="apptBulkBar" class="appt-bulk-bar align-items-center gap-2 p-2 bg-body border rounded-pill shadow-lg" style="display: none;">
        <span class="fw-bold small px-2 text-nowrap"><i class="bi bi-check2-square me-1 text-primary"></i>{{ __('Selected') }} (<span id="apptBulkCount">0</span>)</span>
        <div class="vr"></div>
        <div class="dropup">
            <button class="btn btn-sm btn-secondary dropdown-toggle rounded-pill" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-lightning-fill me-1"></i>{{ __('Actions') }}
            </button>
            <ul class="dropdown-menu shadow">
                <li><a class="dropdown-item reminder-action" data-action="advanced-edit" href="#"><i class="bi bi-pencil-square me-2"></i>{{ __('Advanced Edit') }}</a></li>
                <li><a class="dropdown-item reminder-action" data-action="advanced-export" href="#"><i class="bi bi-file-earmark-spreadsheet me-2 text-success"></i>{{ __('Advanced Export') }}</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item reminder-action" data-action="download" href="#"><i class="bi bi-download me-2"></i>{{ __('Download Files') }}</a></li>
                @can('manage-tickets')
                <li><a class="dropdown-item reminder-action" data-action="generate-pdf" href="#"><i class="bi bi-file-earmark-pdf me-2 text-danger"></i>{{ __('Automated PDF') }}</a></li>
                @endcan
            </ul>
        </div>
        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" id="reminderClearBtn">
            <i class="bi bi-x-circle me-1"></i>{{ __('Clear Selection') }}
        </button>
        <button type="button" class="btn btn-sm btn-info text-white rounded-pill" id="apptViewSelectedBtn">
            <i class="bi bi-eye me-1"></i>{{ __('View Selected') }}
        </button>
    </div>
    <style>
        .appt-bulk-bar { position: fixed; left: 50%; bottom: 20px; transform: translateX(-50%); z-index: 1070; max-width: calc(100vw - 24px); flex-wrap: wrap; justify-content: center; }
        /* while the calendar is open, the page's own selection bar stays out of the way */
        body.appt-calendar-open .bulk-action-bar { display: none !important; }
        @media (max-width: 575.98px) {
            .appt-bulk-bar { left: 10px; right: 10px; bottom: 12px; transform: none; max-width: none; border-radius: 1rem !important; justify-content: center; }
            .appt-bulk-bar > .vr { display: none; }
        }
    </style>
    @endcan

    {{-- Self-contained modal + its own @push('scripts') for the column
         picker/submit logic — reused as-is, no extra variables needed. --}}
    @include('employees.modals.advanced_export')

    @push('scripts')
    <script>
        // ── Reminder modal selection toolbar (static — see comment above
        //    the toolbar markup for why this isn't embedded in the AJAX
        //    day-list partial). Mirrors the Automated PDF / Advanced Export
        //    bulk actions already used in production/registration's own
        //    appointment day-list (day_appointments_list.blade.php). ──
        document.addEventListener('DOMContentLoaded', function () {
            const modalEl = document.getElementById('appointmentReminderModal');
            const bar = document.getElementById('apptBulkBar');
            if (!modalEl || !bar) return;
            document.body.appendChild(bar); // above the calendar popup

            const selectAllCb = document.getElementById('reminderSelectAllCb');
            const countSpan = document.getElementById('reminderSelectedCount');
            const barCount = document.getElementById('apptBulkCount');
            const clearBtn = document.getElementById('reminderClearBtn');
            const listContainer = document.getElementById('reminderDayAppointmentsContent');
            const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            const isOpen = () => modalEl.classList.contains('show');

            // the cards currently shown (the search box hides the others)
            const shownBoxes = () => [...listContainer.querySelectorAll('.employee-checkbox')]
                .filter(box => box.closest('.appointment-card')?.offsetParent !== null);

            let bulkChanging = false;
            function syncToolbar() {
                if (bulkChanging) return;
                const ids = window.getGlobalSelectedIds ? window.getGlobalSelectedIds() : [];
                countSpan && (countSpan.textContent = ids.length);
                barCount.textContent = ids.length;
                // hidden while another popup (export / download / view selected …) is open on top
                const otherOpen = [...document.querySelectorAll('.modal.show')].some(m => m !== modalEl);
                bar.style.display = (isOpen() && ids.length && !otherOpen) ? 'flex' : 'none';
                const boxes = shownBoxes();
                if (selectAllCb) {
                    const checked = boxes.filter(b => b.checked).length;
                    selectAllCb.checked = boxes.length > 0 && checked === boxes.length;
                    selectAllCb.indeterminate = checked > 0 && checked < boxes.length;
                }
            }

            // Count AFTER the selection is saved: the global store (layouts/
            // _app_scripts) saves a tick in its own body 'change' listener and
            // then fires 'global-selection-updated'. Listening to 'change' here
            // ran BEFORE that save whenever this listener was first in line, so
            // the counts showed the previous number — tick 1 → 0, tick 3 → 2
            // (2026-11-19). The deferred 'change' hook is only a safety net.
            document.addEventListener('global-selection-updated', syncToolbar);
            document.body.addEventListener('change', function (e) {
                if (e.target.classList && e.target.classList.contains('employee-checkbox')) setTimeout(syncToolbar, 0);
            });
            modalEl.addEventListener('shown.bs.modal', function () { document.body.classList.add('appt-calendar-open'); syncToolbar(); });
            modalEl.addEventListener('hidden.bs.modal', function () { document.body.classList.remove('appt-calendar-open'); bar.style.display = 'none'; });
            document.addEventListener('shown.bs.modal', function (e) { if (e.target !== modalEl) syncToolbar(); });
            document.addEventListener('hidden.bs.modal', function (e) { if (e.target !== modalEl) syncToolbar(); });
            // a newly loaded day / search result: tick the people already selected
            new MutationObserver(function () {
                const ids = new Set((window.getGlobalSelectedIds ? window.getGlobalSelectedIds() : []).map(String));
                listContainer.querySelectorAll('.employee-checkbox').forEach(b => { b.checked = ids.has(String(b.value)); });
                syncToolbar();
            }).observe(listContainer, { childList: true, subtree: true });

            // Select All: decide the target ONCE, then tick/untick every card shown.
            // (Before, each tick re-synced this checkbox mid-loop and the rest of
            // the loop read that new value — so it only ever selected one or two.)
            selectAllCb && selectAllCb.addEventListener('change', function () {
                const target = selectAllCb.checked;
                bulkChanging = true;
                try {
                    shownBoxes().forEach(function (box) {
                        if (box.checked !== target) {
                            box.checked = target;
                            box.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    });
                } finally {
                    bulkChanging = false;
                }
                syncToolbar();
            });

            clearBtn.addEventListener('click', function () {
                if (window.clearGlobalSelection) window.clearGlobalSelection();
                listContainer.querySelectorAll('.employee-checkbox').forEach(function (box) { box.checked = false; });
                syncToolbar();
            });
            document.getElementById('apptViewSelectedBtn').addEventListener('click', function () {
                if (window.openViewSelectedModal) window.openViewSelectedModal();
            });

            function postForm(action, fields, ids, idName) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = action;
                [['_token', csrfToken]].concat(fields).forEach(function ([n, v]) {
                    const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; form.appendChild(i);
                });
                ids.forEach(function (id) {
                    const i = document.createElement('input'); i.type = 'hidden'; i.name = idName; i.value = id; form.appendChild(i);
                });
                document.body.appendChild(form);
                form.submit();
            }

            // Same tools as the menus' own selection bars (e.g. Workflow).
            document.querySelectorAll('.reminder-action').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    const action = this.dataset.action;
                    const ids = window.getGlobalSelectedIds ? window.getGlobalSelectedIds() : [];
                    if (!ids.length) return;

                    if (action === 'advanced-edit') {
                        postForm('{{ route('employees.bulk_edit.select_fields', [], false) }}', [['redirect_to', window.location.href]], ids, 'employee_ids[]');
                    } else if (action === 'generate-pdf') {
                        postForm('{{ route('admin.pdf-templates.generate.modal', [], false) }}', [['redirect_url', window.location.href]], ids, 'employees[]');
                    } else if (action === 'download') {
                        if (window.openBulkDownloadModal) window.openBulkDownloadModal(ids);
                    } else if (action === 'advanced-export') {
                        // some pages carry their own copy of this popup too — fill the copy we open
                        const exportModal = document.getElementById('advancedExportModal');
                        if (!exportModal) return;
                        const el = exportModal.querySelector('#export_employee_ids');
                        const src = exportModal.querySelector('#export_source_menu');
                        if (el) el.value = JSON.stringify(ids);
                        if (src) src.value = 'appointment_reminder';
                        // last in the page so it opens above the calendar (same layer)
                        document.body.appendChild(exportModal);
                        bootstrap.Modal.getOrCreateInstance(exportModal).show();
                    }
                });
            });
        });

        // ── Combined calendar: work in place (2026-11-10) ─────────────────
        // Edit the employee and mark the appointment done straight from the
        // list, like each menu's own calendar. Delegated on the static list
        // container, so day lists and cross-date search results both work.
        (function () {
            const T = {!! json_encode([
                'done' => __('Appointment marked as done'),
                'reopened' => __('Appointment reopened'),
                'error' => __('Could not save. Please try again.'),
            ], JSON_UNESCAPED_UNICODE) !!};
            const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
            let editKit = null; // pages without an edit popup get it the first time Edit is pressed

            // Run the edit popup's scripts as if the page had just loaded
            // (their DOMContentLoaded set-up runs right away), without touching
            // anything else on the page.
            function loadEditKit() {
                if (typeof window.openEditEmployeeModal === 'function') return Promise.resolve();
                if (editKit) return editKit;
                editKit = fetch(@json(route('appointments.edit-kit')), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
                    .then(html => {
                        const box = document.createElement('div');
                        box.innerHTML = html;
                        const scripts = [...box.querySelectorAll('script')];
                        scripts.forEach(s => s.remove());
                        while (box.firstChild) document.body.appendChild(box.firstChild);
                        const origAdd = document.addEventListener;
                        document.addEventListener = function (type, fn, opts) {
                            if (type === 'DOMContentLoaded') { try { fn.call(document, new Event('DOMContentLoaded')); } catch (e) { console.error(e); } return; }
                            return origAdd.call(this, type, fn, opts);
                        };
                        try {
                            scripts.forEach(old => {
                                const s = document.createElement('script');
                                [...old.attributes].forEach(a => s.setAttribute(a.name, a.value));
                                s.textContent = old.textContent;
                                document.body.appendChild(s);
                            });
                        } finally {
                            document.addEventListener = origAdd;
                        }
                        if (typeof window.openEditEmployeeModal !== 'function') throw new Error('edit popup not available');
                    })
                    .catch(e => { editKit = null; throw e; });
                return editKit;
            }

            document.addEventListener('click', function (e) {
                const list = e.target.closest('#reminderDayAppointmentsContent');
                if (!list) return;
                const card = e.target.closest('.appointment-card');
                if (!card) return;

                const editBtn = e.target.closest('[data-appt-edit]');
                if (editBtn) {
                    const empId = card.dataset.apptEmployee;
                    editBtn.disabled = true;
                    loadEditKit()
                        .then(() => {
                            // Menus keep their edit popup inside the page content, which sits
                            // below this calendar — lift it to the top level so it opens above.
                            const editModal = document.getElementById('editEmployeeModal');
                            if (editModal && editModal.parentElement !== document.body) document.body.appendChild(editModal);
                            window.__apptEditFromCalendar = true;
                            window.openEditEmployeeModal(parseInt(empId, 10));
                        })
                        .catch(() => { window.open('/employees/' + empId + '/edit', '_blank'); })
                        .finally(() => { editBtn.disabled = false; });
                    return;
                }

                const doneBtn = e.target.closest('[data-appt-done]');
                if (doneBtn) {
                    const done = doneBtn.dataset.apptDone === '1';
                    doneBtn.disabled = true;
                    fetch(@json(route('appointments.complete')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                        body: JSON.stringify({
                            source: card.dataset.apptSource,
                            employee_id: card.dataset.apptEmployee || null,
                            resolution_tab_id: card.dataset.apptTab || null,
                            item_id: card.dataset.apptItem || null,
                            done: done,
                        }),
                    })
                        .then(r => r.json().then(d => ({ ok: r.ok, d })))
                        .then(({ ok, d }) => {
                            if (!ok || !d.success) throw new Error(d.message || T.error);
                            card.classList.toggle('is-done', done);
                            if (window.appToast) appToast(done ? T.done : T.reopened, 'success');
                            window.dispatchEvent(new CustomEvent('appointment-updated'));
                        })
                        .catch(err => { if (window.appAlert) appAlert(err.message || T.error); })
                        .finally(() => { doneBtn.disabled = false; });
                }
            });

            // Back from the edit popup opened here → refresh the list (names, dates may have changed).
            document.addEventListener('hidden.bs.modal', function (e) {
                if (e.target.id !== 'editEmployeeModal' || !window.__apptEditFromCalendar) return;
                window.__apptEditFromCalendar = false;
                const cal = document.getElementById('appointmentReminderModal');
                if (cal && cal.classList.contains('show')) window.dispatchEvent(new CustomEvent('appointment-list-refresh'));
            });
        })();

        function combinedCalendarApp() {
            return {
                month: new Date().getMonth(),
                year: new Date().getFullYear(),
                monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
                days: [],
                counts: {},
                selectedDate: null,
                selectedDateFormatted: '',
                isLoading: false,
                appointmentsLoaded: false,
                searchQuery: '',
                searchMode: 'auto', // 'auto' = a province name searches the appointment place; 'text' = plain words

                init() {
                    this.generateCalendar();
                    this.fetchCounts();

                    // "Mark Completed" / "Undo" in a card: the day's count follows.
                    window.addEventListener('appointment-updated', () => this.fetchCounts());
                    // Back from editing an employee: show the list again with the saved data.
                    window.addEventListener('appointment-list-refresh', () => {
                        if (this.isSearchActive()) {
                            this.runSearch(); // same words, same mode (place / text)
                        } else if (this.selectedDate) {
                            this.openDay(this.selectedDate, true);
                        }
                    });

                    // Reopened from the top-bar button: show what is current now
                    // (appointments may have changed since the page was loaded).
                    document.getElementById('appointmentReminderModal').addEventListener('show.bs.modal', (e) => {
                        if (e.target.id !== 'appointmentReminderModal') return;
                        this.fetchCounts();
                        if (this.selectedDate) this.openDay(this.selectedDate);
                    });

                    // Typing here searches EVERY upcoming appointment across
                    // all 3 sources/all dates (not just the currently-open
                    // day) — matches employer/employee name, passport, ID
                    // no., RA no., etc. — and groups the results by date so
                    // every date an employer/employee has an appointment on
                    // shows at a glance. Clearing the box goes back to
                    // whichever single day was last selected (or the
                    // "select a date" placeholder if none yet).
                    // Province / place (2026-11-30): words that name a province search the
                    // appointment place only (the server decides); the link in the result
                    // banner switches to a plain text search and back.
                    document.getElementById('reminderDayAppointmentsContent').addEventListener('click', (e) => {
                        const b = e.target.closest('[data-appt-search-mode]');
                        if (!b) return;
                        this.searchMode = b.dataset.apptSearchMode === 'text' ? 'text' : 'auto';
                        this.runSearch();
                    });
                    this.$watch('searchQuery', (value) => {
                        clearTimeout(this._searchDebounce);
                        this.searchMode = 'auto'; // new words: let the server recognise a province again
                        const q = value.trim();
                        if (q.length < 2) {
                            this._searchSeq = (this._searchSeq || 0) + 1; // an answer still on its way is dropped
                            if (this.selectedDate) {
                                this.openDay(this.selectedDate, true);
                            } else {
                                document.getElementById('reminderDayAppointmentsContent').innerHTML =
                                    '<div class="text-center py-5 text-muted"><i class="bi bi-calendar-x fs-1 opacity-25"></i><p class="mt-2">{{ __('Select a date to view appointments.') }}</p></div>';
                                this.appointmentsLoaded = false;
                            }
                            return;
                        }
                        this._searchDebounce = setTimeout(() => this.runSearch(), 300);
                    });
                },

                runSearch() {
                    const q = this.searchQuery.trim();
                    if (q.length < 2) return;
                    // only the newest answer is shown: typing fast, an older (slower)
                    // answer must not replace the results of what is in the box now
                    const seq = this._searchSeq = (this._searchSeq || 0) + 1;
                    this.isLoading = true;
                    this.appointmentsLoaded = true;
                    // a date selected on the calendar (2026-12-02) narrows the search to that
                    // one day — no date selected searches every upcoming appointment as before.
                    const dateParam = this.selectedDate ? `&date=${this.selectedDate}` : '';
                    fetch(`{{ route('appointments.search') }}?q=${encodeURIComponent(q)}&mode=${this.searchMode}${dateParam}`, { headers: { 'Accept': 'application/json' } })
                        .then(res => { if (!res.ok) throw new Error(res.status); return res.json(); })
                        .then(data => {
                            if (seq !== this._searchSeq) return;
                            document.getElementById('reminderDayAppointmentsContent').innerHTML = data.html;
                            this.isLoading = false;
                        })
                        .catch(() => {
                            if (seq !== this._searchSeq) return;
                            this.isLoading = false;
                            if (window.appToast) appToast('{{ __('Could not search. Please try again.') }}', 'error');
                        });
                },

                isSearchActive() {
                    return this.searchQuery.trim().length >= 2;
                },

                prevMonth() {
                    if (this.month === 0) { this.month = 11; this.year--; } else { this.month--; }
                    this.generateCalendar();
                    this.fetchCounts();
                },

                nextMonth() {
                    if (this.month === 11) { this.month = 0; this.year++; } else { this.month++; }
                    this.generateCalendar();
                    this.fetchCounts();
                },

                generateCalendar() {
                    const firstDay = new Date(this.year, this.month, 1);
                    const lastDay = new Date(this.year, this.month + 1, 0);
                    const daysInMonth = lastDay.getDate();
                    const startingDay = firstDay.getDay();

                    let calendarDays = [];

                    const prevMonthLastDay = new Date(this.year, this.month, 0).getDate();
                    for (let i = startingDay - 1; i >= 0; i--) {
                        let d = prevMonthLastDay - i;
                        let pm = this.month - 1, py = this.year;
                        if (pm < 0) { pm = 11; py--; }
                        calendarDays.push({ dayNum: d, isCurrentMonth: false, isToday: false, dateStr: `${py}-${String(pm+1).padStart(2,'0')}-${String(d).padStart(2,'0')}` });
                    }

                    const today = new Date();
                    for (let i = 1; i <= daysInMonth; i++) {
                        const isToday = (i === today.getDate() && this.month === today.getMonth() && this.year === today.getFullYear());
                        calendarDays.push({ dayNum: i, isCurrentMonth: true, isToday, dateStr: `${this.year}-${String(this.month+1).padStart(2,'0')}-${String(i).padStart(2,'0')}` });
                    }

                    const remaining = 42 - calendarDays.length;
                    for (let i = 1; i <= remaining; i++) {
                        let nm = this.month + 1, ny = this.year;
                        if (nm > 11) { nm = 0; ny++; }
                        calendarDays.push({ dayNum: i, isCurrentMonth: false, isToday: false, dateStr: `${ny}-${String(nm+1).padStart(2,'0')}-${String(i).padStart(2,'0')}` });
                    }

                    this.days = calendarDays;
                },

                fetchCounts() {
                    fetch(`{{ route('appointments.calendar') }}?month=${this.month + 1}&year=${this.year}`)
                        .then(res => res.json())
                        .then(data => { this.counts = data; });
                },

                openDay(dateStr, keepSearch) {
                    this.selectedDate = dateStr;
                    this.selectedDateFormatted = this.formatSelectedDate(dateStr);
                    this.isLoading = true;
                    this.appointmentsLoaded = true;

                    fetch(`{{ route('appointments.by-date') }}?date=${dateStr}`)
                        .then(res => res.json())
                        .then(data => {
                            document.getElementById('reminderDayAppointmentsContent').innerHTML = data.html;
                            this.isLoading = false;
                            if (!keepSearch) this.searchQuery = '';
                        })
                        .catch(() => { this.isLoading = false; });
                },

                formatSelectedDate(dateStr) {
                    const d = new Date(dateStr);
                    return d.toLocaleDateString('{{ app()->getLocale() }}', { day: 'numeric', month: 'short', year: 'numeric' });
                },

                // Clicking the calendar grid (2026-12-02): first click filters to that date
                // (layer 1); clicking the SAME date again clears it (back to "no date
                // selected"). Typing in the search box then filters WITHIN the selected date
                // only; with no date selected, the search still spans every upcoming
                // appointment as before.
                selectDay(dateStr) {
                    if (this.selectedDate === dateStr) {
                        this.selectedDate = null;
                        this.selectedDateFormatted = '';
                        if (this.isSearchActive()) {
                            this.runSearch();
                        } else {
                            document.getElementById('reminderDayAppointmentsContent').innerHTML =
                                '<div class="text-center py-5 text-muted"><i class="bi bi-calendar-x fs-1 opacity-25"></i><p class="mt-2">{{ __('Select a date to view appointments.') }}</p></div>';
                            this.appointmentsLoaded = false;
                        }
                        return;
                    }
                    this.selectedDate = dateStr;
                    this.selectedDateFormatted = this.formatSelectedDate(dateStr);
                    if (this.isSearchActive()) {
                        this.runSearch();
                    } else {
                        this.openDay(dateStr, true);
                    }
                }
            };
        }
    </script>
    @endpush
    @endcan

    {{-- Notification Summary Modal — pops up on the Welcome page right
         after the appointment calendar modal above closes (see the
         chaining script in resources/views/index.blade.php). Body is
         filled by JS via notifications.popup-summary (NotificationHelper::
         getPopupSummary()); gated the same double condition (SuperAdmin
         toggle + permission) as the sidebar's own Notifications link. --}}
    @if(\App\Facades\SuperAdmin::isVisible('notifications'))
    @can('view-notifications')
    <div class="modal fade" id="notificationSummaryModal" tabindex="-1" aria-labelledby="notificationSummaryModalLabel" aria-hidden="true"
        data-summary-url="{{ route('notifications.popup-summary') }}"
        data-label-overdue="{{ __('Overdue by :n days') }}"
        data-label-remaining="{{ __(':n days left') }}"
        data-label-empty="{{ __('No notifications right now.') }}">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white border-0">
                    <h5 class="modal-title fw-bold" id="notificationSummaryModalLabel">
                        <i class="bi bi-bell-fill me-2"></i>{{ __('Notifications requiring action') }}
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3" id="notificationSummaryModalBody">
                    <div class="d-flex justify-content-center align-items-center py-5">
                        <div class="spinner-border text-danger" role="status"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="{{ route('notifications.index') }}" class="btn btn-danger">{{ __('View All') }}</a>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                </div>
            </div>
        </div>
    </div>
    @endcan
    @endif

    {{-- Toast Notification Container --}}
    <div class="toast-container position-fixed top-0 end-0 p-3">
        <div id="liveToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header">
                <i class="bi bi-check-circle-fill rounded me-2 text-success"></i>
                <strong class="me-auto">{{ __('Notification') }}</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body" id="toast-body-content">
                </div>
        </div>
    </div>

    {{-- Chat Widget Component --}}
    {{-- internal chat: hidden since 2026-12-21 (owner) — Super Admin → menu settings → Internal Chat to bring it back --}}
    @if(\App\Facades\SuperAdmin::isVisible('internal_chat'))
    @include('components.chat-widget')
    @endif

    {{-- ผู้ช่วย AI (ปุ่มลอยมุมขวาล่าง — เฉพาะผู้มีสิทธิ์ use-ai-assistant) --}}
    @include('partials._ai_assistant')

    {{-- Document Scanner Component (Global) --}}
    @include('components.document-scanner')

    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/central-delete-handler.js', 'resources/js/duplicate-check.js'])
    <script src="{{ asset('js/financial-security.js') }}?v={{ @filemtime(public_path('js/financial-security.js')) }}"></script>
    <script src="{{ asset('js/live-search-filter.js') }}?v={{ @filemtime(public_path('js/live-search-filter.js')) }}"></script>
    {{-- Tick-order checkboxes (Advanced Export / Edit / Download) --}}
    <script>window.OrderedChecksText = {!! json_encode([
        'confirmTitle' => __('Change order no. :n?'),
        'confirmText' => __('Remove ":label" from no. :n — the next item you tick becomes no. :n.'),
        'confirmOk' => __('Yes, choose no. :n again'),
        'pending' => __('Tick the item for no. :n'),
        'order' => __('Order'),
        'none' => __('Tick items in the order you want them.'),
    ], JSON_UNESCAPED_UNICODE) !!};</script>
    <script src="{{ asset('js/ordered-checks.js') }}?v={{ @filemtime(public_path('js/ordered-checks.js')) }}"></script>
    {{-- Job History popup filters (partials/_history_panel) --}}
    <script src="{{ asset('js/history-filter.js') }}?v={{ @filemtime(public_path('js/history-filter.js')) }}"></script>
    {{-- Come back to the same place after an action that reloads the page (public/js/keep-position.js) --}}
    <script src="{{ asset('js/keep-position.js') }}?v={{ @filemtime(public_path('js/keep-position.js')) }}"></script>
    <script>window.NAT_I18N = {!! json_encode(['Recent' => __('Recently selected'), 'Main' => __('Main nationalities'), 'All' => __('All nationalities'), 'None' => __('No matching nationality'), 'Placeholder' => __('Type to search nationality...')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};</script>
    <script src="{{ asset('js/nationality-select.js') }}?v={{ @filemtime(public_path('js/nationality-select.js')) }}"></script>

    <script>
    // Global Drag Helper
    window.startDragGlobal = function(e, type, data) {
        const payload = {
            type: type,
            title: data.name || data.title || 'Item',
            subtitle: data.subtitle || data.code || '',
            url: data.url || window.location.href,
            source_menu: data.source_menu || document.title, // Default to page title if not provided
            ...data
        };
        e.dataTransfer.effectAllowed = 'copy';
        const jsonPayload = JSON.stringify(payload);
        e.dataTransfer.setData('application/json', jsonPayload);
        e.dataTransfer.setData('text/plain', jsonPayload); // Fallback for broader compatibility
        // Other apps (LINE, e-mail …) read text/plain — give them readable
        // text instead of JSON. In-app drop targets read application/json.
        if (window.ShareCard) {
            try { window.ShareCard.decorateDrag(e, type, data); } catch (err) { console.error(err); }
        }
    }

    // Register PWA Service Worker & Push Subscription
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js')
                .then(registration => {
                    console.log('ServiceWorker registration successful with scope: ', registration.scope);
                    initializePushSubscription(registration);
                })
                .catch(err => {
                    console.log('ServiceWorker registration failed: ', err);
                });
        });
    }

    // Helper to convert VAPID key
    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding)
            .replace(/\-/g, '+')
            .replace(/_/g, '/');

        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);

        for (let i = 0; i < rawData.length; ++i) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        return outputArray;
    }

    function initializePushSubscription(registration) {
        // Check if push is supported
        if (!('PushManager' in window)) {
            console.log('Push messaging isn\'t supported.');
            return;
        }

        // Check permission state
        if (Notification.permission === 'denied') {
            console.log('The user has blocked notifications.');
            return;
        }

        // We can request permission here, or let the user click a button.
        // For PWA experience, we often ask on load or interaction.
        // Let's ask on load for now as per requirement "like a modern app".

        // Use a dummy VAPID public key if we don't have a real one yet from .env
        // In a real scenario, this comes from config.
        // I will use a placeholder or check if one is injected.
        const vapidPublicKey = '{{ config('services.webpush.public_key', 'BCmti7ScwxxVAlB7WAzMMSiwV4-D1_5z509i546e4k7e4k7e4k7e4k7e4k7e4k7e4k7e4k7e4k7e4k7e4k4') }}';

        // If key is invalid placeholder, we can't really subscribe securely, but we'll try standard subscribe
        // For local testing without VAPID, push might not work fully in all browsers.

        // Ideally:
        const convertedVapidKey = urlBase64ToUint8Array(vapidPublicKey);

        // Check if already subscribed
        registration.pushManager.getSubscription()
            .then(function(subscription) {
                if (subscription) {
                    console.log('User is already subscribed:', subscription);
                    sendSubscriptionToBackEnd(subscription);
                    return subscription;
                }

                return registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: convertedVapidKey
                });
            })
            .then(function(subscription) {
                if (subscription) {
                    console.log('User is subscribed:', subscription);
                    sendSubscriptionToBackEnd(subscription);
                }
            })
            .catch(function(err) {
                console.log('Failed to subscribe the user: ', err);
            });
    }

    function sendSubscriptionToBackEnd(subscription) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        fetch('{{ route('push.subscribe') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify(subscription)
        })
        .then(function(response) {
            if (!response.ok) {
                throw new Error('Bad status code from server.');
            }
            return response.json();
        })
        .then(function(responseData) {
            if (!responseData.success) {
                throw new Error('Bad response from server.');
            }
        });
    }
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const renewModal = document.getElementById('renewNotificationModal');
            if (renewModal) {
                renewModal.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    const notificationId = button.getAttribute('data-notification-id');
                    const notificationType = button.getAttribute('data-notification-type');

                    const form = document.getElementById('renew-form');
                    const modalTitle = document.getElementById('renewModalLabel');
                    const pinkCardGroup = document.getElementById('pink_card_number_group');
                    const dueDateGroup = document.getElementById('new_due_date_group');
                    const dueDateInput = document.getElementById('new_due_date');
                    const attachmentLabel = document.getElementById('attachment_label');
                    const attachmentInput = document.getElementById('attachment');
                    const pinkCardInput = document.getElementById('pink_card_number');

                    // Reset Fields
                    pinkCardGroup.classList.add('d-none');
                    dueDateGroup.classList.remove('d-none');
                    dueDateInput.required = true;
                    pinkCardInput.required = false;
                    attachmentInput.required = false; // Default
                    attachmentLabel.textContent = '{{ __('Attach document (if any)') }}:';

                    if(notificationId) {
                        form.action = `/notifications/${notificationId}/renew`;
                    }

                    // Adjust modal based on type
                    if (notificationType === 'pink_card_missing') {
                        modalTitle.textContent = 'อัพเดตข้อมูลบัตรชมพู';
                        pinkCardGroup.classList.remove('d-none');
                        pinkCardInput.required = true;
                        dueDateGroup.classList.add('d-none');
                        dueDateInput.required = false;
                        attachmentLabel.innerHTML = 'แนบไฟล์บัตรชมพู <span class="text-danger">*</span>';
                        attachmentInput.required = true;
                    } else if (notificationType === 'residence_permit_missing') {
                        modalTitle.textContent = 'อัพเดตใบแจ้งที่พักอาศัย';
                        dueDateGroup.classList.add('d-none');
                        dueDateInput.required = false;
                        attachmentLabel.innerHTML = 'แนบไฟล์ใบแจ้งที่พักอาศัย <span class="text-danger">*</span>';
                        attachmentInput.required = true;
                    } else {
                        modalTitle.textContent = '{{ __('Renew Notification') }}';
                    }
                });
            }

            const cancelModal = document.getElementById('cancelNotificationModal');
            if (cancelModal) {
                cancelModal.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    const notificationId = button.getAttribute('data-notification-id');
                    const form = document.getElementById('cancel-form');
                    if(notificationId) {
                        form.action = `/notifications/${notificationId}/cancel`;
                    }
                });
            }
        });
    </script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const jobOwnerModalEl = document.getElementById('jobOwnerModal');
        if (!jobOwnerModalEl) return;

        const jobOwnerModal = new bootstrap.Modal(jobOwnerModalEl);
        const jobOwnerList = document.getElementById('jobOwnerList');
        const newJobOwnerNameInput = document.getElementById('newJobOwnerName');
        const saveNewJobOwnerBtn = document.getElementById('saveNewJobOwnerBtn');
        const jobOwnerError = document.getElementById('jobOwnerError');
        const mainJobOwnerSelect = document.getElementById('job_owner_id');
        const deleteJobOwnerBtn = document.getElementById('deleteJobOwnerBtn');

        // --- Main Logic ---

        // 1. Open Modal: Fetch and display all current job owners
        jobOwnerModalEl.addEventListener('show.bs.modal', function () {
            fetchJobOwners();
        });

        // 2. Add Owner: Handle click on "Save New Owner" button
        saveNewJobOwnerBtn.addEventListener('click', function () {
            const name = newJobOwnerNameInput.value.trim();
            if (!name) {
                showError('{{ __('Please enter job owner name') }}');
                return;
            }

            fetch('{{ route('job-owners.store') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ name: name })
            })
            .then(response => {
                if (!response.ok) {
                    return response.json().then(err => { throw err; });
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Add to modal list
                    appendOwnerToList(data.jobOwner);
                    // Add to main dropdown and select it
                    if (mainJobOwnerSelect) {
                        const newOption = new Option(data.jobOwner.name, data.jobOwner.id, true, true);
                        mainJobOwnerSelect.add(newOption, null);
                    }
                    newJobOwnerNameInput.value = '';
                    hideError();
                }
            })
            .catch(error => {
                if (error.errors && error.errors.name) {
                    showError(error.errors.name[0]);
                } else {
                    showError('{{ __('Error saving') }}');
                }
            });
        });

        // 3. Delete Owner: Handle clicks on delete icons in the modal
        jobOwnerList.addEventListener('click', function(e) {
            if (e.target.classList.contains('delete-job-owner-icon')) {
                const ownerId = e.target.dataset.id;
                appConfirm('{{ __('Are you sure you want to delete this job owner?') }}', { danger: true }).then((confirmed) => { if (confirmed) {
                    deleteOwner(ownerId);
                } });
            }
        });

        // 4. Delete selected owner from the main form
        if (deleteJobOwnerBtn && mainJobOwnerSelect) {
            deleteJobOwnerBtn.addEventListener('click', function() {
                const selectedOwnerId = mainJobOwnerSelect.value;
                if (selectedOwnerId && selectedOwnerId !== '--- เลือกเจ้าของงาน ---') { // Note: This check might be fragile if translation changes, using ID is better but logic is based on value
                     appConfirm('{{ __('Are you sure you want to delete this job owner?') }}', { danger: true }).then((confirmed) => { if (confirmed) {
                        deleteOwner(selectedOwnerId);
                    } });
                } else {
                    alert('{{ __('Please select a job owner to delete') }}');
                }
            });
        }


        // --- Helper Functions ---

        function fetchJobOwners() {
            jobOwnerList.innerHTML = '<li class="list-group-item text-muted">{{ __('Loading...') }}</li>';
            fetch('{{ route('job-owners.index') }}')
                .then(response => response.json())
                .then(data => {
                    jobOwnerList.innerHTML = '';
                    if (data.length === 0) {
                        jobOwnerList.innerHTML = '<li class="list-group-item text-muted">{{ __('No job owner data') }}</li>';
                    } else {
                        data.forEach(owner => appendOwnerToList(owner));
                    }
                });
        }

        function appendOwnerToList(owner) {
             // Check if "no data" placeholder exists and remove it
            const placeholder = jobOwnerList.querySelector('.text-muted');
            if (placeholder) {
                placeholder.parentElement.innerHTML = '';
            }
            const li = document.createElement('li');
            li.className = 'list-group-item d-flex justify-content-between align-items-center';
            li.id = `job-owner-${owner.id}`;
            li.textContent = owner.name;
            const deleteIcon = document.createElement('i');
            deleteIcon.className = 'bi bi-trash-fill text-danger delete-job-owner-icon';
            deleteIcon.style.cursor = 'pointer';
            deleteIcon.dataset.id = owner.id;
            li.appendChild(deleteIcon);
            jobOwnerList.appendChild(li);
        }

        function deleteOwner(ownerId) {
            fetch(`/job-owners/${ownerId}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Remove from modal list
                    const listItem = document.getElementById(`job-owner-${ownerId}`);
                    if (listItem) listItem.remove();

                    // Remove from main dropdown
                    if (mainJobOwnerSelect) {
                        const optionToRemove = mainJobOwnerSelect.querySelector(`option[value='${ownerId}']`);
                        if (optionToRemove) optionToRemove.remove();
                    }
                } else {
                    alert(data.message || '{{ __('Cannot delete') }}');
                }
            });
        }

        function showError(message) {
            jobOwnerError.textContent = message;
            jobOwnerError.style.display = 'block';
            newJobOwnerNameInput.classList.add('is-invalid');
        }

        function hideError() {
            jobOwnerError.textContent = '';
            jobOwnerError.style.display = 'none';
            newJobOwnerNameInput.classList.remove('is-invalid');
        }
    });
    </script>
    <script>
    function showToast(message, type = 'success') {
        const toastEl = document.getElementById('liveToast');
        const toastBody = document.getElementById('toast-body-content');
        const toastIcon = toastEl.querySelector('.toast-header i');

        // Reset classes
        toastIcon.className = 'rounded me-2';

        if (type === 'success') {
            toastIcon.classList.add('bi', 'bi-check-circle-fill', 'text-success');
        } else if (type === 'danger') {
            toastIcon.classList.add('bi', 'bi-exclamation-triangle-fill', 'text-danger');
        }

        toastBody.textContent = message;
        const toast = new bootstrap.Toast(toastEl);
        toast.show();
    }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @include('partials._ui_theme_scripts')
    @include('partials._return_to_spot')
    @include('partials._attach_ui')
    @if(auth()->check() && (auth()->user()->can('create-employee-expenses') || auth()->user()->can('manage-expense-claims') || auth()->user()->can('approve-expense-claims') || auth()->user()->can('view-finance')))
        @include('employee_expenses._global')
    @endif
    @include('partials._session_heartbeat')
    @auth
        @include('partials._share_card_scripts')
        @include('partials._job_steps_popup')
        @include('partials._operator_picker')
        @include('partials._record_tabs', ['part' => 'scripts'])
        @include('partials._employee_tiles', ['part' => 'scripts'])
    @endauth
    <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

    <!-- Flatpickr JS -->
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://npmcdn.com/flatpickr/dist/l10n/th.js"></script>
    {{-- Type 09062026 → 09/06/2026 in every date picker (public/js/date-autoslash.js) --}}
    <script>window.DateAutoSlashText = {!! json_encode(['invalid' => __('Invalid date — please check the day and month')], JSON_UNESCAPED_UNICODE) !!};</script>
    <script src="{{ asset('js/date-autoslash.js') }}?v={{ @filemtime(public_path('js/date-autoslash.js')) }}"></script>
    {{-- Date boxes: reset really clears them, and what is shown is what gets saved (public/js/date-form-sync.js) --}}
    <script src="{{ asset('js/date-form-sync.js') }}?v={{ @filemtime(public_path('js/date-form-sync.js')) }}"></script>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        // Function to initialize Flatpickr on a given element
        function initFlatpickr(element) {
            if (element._flatpickr) return; // Already initialized

            // Check if element is readonly or disabled, if so, we might want to respect that
            // Flatpickr handles this automatically usually.

            flatpickr(element, {
                locale: 'th',
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: 'd/m/Y',
                allowInput: true,
                disableMobile: true, // Force Flatpickr UI on mobile for consistency
                onChange: function(selectedDates, dateStr, instance) {
                    // Dispatch native input event for frameworks like Alpine.js or Vue
                    // and 'change' event for standard listeners
                    instance.element.dispatchEvent(new Event('input', {bubbles: true}));
                    instance.element.dispatchEvent(new Event('change', {bubbles: true}));
                }
            });
        }

        // 1. Initialize on existing elements
        const dateInputs = document.querySelectorAll('input[type="date"], input.js-flatpickr');
        dateInputs.forEach(input => initFlatpickr(input));

        // 2. Observe for new elements (e.g. via Alpine or AJAX)
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                mutation.addedNodes.forEach(function(node) {
                    if (node.nodeType === 1) { // Element node
                        if (node.tagName === 'INPUT' && node.type === 'date') {
                            initFlatpickr(node);
                        } else if (node.querySelectorAll) {
                             // Check children
                            const inputs = node.querySelectorAll('input[type="date"]');
                            inputs.forEach(input => initFlatpickr(input));
                        }
                    }
                });
            });
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    });
    </script>

    @include('components.download-modals')
    @include('partials.background-removal-scripts')
    @include('partials.photo-editor-tools')
    @include('partials.view_selected_modal')
    {{-- Stop forms whose files exceed the server's upload limits (public/js/upload-size-guard.js) --}}
    @php
        $iniBytes = function ($v) {
            $v = trim((string) $v);
            if ($v === '' || $v === '-1' || $v === '0') return 0;
            $n = (float) $v;
            return (int) match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
        };
    @endphp
    <script>window.UploadLimits = {!! json_encode([
        'file' => $iniBytes(ini_get('upload_max_filesize')),
        'post' => $iniBytes(ini_get('post_max_size')),
        'textTitle' => __('File too large'),
        'textFile' => __('These files are larger than :max each and cannot be uploaded: :files'),
        'textTotal' => __('The files together are :total — the limit for one save is :max. Save fewer files at a time.'),
    ], JSON_UNESCAPED_UNICODE) !!};</script>
    <script src="{{ asset('js/upload-size-guard.js') }}?v={{ @filemtime(public_path('js/upload-size-guard.js')) }}"></script>
    <script>window.MobileTableCardsText = {!! json_encode(['selectAll' => __('Select all')], JSON_UNESCAPED_UNICODE) !!};</script>
    <script src="{{ asset('js/mobile-table-cards.js') }}?v={{ @filemtime(public_path('js/mobile-table-cards.js')) }}"></script>
    @include('partials._duplicate_field_check')
    @stack('scripts')

{{-- Global: Clean up stale Bootstrap modal backdrops that get stuck due to CSS display:none hack --}}
@include('layouts._app_scripts')

</body>
</html>
