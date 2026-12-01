<?php

namespace App\Notifications;

use App\Models\Student;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * An instalment is due in a few days, or was missed (SendDueReminders): in-app, and a push on
 * devices with notices on. Opening it goes to the child's fees with "Pay now" set to the amount.
 */
class FeeDue extends Notification
{
    public function __construct(
        public readonly Student $student,
        public readonly Money $amount,
        public readonly CarbonImmutable $dueOn,
        public readonly bool $overdue,
    ) {}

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
        return ['student_id' => $this->student->id, 'message' => $this->message(), 'pay' => $this->amount->decimal(), 'due_on' => $this->dueOn->toDateString()];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->overdue ? 'School fees overdue' : 'School fees due soon')
            ->body($this->message())
            ->data(['url' => "/parent#/children/{$this->student->id}?tab=fees&pay={$this->amount->decimal()}"]);
    }

    public function message(): string
    {
        $name = $this->student->first_name;
        $day = $this->dueOn->format('D j M');

        return $this->overdue
            ? "{$name}'s school fees instalment was due on {$day}. Pay {$this->amount->format()} to be up to date."
            : "{$name}'s next school fees instalment is due on {$day}: {$this->amount->format()}. You can pay in the app.";
    }
}
