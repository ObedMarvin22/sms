<?php

namespace App\Notifications;

use App\Models\Exeat;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A push to the house masters of a boarder's house: a parent asked for an exeat.
 */
class ExeatRequested extends Notification
{
    public function __construct(public readonly Exeat $exeat) {}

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
            ->title('Exeat request')
            ->body("{$this->exeat->student->full_name}: {$this->exeat->leaves_at->format('D j M H:i')} to {$this->exeat->returns_at->format('D j M H:i')}. {$this->exeat->reason}")
            ->tag("exeat-{$this->exeat->id}")
            ->data(['url' => '/boarding/exeats']);
    }
}
