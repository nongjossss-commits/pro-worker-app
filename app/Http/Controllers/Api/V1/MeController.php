<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Api\SetApiLocale;
use App\Http\Middleware\ConfineToLaborModule;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The signed-in account, as the mobile app needs it to decide which
 * screens to show. Nothing here grants access by itself — every endpoint
 * still checks permissions on the server.
 */
class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['user' => self::profile($request->user())]);
    }

    /** Same effect as the web's language switcher (saves users.locale). */
    public function updateLocale(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(SetApiLocale::SUPPORTED)],
        ]);

        $request->user()->update(['locale' => $data['locale']]);

        return response()->json(['user' => self::profile($request->user()->fresh())]);
    }

    public static function profile(User $user): array
    {
        $laborPosition = collect(ConfineToLaborModule::LABOR_ROLES)
            ->first(fn ($position) => $user->hasLaborPosition($position));

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'locale' => in_array($user->locale, SetApiLocale::SUPPORTED, true) ? $user->locale : 'th',
            'avatar_url' => $user->avatar_url,
            'position_title' => $user->position_title,
            'roles' => $user->getRoleNames()->values(),
            'labor' => [
                // Same rule as App\Http\Middleware\EnsureLaborAccess.
                'has_access' => self::hasLaborAccess($user),
                'position' => $laborPosition,
                'team_id' => $user->labor_team_id,
                'team_name' => $user->laborTeam?->name,
                'sees_all_teams' => $user->seesAllLaborTeams(),
                // Bills / team management on the website (LaborBillController).
                'can_manage' => $user->can('manage-labor-ledger'),
                // Dedicated labor-* accounts never see the main program.
                'confined' => $user->hasAnyRole(ConfineToLaborModule::LABOR_ROLES),
            ],
        ];
    }

    public static function hasLaborAccess(User $user): bool
    {
        return $user->hasRole('super-admin')
            || $user->hasAnyRole(ConfineToLaborModule::LABOR_ROLES)
            || ($user->hasRole('admin') && $user->labor_access_level !== 'none');
    }
}
