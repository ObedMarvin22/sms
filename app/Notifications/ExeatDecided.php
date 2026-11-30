<?php

namespace App\Notifications;

use App\Enums\ExeatStatus;
use App\Models\Exeat;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Tells the guardians that an exeat was approved or declined: in-app, and a push to devices
 * with notices on.
 */
class ExeatDecided extends Notification
{
    public function __construct(public readonly Exeat $exeat) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (method_exists($notifiable, 'pushSubscriptions') && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['student_id' => $this->exeat->student_id, 'exeat_id' => $this->exeat->id, 'message' => $this->message()];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)->title('Exeat '.($this->approved() ? 'approved' : 'declined'))->body($this->message())->data(['url' => '/parent#/exeats']);
    }

    private function approved(): bool
    {
        return $this->exeat->status === ExeatStatus::Approved;
    }

    private function message(): string
    {
        $first = $this->exeat->student->first_name;
        $when = $this->exeat->leaves_at->format('D j M H:i');

        return $this->approved()
            ? "{$first}'s exeat on {$when} is approved. {$this->exeat->collector_name} collects at the gate."
            : "{$first}'s exeat on {$when} was declined".($this->exeat->decision_note ? ": {$this->exeat->decision_note}" : '.');
    }
}
