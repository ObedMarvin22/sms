<?php

namespace App\Notifications;

use App\Models\Student;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A reminder of a child's fees balance (SendFeeReminders): in-app, and a push on devices with
 * notices on. The SMS goes separately, to the main contact only.
 */
class FeeReminder extends Notification
{
    public function __construct(public readonly Student $student, public readonly string $amount) {}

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
        return ['student_id' => $this->student->id, 'message' => $this->message()];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)->title('School fees reminder')->body($this->message())->data(['url' => "/parent#/children/{$this->student->id}"]);
    }

    private function message(): string
    {
        return "{$this->student->first_name}'s school fees balance is {$this->amount}. You can pay in the app.";
    }
}
