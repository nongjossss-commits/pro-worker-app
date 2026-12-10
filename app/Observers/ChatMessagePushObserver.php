<?php

namespace App\Observers;

use App\Models\ChatMessage;
use App\Services\ExpoPushService;

use function Illuminate\Support\defer;

/**
 * Mobile app: push a new chat message to the recipients' phones. Runs after
 * the response is sent (defer), so the website / app never waits for Expo
 * and a push failure cannot affect saving the message.
 */
class ChatMessagePushObserver
{
    public function created(ChatMessage $message): void
    {
        if (! ExpoPushService::enabled()) {
            return;
        }
        $id = $message->id;
        defer(function () use ($id) {
            $fresh = ChatMessage::find($id);
            if ($fresh) {
                app(ExpoPushService::class)->chatMessage($fresh);
            }
        });
    }
}
