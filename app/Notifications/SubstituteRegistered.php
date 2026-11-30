<?php

namespace App\Notifications;

use App\Models\OneTimePickup;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Alerts a class teacher or gate staff member that a parent named a one-time substitute
 * (RegisterSubstitute). Tapping it opens the handover screen.
 */
class SubstituteRegistered extends Notification
{
    public function __construct(public readonly OneTimePickup $substitute) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $children = $this->substitute->students()->orderBy('first_name')->pluck('first_name')->join(', ', ' and ');
        $when = $this->substitute->pickup_on->isToday() ? 'today' : $this->substitute->pickup_on->format('D j M');

        return (new WebPushMessage)
            ->title("Substitute pickup {$when}")
            ->body("{$this->substitute->name} ({$this->substitute->relationship}) will collect {$children}, named by {$this->substitute->guardian->name}.")
            ->tag("substitute-{$this->substitute->id}")
            ->data(['url' => '/pickup']);
    }
}
