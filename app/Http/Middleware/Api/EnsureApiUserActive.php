<?php

namespace App\Http\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile app API: a login token stays valid until it's revoked, so an
 * account that Super Admin deactivates after the app signed in must be cut
 * off here (the web gets the same effect from its short-lived session plus
 * the `status = active` check at login). Revokes the token that was used,
 * so the app is sent back to its login screen.
 */
class EnsureApiUserActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== 'active') {
            $user->currentAccessToken()?->delete();

            return response()->json([
                'message' => __('This account has been deactivated.'),
            ], 401);
        }

        return $next($request);
    }
}
