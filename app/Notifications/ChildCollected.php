<?php

namespace App\Notifications;

use App\Enums\SmsEvent;
use App\Models\Pickup;
use App\Models\Student;
use App\Notifications\Channels\HasSmsMessage;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Tells the guardians at once that a child was collected, or held because the person could not
 * be verified (ReleaseChild). In-app and push always; SMS only if the school turned on
 * "a child is collected" (SmsChannel decides).
 */
class ChildCollected extends Notification implements HasSmsMessage
{
    public function __construct(public readonly Pickup $pickup, public readonly Student $student) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database', SmsChannel::class];
        if (method_exists($notifiable, 'pushSubscriptions') && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function smsEvent(): SmsEvent
    {
        return SmsEvent::Collected;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['student_id' => $this->student->id, 'pickup_id' => $this->pickup->id, 'outcome' => $this->pickup->outcome, 'message' => $this->message()];
    }

    public function toSms(object $notifiable): string
    {
        return $this->message();
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->pickup->outcome === Pickup::HELD ? "{$this->student->first_name} has not been released" : "{$this->student->first_name} has been collected")
            ->body($this->message())
            ->data(['url' => '/parent#/notifications']);
    }

    private function message(): string
    {
        $time = $this->pickup->created_at->format('H:i');
        $who = $this->pickup->collector_relationship === null ? $this->pickup->collector_name : "{$this->pickup->collector_name} ({$this->pickup->collector_relationship})";

        return $this->pickup->outcome === Pickup::HELD
            ? "{$this->student->first_name} has not been released: {$this->pickup->collector_name} came at {$time} but could not be verified. {$this->student->first_name} is safe at school. Please contact the school."
            : "{$this->student->first_name} was collected at {$time} by {$who}.";
    }
}
