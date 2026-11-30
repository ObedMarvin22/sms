<?php

namespace App\Notifications;

use App\Models\School;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email a teacher gets when parents' messages have waited unread for an hour (sent by
 * FollowUpChats, outside the teacher's quiet hours). It names the families and children, not
 * what they wrote: the messages are read in the school's app.
 */
class UnreadChatMessages extends Notification
{
    /**
     * @param  list<array{guardian: string, child: string, unread: int}>  $conversations
     */
    public function __construct(public readonly School $school, public readonly array $conversations) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = array_sum(array_column($this->conversations, 'unread'));
        $mail = (new MailMessage)
            ->subject($count === 1 ? "A parent's message is waiting at {$this->school->name}" : "{$count} parents' messages are waiting at {$this->school->name}")
            ->greeting('Hello,')
            ->line($count === 1 ? 'A parent has been waiting more than an hour for a reply:' : 'These parents have been waiting more than an hour for a reply:');

        foreach ($this->conversations as $conversation) {
            $mail->line("• {$conversation['guardian']}, about {$conversation['child']}".($conversation['unread'] > 1 ? " ({$conversation['unread']} messages)" : ''));
        }

        return $mail
            ->action('Open messages', route('messages.index', ['school' => $this->school->subdomain]))
            ->line('You get this email at most once for each message, and never during your quiet hours.');
    }
}
