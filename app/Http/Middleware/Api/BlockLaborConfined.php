<?php

namespace App\Http\Middleware\Api;

use App\Http\Middleware\ConfineToLaborModule;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile app API: dedicated Pro Walker Labor accounts (labor-* roles) never
 * see the main program — the API version of ConfineToLaborModule, which
 * only covers web routes.
 */
class BlockLaborConfined
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->hasAnyRole(ConfineToLaborModule::LABOR_ROLES)) {
            return response()->json(['message' => __('This account can only use Pro Walker Labour.')], 403);
        }

        return $next($request);
    }
}
