<?php

namespace App\Notifications;

use App\Models\PtaMeeting;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A PTA meeting notice (Sprint 12, step 5): booking has opened, or a reminder of the parent's
 * times the evening before or an hour before. In-app, and a push on devices with notices on.
 * Opening it goes to PTA meetings in the app.
 */
class PtaMeetingNotice extends Notification
{
    public const OPEN = 'open';

    public const EVENING = 'evening';

    public const HOUR = 'hour';

    /**
     * @param  list<string>  $times  "14:10 with Abena Asante (Ama)", for reminders
     */
    public function __construct(
        public readonly PtaMeeting $meeting,
        public readonly string $reason,
        public readonly array $times = [],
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
        return ['meeting_id' => $this->meeting->id, 'reason' => $this->reason, 'message' => $this->message()];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title(match ($this->reason) {
                self::OPEN => 'Book your PTA meeting times',
                self::EVENING => 'PTA meeting tomorrow',
                default => 'PTA meeting soon',
            })
            ->body($this->message())
            ->data(['url' => '/parent#/meetings']);
    }

    public function message(): string
    {
        $m = $this->meeting;
        $times = implode('; ', $this->times);

        return match ($this->reason) {
            self::OPEN => "{$m->title} on {$m->when()}. Book a time with your child's teachers in the app by {$m->booking_closes_at->format('D j M, H:i')}.",
            self::EVENING => "{$m->title} tomorrow. Your times: {$times}.",
            default => "{$m->title} today. Your times: {$times}.",
        };
    }
}
