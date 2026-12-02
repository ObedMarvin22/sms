<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Contracts, probations and documents ending in the next 30 days (Sprint 14, step 2; Obed's
 * choice E), to staff who manage HR, by email; one message a day at most. Staff screens have no
 * notification bell, so the same dates show on the HR overview and the dashboard instead.
 */
class HrExpiring extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{staff_id: int, name: string, what: string, on: string}>  $items  "on" as "Fri 31 Jan 2027"
     */
    public function __construct(public readonly string $schoolName, public readonly array $items) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['message' => $this->summary(), 'items' => $this->items];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject("{$this->schoolName}: staff dates coming up")
            ->greeting('Coming up in the next 30 days')
            ->line('These staff dates need a decision or a renewal:');
        foreach ($this->items as $item) {
            $mail->line("• {$item['name']}: {$item['what']} on {$item['on']}");
        }

        return $mail->line('Open the staff file to renew a contract, end probation, or add a new document.');
    }

    public function summary(): string
    {
        $first = $this->items[0];
        $more = count($this->items) - 1;

        return "{$first['name']}: {$first['what']} on {$first['on']}".($more > 0 ? ", and {$more} more staff date".($more === 1 ? '' : 's').' coming up.' : '.');
    }
}
