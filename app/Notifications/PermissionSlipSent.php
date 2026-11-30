<?php

namespace App\Notifications;

use App\Models\PermissionSlip;
use App\Support\Money\Money;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Asks the guardians for their answer to a permission slip: in-app, and a push to devices with
 * notices on. Tapping it opens the slips in the parent app.
 */
class PermissionSlipSent extends Notification
{
    public function __construct(public readonly PermissionSlip $slip) {}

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
        return ['permission_slip_id' => $this->slip->id, 'message' => $this->message()];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)->title('Permission needed')->body($this->message())->data(['url' => '/parent#/slips']);
    }

    private function message(): string
    {
        $cost = $this->slip->cost_pesewas === null ? '' : ' Cost: '.Money::pesewas($this->slip->cost_pesewas)->format().'.';

        return "Permission needed: {$this->slip->title}. Please answer by {$this->slip->answer_by->format('D j M')}.{$cost}";
    }
}
