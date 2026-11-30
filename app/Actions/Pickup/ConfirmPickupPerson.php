<?php

namespace App\Actions\Pickup;

use App\Actions\Sms\QueueSms;
use App\Enums\PickupPersonStatus;
use App\Enums\SmsEvent;
use App\Models\Guardian;
use App\Models\PickupPerson;
use App\Models\Student;
use App\Notifications\PickupPersonChanged;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * The guardian enters the SMS code: the pickup person becomes active, gets a personal 6-digit
 * PIN by SMS, and every guardian of the children is told. Five wrong tries end the code; the
 * guardian can ask for a new one (resendCode). sendPin() also re-sends a forgotten PIN.
 */
class ConfirmPickupPerson
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(private CurrentSchool $currentSchool, private QueueSms $queueSms) {}

    public function handle(Guardian $guardian, PickupPerson $person, string $code): PickupPerson
    {
        if ($person->guardian_id !== $guardian->id) {
            throw new AuthorizationException('Only the parent who added this person can confirm them.');
        }
        if ($person->status !== PickupPersonStatus::Pending) {
            throw ValidationException::withMessages(['code' => 'This person is already confirmed.']);
        }
        if ($person->confirm_attempts >= self::MAX_ATTEMPTS || $person->confirm_expires_at === null || $person->confirm_expires_at->isPast()) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Ask for a new code.']);
        }
        if (! Hash::check(trim($code), (string) $person->confirm_code_hash)) {
            $person->increment('confirm_attempts');
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the SMS and try again.']);
        }

        $person->forceFill([
            'status' => PickupPersonStatus::Active,
            'confirmed_at' => now(),
            'confirm_code_hash' => null,
            'confirm_expires_at' => null,
        ])->save();

        $this->sendPin($person);
        $this->notify($guardian, $person, 'added');

        return $person;
    }

    /**
     * A new confirmation code for a pending person.
     */
    public function resendCode(Guardian $guardian, PickupPerson $person): void
    {
        if ($person->guardian_id !== $guardian->id || $person->status !== PickupPersonStatus::Pending) {
            throw new AuthorizationException('There is nothing to confirm.');
        }
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $person->forceFill(['confirm_code_hash' => Hash::make($code), 'confirm_expires_at' => now()->addMinutes(RegisterPickupPerson::CODE_MINUTES), 'confirm_attempts' => 0])->save();

        $school = $this->currentSchool->require();
        $this->queueSms->handle($guardian->phone, "{$school->name}: your code to confirm {$person->name} as a pickup person is {$code}. It expires in ".RegisterPickupPerson::CODE_MINUTES.' minutes.', SmsEvent::PickupCode);
    }

    /**
     * A new personal PIN, sent to the person's phone (only its hash is kept).
     */
    public function sendPin(PickupPerson $person): void
    {
        if ($person->status !== PickupPersonStatus::Active) {
            throw ValidationException::withMessages(['pin' => 'Confirm this person first.']);
        }
        $pin = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $person->forceFill(['pin_hash' => Hash::make($pin)])->save();

        $school = $this->currentSchool->require();
        $children = Student::whereIn('id', $person->links()->pluck('student_id'))->orderBy('first_name')->pluck('first_name')->join(', ', ' and ');
        $this->queueSms->handle(
            $person->phone,
            "{$school->name}: {$person->guardian->name} has authorised you to collect {$children}. Your pickup PIN is {$pin}. Keep it private and give it at the gate with your face.",
            SmsEvent::PickupCode,
        );
    }

    public function notify(Guardian $by, PickupPerson $person, string $change): void
    {
        $studentIds = array_values(array_map(intval(...), $person->links()->pluck('student_id')->all()));
        foreach (Guardian::whereIn('id', PickupRules::guardiansOf($studentIds))->get() as $guardian) {
            $guardian->notify(new PickupPersonChanged($person, $change, $by->name, $studentIds));
        }
    }
}
