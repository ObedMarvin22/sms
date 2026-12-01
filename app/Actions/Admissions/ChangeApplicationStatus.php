<?php

namespace App\Actions\Admissions;

use App\Actions\Sms\QueueSms;
use App\Actions\Sms\SmsSettings;
use App\Enums\ApplicationStatus as S;
use App\Enums\SmsEvent;
use App\Models\AdmissionApplication;
use App\Models\User;
use App\Notifications\ApplicationUpdated;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Moves an application on (online admissions, step 4): invite for an interview or test (with a
 * date and time), offer a place, put on the waiting list, or decline, each with an optional note
 * for the parent. Offers are counted against the class's places. Every change is logged.
 *
 * The parent sees it on their tracking page, by email if they gave one, and (Obed's choice D)
 * by SMS for invitations and offers only if the school turned that SMS on.
 */
class ChangeApplicationStatus
{
    /** @var array<string, list<S>> from => where it may go */
    public const MOVES = [
        'submitted' => [S::Invited, S::Offered, S::Waitlisted, S::Declined],
        'invited' => [S::Invited, S::Offered, S::Waitlisted, S::Declined],
        'waitlisted' => [S::Invited, S::Offered, S::Declined],
        'offered' => [S::Waitlisted, S::Declined], // an offer withdrawn before the parent answers
    ];

    public function __construct(private CurrentSchool $currentSchool, private QueueSms $queueSms) {}

    /**
     * @param  array{interview_at?: string|null, note?: string|null}  $data
     */
    public function handle(User $by, AdmissionApplication $application, S $to, array $data = []): AdmissionApplication
    {
        SaveIntake::authorize($by);

        $note = trim((string) ($data['note'] ?? ''));
        if (mb_strlen($note) > 500) {
            throw ValidationException::withMessages(['note' => 'Keep the note under 500 characters.']);
        }
        $interview = null;
        if ($to === S::Invited) {
            $raw = trim((string) ($data['interview_at'] ?? ''));
            $interview = preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/', $raw) === 1 ? CarbonImmutable::parse($raw) : null;
            if ($interview === null || $interview->lt(CarbonImmutable::now())) {
                throw ValidationException::withMessages(['interview_at' => 'Choose a date and time from now on.']);
            }
        }

        $application = DB::transaction(function () use ($by, $application, $to, $note, $interview): AdmissionApplication {
            $application = AdmissionApplication::with('intake.schoolClass')->whereKey($application->id)->lockForUpdate()->firstOrFail();
            $from = $application->status;
            if (! in_array($to, self::MOVES[$from->value] ?? [], true)) {
                throw ValidationException::withMessages(['status' => "An application that is \"{$from->label()}\" can't be moved to \"{$to->label()}\"."]);
            }

            if ($to === S::Offered && $application->intake->places !== null) {
                $taken = AdmissionApplication::where('admission_intake_id', $application->intake->id)
                    ->whereIn('status', [S::Offered->value, S::Accepted->value, S::Admitted->value])->count();
                if ($taken >= $application->intake->places) {
                    throw ValidationException::withMessages(['status' => "All {$application->intake->places} places in {$application->intake->schoolClass->name} are offered. Put the child on the waiting list, or add places."]);
                }
            }

            $application->forceFill([
                // A new invitation sets the time; other moves keep the last one for the record.
                'status' => $to, 'interview_at' => $interview ?? $application->interview_at,
                'status_note' => $note === '' ? null : $note, 'status_changed_at' => now(), 'status_changed_by' => $by->id,
            ])->save();
            activity('admissions')->performedOn($application)->causedBy($by)->event('status_changed')
                ->withProperties(['from' => $from->value, 'to' => $to->value, 'interview_at' => $interview?->toDateTimeString(), 'note' => $note])
                ->log("application {$to->value}");

            return $application;
        });

        $this->tell($application, $to);

        return $application;
    }

    /**
     * The short message the parent gets, also shown on the tracking page.
     */
    public static function message(AdmissionApplication $application): string
    {
        $child = $application->first_name;
        $class = $application->intake->schoolClass->name;

        return match ($application->status) {
            S::Invited => "{$child} is invited for an interview or entrance test on ".($application->interview_at?->format('l j F Y \a\t H:i') ?? 'a date the school will confirm').'.',
            S::Offered => "Good news: {$child} is offered a place in {$class}. Please accept or decline on the application page.",
            S::Waitlisted => "{$child} is on the waiting list for {$class}. The school will be in touch if a place opens.",
            S::Declined => "The school is not able to offer {$child} a place in {$class} this time.",
            default => "The application for {$child} is {$application->status->label()}.",
        };
    }

    private function tell(AdmissionApplication $application, S $to): void
    {
        $school = $this->currentSchool->require();
        $message = self::message($application).($application->status_note !== null ? " {$application->status_note}" : '');

        if ($application->email !== null) {
            Notification::route('mail', $application->email)->notify(new ApplicationUpdated($school->name, $application->reference, $message));
        }
        if (in_array($to, [S::Invited, S::Offered], true) && SmsSettings::enabled($school, SmsEvent::AdmissionUpdate)) {
            $this->queueSms->handle($application->phone, "{$school->name}: ".self::message($application)." Ref {$application->reference}.", SmsEvent::AdmissionUpdate);
        }
    }
}
