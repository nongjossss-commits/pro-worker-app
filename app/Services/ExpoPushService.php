<?php

namespace App\Services;

use App\Models\ChatGroup;
use App\Models\ChatMessage;
use App\Models\PushToken;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends the mobile app's push notifications through Expo's push service
 * (https://docs.expo.dev/push-notifications/sending-notifications/).
 * Never throws: a failed push must not break the action that caused it
 * (sending a chat message, the daily report, ...). Turned off with
 * PUSH_NOTIFICATIONS_ENABLED=false.
 */
class ExpoPushService
{
    public const URL = 'https://exp.host/--/api/v2/push/send';

    public static function enabled(): bool
    {
        return (bool) config('services.expo_push.enabled', true);
    }

    /**
     * @param  iterable<User>  $users
     * @param  callable(User): array{title: string, body: string, data?: array}  $build  called in each user's language
     * @return int phones the message was handed to
     */
    public function toUsers(iterable $users, callable $build): int
    {
        if (! self::enabled()) {
            return 0;
        }
        $ids = collect($users)->pluck('id')->unique();
        if ($ids->isEmpty()) {
            return 0;
        }
        $tokens = PushToken::with('user')->whereIn('user_id', $ids)->get();
        if ($tokens->isEmpty()) {
            return 0;
        }

        $previous = App::getLocale();
        $messages = [];
        try {
            foreach ($tokens->groupBy('user_id') as $userTokens) {
                $user = $userTokens->first()->user;
                if (! $user) {
                    continue;
                }
                App::setLocale($user->locale ?: config('app.locale'));
                $m = $build($user);
                foreach ($userTokens as $t) {
                    $messages[] = [
                        'to' => $t->token,
                        'title' => Str::limit($m['title'], 80),
                        'body' => Str::limit($m['body'], 180),
                        'data' => $m['data'] ?? (object) [],
                        'sound' => 'default',
                    ];
                }
            }
        } finally {
            App::setLocale($previous);
        }

        $sent = 0;
        foreach (array_chunk($messages, 100) as $chunk) {
            try {
                $response = Http::timeout(15)->acceptJson()->asJson()->post(self::URL, $chunk);
                if (! $response->successful()) {
                    Log::warning('Expo push failed', ['status' => $response->status(), 'body' => Str::limit($response->body(), 500)]);
                    continue;
                }
                // One ticket per message, same order. A phone that uninstalled
                // the app / turned notifications off answers DeviceNotRegistered.
                foreach ((array) $response->json('data') as $i => $ticket) {
                    $token = $chunk[$i]['to'] ?? null;
                    if (($ticket['status'] ?? null) === 'ok') {
                        $sent++;
                    } elseif ($token && (($ticket['details']['error'] ?? null) === 'DeviceNotRegistered')) {
                        PushToken::where('token', $token)->delete();
                    }
                }
                PushToken::whereIn('token', array_column($chunk, 'to'))->update(['last_sent_at' => now()]);
            } catch (\Throwable $e) {
                Log::warning('Expo push error: '.$e->getMessage());
            }
        }

        return $sent;
    }

    /** A new chat message → the people it is for (not the sender). */
    public function chatMessage(ChatMessage $message): int
    {
        $message->loadMissing('sender');
        $recipients = collect();
        $group = null;

        if ($message->receiver_id) {
            $recipients = User::whereKey($message->receiver_id)->get();
        } elseif ($message->chat_group_id && ($group = ChatGroup::find($message->chat_group_id))) {
            // Community chat (everyone, incl. the daily report): only people @mentioned.
            $recipients = $group->type === 'community'
                ? User::whereIn('id', array_map('intval', (array) $message->mentions))->get()
                : $group->members()->get();
        }
        $recipients = $recipients->where('id', '!=', $message->sender_id);

        return $this->toUsers($recipients, function (User $u) use ($message, $group) {
            $sender = $message->sender?->name ?? 'Pro Walker';
            $text = trim((string) $message->message);
            if ($text === '') {
                $text = __('Sent a file');
            }

            return [
                'title' => $group ? $sender.' · '.$group->name : __('New message from :name', ['name' => $sender]),
                'body' => strip_tags($text),
                'data' => [
                    'kind' => 'chat',
                    'chat_id' => $group ? $group->id : $message->sender_id,
                    'chat_type' => $group ? 'group' : 'user',
                ],
            ];
        });
    }
}
