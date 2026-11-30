<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * The 17:00 web push with today's new homework (SendHomeworkDigest). Tapping it opens the
 * first child's Homework tab.
 */
class HomeworkSummary extends Notification
{
    /**
     * @param  list<array{child_id: int, text: string}>  $lines
     */
    public function __construct(public readonly array $lines) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title("Today's homework")
            ->body(implode("\n", array_column($this->lines, 'text')))
            ->tag('homework-summary')
            ->data(['url' => "/parent#/children/{$this->lines[0]['child_id']}?tab=homework"]);
    }
}
