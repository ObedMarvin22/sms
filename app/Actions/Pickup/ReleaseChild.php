<?php

namespace App\Actions\Pickup;

use App\Enums\ExeatStatus;
use App\Enums\PermissionKey;
use App\Enums\PickupCollector;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\OneTimePickup;
use App\Models\Pickup;
use App\Models\PickupPersonStudent;
use App\Models\Student;
use App\Models\User;
use App\Notifications\ChildCollected;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Hands a child over at the gate (SPEC section 11). Staff check the person's face and, for a
 * pickup person, their PIN, or for a substitute, their one-time code. Five wrong codes lock that
 * person for the day. A pickup person's first collection marks them verified. A substitute's
 * code is then used up. Every release is recorded (child, person, staff member, time) and the
 * child's guardians are told at once. hold() records a child kept because the person could not
 * be verified; a head may then release on their own decision with a reason. A boarder leaves
 * only on an approved exeat for now, to the collector it names; the exeat is then marked out.
 */
class ReleaseChild
{
    public const MAX_WRONG = 5;

    /**
     * @param  array{id?: int|string|null, code?: string|null, face_checked?: bool, again?: bool, name?: string|null, reason?: string|null}  $input
     */
    public function handle(User $staff, Student $student, PickupCollector $kind, array $input): Pickup
    {
        if (! HandoverRules::canHandle($staff, $student)) {
            throw new AuthorizationException('You cannot hand over this child.');
        }

        $earlier = Pickup::where('student_id', $student->id)->where('outcome', Pickup::RELEASED)->where('created_at', '>=', today())->latest('id')->first();
        if ($earlier !== null && ! ($input['again'] ?? false)) {
            throw ValidationException::withMessages(['again' => "{$student->first_name} was already collected today at {$earlier->created_at->format('H:i')} by {$earlier->collector_name}. Tick to record another handover."]);
        }

        $face = (bool) ($input['face_checked'] ?? false);
        $options = HandoverRules::optionsFor($student, now()->toImmutable());
        $id = (int) ($input['id'] ?? 0);

        $exeat = $options['exeat'];
        if ($options['boarder'] && $kind !== PickupCollector::HeadDecision) {
            if ($exeat === null) {
                throw ValidationException::withMessages(['exeat' => "{$student->first_name} is a boarder with no approved exeat for now. Do not release."]);
            }
            $matches = match ($kind) {
                PickupCollector::Guardian => $exeat->collector_guardian_id === $id,
                PickupCollector::PickupPerson => $exeat->collector_pickup_person_id === $id,
                default => false,
            };
            if (! $matches) {
                throw ValidationException::withMessages(['exeat' => "The exeat names {$exeat->collector_name} as the person collecting."]);
            }
        }

        $record = match ($kind) {
            PickupCollector::Guardian => $this->guardian($options['guardians'], $id, $face),
            PickupCollector::PickupPerson => $this->person($options['persons'], $id, (string) ($input['code'] ?? ''), $face, $staff),
            PickupCollector::Substitute => $this->substitute($options['substitutes'], $id, (string) ($input['code'] ?? ''), $face),
            PickupCollector::HeadDecision => $this->headDecision($staff, $input),
            PickupCollector::NotVerified => throw new AuthorizationException('Use hold() for a child who is kept.'),
        };

        $pickup = DB::transaction(function () use ($record, $student, $kind, $staff, $exeat): Pickup {
            $pickup = Pickup::create([
                ...$record,
                'student_id' => $student->id,
                'outcome' => Pickup::RELEASED,
                'collector_kind' => $kind->value,
                'handled_by' => $staff->id,
            ]);
            $exeat?->forceFill(['status' => ExeatStatus::Out, 'left_at' => now(), 'pickup_id' => $pickup->id])->save();

            return $pickup;
        });

        $this->tellGuardians($student, $pickup);

        return $pickup;
    }

    /**
     * Checks a collector from the child's approved list the same way the gate does: a guardian
     * by face, a pickup person by PIN and face, a substitute by one-time code and face. Used by
     * the bus attendant for a pupil who must be met at the stop (Sprint 16). Returns who it was.
     *
     * @param  array{id?: int|string|null, code?: string|null, face_checked?: bool}  $input
     * @return array{collector_kind: PickupCollector, guardian_id?: int, pickup_person_id?: int, one_time_pickup_id?: int, collector_name: string}
     */
    public function verifyCollector(User $staff, Student $student, PickupCollector $kind, array $input): array
    {
        $options = HandoverRules::optionsFor($student, now()->toImmutable());
        $id = (int) ($input['id'] ?? 0);
        $face = (bool) ($input['face_checked'] ?? false);
        $record = match ($kind) {
            PickupCollector::Guardian => $this->guardian($options['guardians'], $id, $face),
            PickupCollector::PickupPerson => $this->person($options['persons'], $id, (string) ($input['code'] ?? ''), $face, $staff),
            PickupCollector::Substitute => $this->substitute($options['substitutes'], $id, (string) ($input['code'] ?? ''), $face),
            default => throw ValidationException::withMessages(['id' => 'Choose someone on the approved pickup list.']),
        };

        return array_filter([
            'collector_kind' => $kind, 'guardian_id' => $record['guardian_id'] ?? null, 'pickup_person_id' => $record['pickup_person_id'] ?? null,
            'one_time_pickup_id' => $record['one_time_pickup_id'] ?? null,
        ]) + ['collector_name' => (string) $record['collector_name']];
    }

    /**
     * The child is kept: the person could not be verified. Guardians are told at once.
     */
    public function hold(User $staff, Student $student, string $name, string $notes): Pickup
    {
        if (! HandoverRules::canHandle($staff, $student)) {
            throw new AuthorizationException('You cannot hand over this child.');
        }
        $name = trim($name);
        if ($name === '') {
            throw ValidationException::withMessages(['hold_name' => 'Write who came to collect.']);
        }

        $pickup = Pickup::create([
            'student_id' => $student->id,
            'outcome' => Pickup::HELD,
            'collector_kind' => PickupCollector::NotVerified->value,
            'collector_name' => mb_substr($name, 0, 120),
            'notes' => trim($notes) === '' ? null : trim($notes),
            'handled_by' => $staff->id,
        ]);
        $this->tellGuardians($student, $pickup);

        return $pickup;
    }

    /**
     * @param  iterable<GuardianStudent>  $links
     * @return array<string, mixed>
     */
    private function guardian(iterable $links, int $id, bool $face): array
    {
        $link = collect($links)->first(fn (GuardianStudent $l) => $l->guardian_id === $id)
            ?? throw ValidationException::withMessages(['id' => 'This guardian may not collect this child.']);
        if (! $face) {
            throw ValidationException::withMessages(['face_checked' => 'Confirm you know this parent or have checked their ID.']);
        }

        return ['guardian_id' => $link->guardian_id, 'collector_name' => $link->guardian->name, 'collector_relationship' => $link->relationship->label(), 'face_checked' => true];
    }

    /**
     * @param  iterable<PickupPersonStudent>  $links
     * @return array<string, mixed>
     */
    private function person(iterable $links, int $id, string $pin, bool $face, User $staff): array
    {
        $link = collect($links)->first(fn ($l) => $l->pickup_person_id === $id)
            ?? throw ValidationException::withMessages(['id' => 'This person may not collect this child today.']);
        $person = $link->person;

        $this->checkCode("person|{$person->id}", $pin, (string) $person->pin_hash, 'code', 'That PIN is not right.');
        if (! $face) {
            throw ValidationException::withMessages(['face_checked' => 'Check that their face matches the photo.']);
        }
        if ($person->verified_at === null) {
            $person->forceFill(['verified_at' => now(), 'verified_by' => $staff->id])->save();
        }

        return ['pickup_person_id' => $person->id, 'collector_name' => $person->name, 'collector_relationship' => $person->relationship, 'code_checked' => true, 'face_checked' => true];
    }

    /**
     * @param  iterable<OneTimePickup>  $substitutes
     * @return array<string, mixed>
     */
    private function substitute(iterable $substitutes, int $id, string $code, bool $face): array
    {
        $substitute = collect($substitutes)->first(fn ($s) => $s->id === $id)
            ?? throw ValidationException::withMessages(['id' => 'This substitute is not for this child today, or has already collected.']);

        $this->checkCode("substitute|{$substitute->id}", $code, $substitute->code_hash, 'code', 'That code is not right.');
        if (! $face) {
            throw ValidationException::withMessages(['face_checked' => 'Check the person\'s face (and the photo, if the parent sent one).']);
        }
        $substitute->forceFill(['used_at' => now()])->save();

        return ['one_time_pickup_id' => $substitute->id, 'collector_name' => $substitute->name, 'collector_relationship' => $substitute->relationship, 'code_checked' => true, 'face_checked' => true];
    }

    /**
     * @param  array{name?: string|null, reason?: string|null}  $input
     * @return array<string, mixed>
     */
    private function headDecision(User $staff, array $input): array
    {
        if (! $staff->can(PermissionKey::PickupRestrict->value)) {
            throw new AuthorizationException('Only a head or administrator can decide to release a child to someone not on the list.');
        }
        $name = trim((string) ($input['name'] ?? ''));
        $reason = trim((string) ($input['reason'] ?? ''));
        if ($name === '' || mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => 'Write who is collecting and why you decided to release (at least 10 characters).']);
        }

        return ['collector_name' => mb_substr($name, 0, 120), 'notes' => $reason, 'face_checked' => true];
    }

    private function checkCode(string $key, string $code, string $hash, string $field, string $wrong): void
    {
        $limiterKey = "pickup-code|{$key}|".today()->toDateString();
        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_WRONG)) {
            throw ValidationException::withMessages([$field => 'Too many wrong codes today. Do not release: hold the child and contact the parent.']);
        }
        if (! Hash::check(trim($code), $hash)) {
            RateLimiter::hit($limiterKey, 86_400);
            throw ValidationException::withMessages([$field => $wrong]);
        }
    }

    private function tellGuardians(Student $student, Pickup $pickup): void
    {
        foreach (Guardian::whereIn('id', PickupRules::guardiansOf([$student->id]))->get() as $guardian) {
            $guardian->notify(new ChildCollected($pickup, $student));
        }
    }
}
