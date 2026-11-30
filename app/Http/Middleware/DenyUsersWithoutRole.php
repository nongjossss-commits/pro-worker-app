<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deny by default (security audit 2026-12-01): a signed-in account with no role at
 * all (never given one by an Admin — e.g. made through the old open sign-up page)
 * can use nothing. Many pages only check "signed in", so such an account could read
 * customer data. It is signed out and sent to the login page with a message; an
 * Admin gives it a role in Admin → Users first.
 */
class DenyUsersWithoutRole
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (! $user || $request->routeIs('logout', 'login') || $user->roles()->exists()) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        $message = __('This account has no role yet — ask an Admin to set it up before signing in.');
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
