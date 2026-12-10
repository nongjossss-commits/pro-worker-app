<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Basic browser protections on every page (security audit 2026-12-01):
 *  - no other site may show our pages inside a frame (click-jacking) — our own pages still can;
 *  - the browser must not guess file types (an uploaded file can't turn into a script);
 *  - links to other sites don't carry our addresses (which may hold ids) along;
 *  - over HTTPS: stay on HTTPS (HSTS).
 * A full Content-Security-Policy needs the pages' inline scripts reworked first — later.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;
        if (! $h->has('X-Frame-Options')) {
            $h->set('X-Frame-Options', 'SAMEORIGIN');
        }
        $h->set('X-Content-Type-Options', 'nosniff');
        if (! $h->has('Referrer-Policy')) {
            $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        if (! $h->has('Permissions-Policy')) {
            // microphone=(self): ปุ่ม "กดพูด" ของผู้ช่วย AI (2026-12-09) — ใช้ได้เฉพาะหน้าเว็บของโปรแกรมเอง ยังห้ามเว็บอื่นที่ฝังเข้ามา
            $h->set('Permissions-Policy', 'geolocation=(self), microphone=(self), payment=(), usb=()');
        }
        if ($request->isSecure() && ! $h->has('Strict-Transport-Security')) {
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
