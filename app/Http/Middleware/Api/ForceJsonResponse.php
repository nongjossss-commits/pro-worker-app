<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile app API (routes/api.php): treat every request as wanting JSON, so
 * validation errors, 401/403/404 and the read-only (423) response from
 * EnforceContractStatus all come back as JSON instead of HTML/redirects —
 * even if the app forgets to send "Accept: application/json".
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
