<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mobile app sign-in. Same rules as the web login
 * (Auth\AuthenticatedSessionController::store): email + password of an
 * account whose status is "active". Instead of a session cookie the app
 * gets a Sanctum token, sent back as "Authorization: Bearer <token>".
 *
 * Login / logout / wrong password are written to Activity Logs exactly like
 * the web (the same Login / Logout / Failed events → app/Listeners).
 */
class AuthController extends Controller
{
    /** Wrong passwords allowed per email + IP before a short lock-out. */
    private const MAX_ATTEMPTS = 5;

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            // Shown in the token list, e.g. "iPhone 15 ของสมชาย".
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $throttleKey = 'api-login|'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
            ])->status(429);
        }

        // once(): check the password (fires the same "Failed" event as the
        // web on a wrong password) without starting a web session.
        $valid = Auth::guard('web')->once([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'status' => 'active',
        ]);

        if (! $valid) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($throttleKey);

        /** @var User $user */
        $user = Auth::guard('web')->user();
        $token = $user->createToken($credentials['device_name'], ['mobile']);

        event(new Login('sanctum', $user, false));

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => MeController::profile($user),
        ]);
    }

    /** Sign out this device only (other phones stay signed in). */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        event(new Logout('sanctum', $user));

        return response()->json(['message' => __('Logged out')]);
    }
}
