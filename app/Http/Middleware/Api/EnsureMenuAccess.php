<?php

namespace App\Http\Middleware\Api;

use App\Services\SuperAdminService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile app API version of App\Http\Middleware\CheckMenuAccess ('menu:key').
 *
 * Same two rules as the website (Super Admin → menu settings):
 *  1. a hidden menu answers 403 for everyone;
 *  2. a password-protected menu needs the password first. The website keeps
 *     the unlock in the session; the app has no session, so the unlock is
 *     remembered per login token (per phone) for 30 minutes of activity —
 *     the same idle window as the website. Unlock via
 *     POST /api/v1/menus/{key}/unlock (Api\V1\MenuController::unlock).
 */
class EnsureMenuAccess
{
    public const UNLOCK_MINUTES = 30;

    public function __construct(protected SuperAdminService $superAdmin)
    {
    }

    /**
     * 'tickets' is two menus on the website: staff use the Ticket Inbox
     * (ticket_inbox), employers the request/tracking page (employer_ticket).
     */
    public static function resolveKey(Request $request, string $key): string
    {
        if ($key === 'tickets') {
            return $request->user()?->can('manage-tickets') ? 'ticket_inbox' : 'employer_ticket';
        }

        return $key;
    }

    public static function unlockCacheKey(Request $request, string $key): string
    {
        return 'api_menu_unlocked:'.($request->user()?->currentAccessToken()?->getKey() ?? 'none').':'.$key;
    }

    public function handle(Request $request, Closure $next, string $key): Response
    {
        $key = self::resolveKey($request, $key);

        if (! $this->superAdmin->isVisible($key)) {
            return response()->json(['message' => 'This menu is currently disabled by the administrator.', 'menu_disabled' => true], 403);
        }

        if ($this->superAdmin->hasPassword($key)) {
            $cacheKey = self::unlockCacheKey($request, $key);
            if (! Cache::has($cacheKey)) {
                return response()->json(['message' => 'Password required for this feature.', 'locked' => true, 'menu_key' => $key], 403);
            }
            // Idle timeout, like the website: every use extends it.
            Cache::put($cacheKey, true, now()->addMinutes(self::UNLOCK_MINUTES));
        }

        return $next($request);
    }
}
