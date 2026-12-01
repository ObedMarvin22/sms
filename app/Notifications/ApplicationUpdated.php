<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email to an applying parent when the school moves their application on (invited, offered,
 * waiting list, not offered). Queued, built from plain text. Links to the tracking page only
 * by reference: the private key is never sent again after the first email.
 */
class ApplicationUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $school,
        public readonly string $reference,
        public readonly string $message,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->school}: application {$this->reference}")
            ->line($this->message)
            ->line('Open the link from your first email to see the application.');
    }
}
