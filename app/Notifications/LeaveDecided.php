<?php

namespace App\Notifications;

use App\Enums\LeaveStatus;
use App\Models\LeaveRequest;
use App\Models\School;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A decision on someone's leave (Sprint 14): an email to the person.
 */
class LeaveDecided extends Notification implements ShouldQueue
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
        $approved = $r->status === LeaveStatus::Approved;

        return (new MailMessage)->subject("{$this->school->name}: your {$r->type->name} is ".($approved ? 'approved' : 'declined'))
            ->line("Your {$r->type->name}, {$r->when()}, is ".($approved ? 'approved' : 'declined').($r->decider ? " by {$r->decider->name}." : '.'))
            ->when($r->decision_note !== null, fn (MailMessage $m) => $m->line("Note: {$r->decision_note}"))
            ->action('See your leave', route('leave.mine', ['school' => $this->school->subdomain]));
    }
}
