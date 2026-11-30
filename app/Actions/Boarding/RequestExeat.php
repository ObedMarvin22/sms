<?php

namespace App\Actions\Boarding;

use App\Actions\Pickup\PickupRules;
use App\Enums\ExeatStatus;
use App\Enums\PickupPersonStatus;
use App\Enums\Residence;
use App\Models\Exeat;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\PickupPersonStudent;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Notifications\ExeatRequested;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * A parent with full access asks for an exeat for a boarder (SPEC section 12): when they leave,
 * when they are back, why, and who collects (a guardian allowed to pick up, or one of the
 * child's active pickup persons, so the gate check still applies). The house masters of the
 * child's house are alerted. cancel() withdraws it before the boarder leaves.
 */
class RequestExeat
{
    public const MAX_DAYS_AHEAD = 60;

    /**
     * @param  array{student_id?: int|string, leaves_at?: string, returns_at?: string, reason?: string, collector?: string}  $data  collector: "guardian:{id}" or "person:{id}"
     */
    public function handle(Guardian $guardian, array $data): Exeat
    {
        $student = Student::find((int) ($data['student_id'] ?? 0));
        if ($student === null || ! in_array($student->id, PickupRules::managedChildIds($guardian), true)) {
            throw new AuthorizationException('You can only ask for an exeat for a child you have full access to.');
        }
        if ($student->residence !== Residence::Boarding) {
            throw ValidationException::withMessages(['student_id' => "{$student->first_name} is a day student; exeats are for boarders."]);
        }

        $leaves = $this->time($data['leaves_at'] ?? null, 'leaves_at');
        $returns = $this->time($data['returns_at'] ?? null, 'returns_at');
        if ($leaves->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['leaves_at' => 'That time has passed.']);
        }
        if ($returns->lte($leaves)) {
            throw ValidationException::withMessages(['returns_at' => 'The return must be after leaving.']);
        }
        if ($leaves->gt(now()->addDays(self::MAX_DAYS_AHEAD))) {
            throw ValidationException::withMessages(['leaves_at' => 'Ask at most two months ahead.']);
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Say briefly why, e.g. "Family wedding in Kumasi".']);
        }

        [$guardianId, $personId, $name] = $this->collector($student, (string) ($data['collector'] ?? ''));

        $exeat = Exeat::create([
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'leaves_at' => $leaves,
            'returns_at' => $returns,
            'reason' => $reason,
            'collector_guardian_id' => $guardianId,
            'collector_pickup_person_id' => $personId,
            'collector_name' => $name,
            'status' => ExeatStatus::Pending->value,
        ]);

        $this->alertHouseMasters($exeat);

        return $exeat;
    }

    public function cancel(Guardian $guardian, Exeat $exeat): Exeat
    {
        if (! in_array($exeat->student_id, PickupRules::managedChildIds($guardian), true)) {
            throw new AuthorizationException('Only a parent with full access to the child can cancel this.');
        }
        if (! in_array($exeat->status, [ExeatStatus::Pending, ExeatStatus::Approved], true)) {
            throw ValidationException::withMessages(['exeat' => 'This exeat can no longer be cancelled.']);
        }
        $exeat->forceFill(['status' => ExeatStatus::Cancelled])->save();

        return $exeat;
    }

    private function time(?string $value, string $field): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse((string) $value);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'Give a date and time.']);
        }
    }

    /**
     * @return array{int|null, int|null, string}
     */
    private function collector(Student $student, string $choice): array
    {
        [$kind, $id] = array_pad(explode(':', $choice, 2), 2, '0');
        $id = (int) $id;

        if ($kind === 'guardian') {
            $link = GuardianStudent::with('guardian')->where('student_id', $student->id)->where('guardian_id', $id)->where('can_pick_up', true)->first();
            if ($link !== null) {
                return [$link->guardian_id, null, $link->guardian->name];
            }
        }
        if ($kind === 'person') {
            $link = PickupPersonStudent::with('person')->where('student_id', $student->id)->where('pickup_person_id', $id)
                ->whereHas('person', fn ($q) => $q->where('status', PickupPersonStatus::Active->value))->first();
            if ($link !== null) {
                return [null, $link->pickup_person_id, $link->person->name];
            }
        }

        throw ValidationException::withMessages(['collector' => 'Choose who will collect: a parent allowed to pick up, or one of the child\'s pickup persons.']);
    }

    private function alertHouseMasters(Exeat $exeat): void
    {
        $house = BoardingRules::houseOf($exeat->student);
        if ($house === null) {
            return;
        }
        $userIds = Staff::whereIn('id', $house->masters()->pluck('staff.id'))->whereNotNull('user_id')->pluck('user_id');
        foreach (User::whereIn('id', $userIds)->whereNull('deactivated_at')->get() as $user) {
            if ($user->pushSubscriptions()->exists()) {
                $user->notify(new ExeatRequested($exeat));
            }
        }
    }
}
