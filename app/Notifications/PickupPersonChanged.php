<?php

namespace App\Notifications;

use App\Models\PickupPerson;
use App\Models\Student;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Tells every guardian of the children that a pickup person was added or removed (SPEC section
 * 11): in-app always, and a push to devices with notices on.
 */
class PickupPersonChanged extends Notification
{
    /**
     * @param  list<int>  $studentIds
     */
    public function __construct(public readonly PickupPerson $person, public readonly string $change, public readonly string $byName, public readonly array $studentIds) {}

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
        return [
            'pickup_person_id' => $this->person->id,
            'change' => $this->change,
            'student_id' => $this->studentIds[0] ?? null,
            'message' => $this->message(),
        ];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Pickup list changed')
            ->body($this->message())
            ->data(['url' => '/parent#/pickup']);
    }

    private function message(): string
    {
        $children = Student::whereIn('id', $this->studentIds)->orderBy('first_name')->pluck('first_name')->join(', ', ' and ');

        return $this->change === 'added'
            ? "{$this->byName} added {$this->person->name} ({$this->person->relationship}) to collect {$children}."
            : "{$this->byName} removed {$this->person->name} from collecting {$children}. They can no longer collect.";
    }
}
