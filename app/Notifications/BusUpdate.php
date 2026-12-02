<?php

namespace App\Notifications;

use App\Enums\SmsEvent;
use App\Enums\TripStatus;
use App\Models\BusTripMark;
use App\Notifications\Channels\HasSmsMessage;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Tells the guardians when their child gets on or off the school bus, or is brought back to
 * school (Sprint 16, Obed's choice E). In-app and push always; SMS only if the school turned on
 * "a child gets on or off the school bus" (SmsChannel decides).
 */
class BusUpdate extends Notification implements HasSmsMessage
{
    public function __construct(public readonly BusTripMark $mark) {}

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
        return SmsEvent::Bus;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['student_id' => $this->mark->student_id, 'bus_trip_mark_id' => $this->mark->id, 'status' => $this->mark->status->value, 'message' => $this->message()];
    }

    public function toSms(object $notifiable): string
    {
        return $this->message();
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)->title($this->title())->body($this->message())->data(['url' => '/parent#/bus']);
    }

    public function title(): string
    {
        $name = $this->mark->student->first_name;

        return match ($this->mark->status) {
            TripStatus::OnBoard => "{$name} is on the bus",
            TripStatus::DroppedOff => $this->mark->trip->trip === 'morning' ? "{$name} is at school" : "{$name} has been dropped off",
            TripStatus::BackToSchool => "{$name} was brought back to school",
            TripStatus::NotHere => "{$name} was not on the bus",
        };
    }

    public function message(): string
    {
        $name = $this->mark->student->first_name;
        $time = $this->mark->marked_at->format('H:i');
        $stop = $this->mark->stop->name ?? 'their stop';
        $morning = $this->mark->trip->trip === 'morning';

        return match ($this->mark->status) {
            TripStatus::OnBoard => $morning ? "{$name} got on the school bus at {$stop} at {$time}." : "{$name} got on the school bus home at {$time}.",
            TripStatus::DroppedOff => $morning ? "{$name} arrived at school on the bus at {$time}."
                : "{$name} was dropped off at {$stop} at {$time}".($this->mark->collector_name ? " and handed to {$this->mark->collector_name}." : '.'),
            TripStatus::BackToSchool => "Nobody on {$name}'s pickup list met the bus at {$stop}, so {$name} was brought back to school at {$time}. {$name} is safe. Please collect from the school gate.",
            TripStatus::NotHere => "{$name} was not on the bus at {$time}.",
        };
    }
}
