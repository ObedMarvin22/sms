<?php

namespace App\Notifications;

use App\Models\LeaveRequest;
use App\Models\School;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A member of staff asked for leave (Sprint 14): an email to the staff who approve leave.
 */
class LeaveRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly School $school, public readonly LeaveRequest $request) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->request;

        return (new MailMessage)->subject("{$this->school->name}: {$r->staff->full_name} asks for {$r->type->name}")
            ->line("{$r->staff->full_name} asks for {$r->type->name}, {$r->when()} ({$r->days} ".($r->days === 1 ? 'day' : 'days').').')
            ->when($r->reason !== null, fn (MailMessage $m) => $m->line("Reason: {$r->reason}"))
            ->action('Approve or decline', route('hr.leave', ['school' => $this->school->subdomain]));
    }
}
