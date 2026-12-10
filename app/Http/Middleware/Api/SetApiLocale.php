<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile app API: the web keeps the language in the session (SetLocale),
 * which a token-based app doesn't have. Use, in order:
 *   1. the signed-in user's saved language (users.locale — same value the
 *      web's language switcher saves),
 *   2. the app's "Accept-Language" header (e.g. on the login screen),
 *   3. Thai — same default the web login uses.
 */
class SetApiLocale
{
    public const SUPPORTED = ['th', 'en', 'my', 'zh'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale;

        if (! in_array($locale, self::SUPPORTED, true)) {
            $header = strtolower(substr((string) $request->header('Accept-Language'), 0, 2));
            $locale = in_array($header, self::SUPPORTED, true) ? $header : 'th';
        }

        App::setLocale($locale);

        return $next($request);
    }
}
