<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer accounts (role "employer") may change only what a customer works with
 * (security audit 2026-12-01). Many back-office actions only check "signed in" —
 * a customer account could import employees into another customer, delete job
 * owners, cancel other customers' notifications (getting that employee's details
 * back), … Reading stays as it is (pages already show a customer only their own
 * data — checked on every page by tests/Feature/Security). Anything else that
 * writes is refused here, and logged so a missing customer action shows up.
 */
class RestrictCustomerWrites
{
    /** route names (wildcards allowed) a customer account may post to */
    private const ALLOWED = [
        'tickets.*', 'chat.*', 'profile.*', 'password.update', 'password.confirm', 'logout', 'verification.*',
        'push.subscribe', 'share-card.log', 'api-web.temp_upload.store', 'menu.unlock',
        'admin.downloads.initiate', 'employees.advanced_export', 'employees.advanced_export.employers', 'employees.bulk_to_ticket',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }
        $user = Auth::user();
        if (! $user || ! $user->hasRole('employer') || $user->hasAnyRole(['super-admin', 'admin', 'staff', 'caretaker'])) {
            return $next($request);
        }
        if ($request->routeIs(...self::ALLOWED) || $request->is('confirm-password')) {
            return $next($request);
        }

        logger()->warning('Customer account write refused', ['user' => $user->id, 'route' => optional($request->route())->getName(), 'path' => $request->path()]);
        $message = __('This action is not available for customer accounts.');

        return $request->expectsJson()
            ? response()->json(['success' => false, 'message' => $message], 403)
            : abort(403, $message);
    }
}
