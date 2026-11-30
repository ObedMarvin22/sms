<?php

namespace App\Notifications;

use App\Enums\ChatSide;
use App\Models\ChatMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A web push about a new chat message (sent by NotifyChatMessage). It says who wrote and which
 * child it is about, never what the message says: a phone's lock screen may be seen by others.
 * Tapping it opens the conversation.
 */
class ChatMessageReceived extends Notification
{
    public function __construct(public readonly ChatMessage $message, public readonly ChatSide $to) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $thread = $this->message->thread;
        $child = $thread->student->first_name;

        [$title, $url] = $this->to === ChatSide::Guardian
            ? ["New message from {$thread->staff->full_name}", "/parent#/messages/{$thread->id}"]
            : ["New message from {$thread->guardian->name}", "/messages?thread={$thread->id}"];

        return (new WebPushMessage)
            ->title($title)
            ->body($this->message->urgent ? "Urgent, about {$child}. Open the app to read it." : "About {$child}. Open the app to read it.")
            ->tag("chat-{$thread->id}")
            ->renotify()
            ->data(['url' => $url]);
    }
}
