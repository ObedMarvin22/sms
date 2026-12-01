<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email a parent gets after applying, when they gave an address (online admissions): the
 * reference and the private tracking link. Queued, and built from plain text so it needs no
 * school context when it is sent.
 */
class ApplicationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $school,
        public readonly string $child,
        public readonly string $reference,
        public readonly string $url,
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
            ->subject("{$this->school}: application {$this->reference} received")
            ->greeting('Thank you for applying')
            ->line("{$this->school} has received the application for {$this->child}. Your reference is {$this->reference}.")
            ->line('You can see where it stands at any time with this private link. Keep it safe: anyone with it can see the application.')
            ->action('Follow the application', $this->url);
    }
}
