<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PushToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The phone tells the server where to send its push notifications (an
 * Expo push token), or stops them. A token moves to whoever signs in on
 * that phone last, so a shared phone never gets the previous user's chat.
 */
class PushTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:191', 'regex:/^(ExponentPushToken|ExpoPushToken)\[[A-Za-z0-9_\-]+\]$/'],
            'platform' => ['nullable', 'in:ios,android'],
        ]);

        PushToken::updateOrCreate(['token' => $data['token']], ['user_id' => $request->user()->id, 'platform' => $data['platform'] ?? null]);

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:191']]);
        PushToken::where('token', $data['token'])->where('user_id', $request->user()->id)->delete();

        return response()->json(['success' => true]);
    }
}
