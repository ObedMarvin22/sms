<?php

namespace App\Notifications;

use App\Models\School;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * SSNIT or PAYE for an approved month still to be paid over (Sprint 15, step 5): an email to
 * payroll staff three days before the deadline, on the day, and the day after.
 */
class PayrollDeadline extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $due  e.g. "SSNIT for November 2026 (GH₵1,234.00) by Mon 14 Dec"
     */
    public function __construct(public readonly School $school, public readonly array $due) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject("{$this->school->name}: SSNIT and PAYE to pay over")->line('Still to be paid over:');
        foreach ($this->due as $line) {
            $mail->line("• {$line}");
        }

        return $mail->line('Once paid, mark it paid on the month\'s payroll so these reminders stop.')
            ->action('Open payroll', route('payroll.runs', ['school' => $this->school->subdomain]));
    }
}
