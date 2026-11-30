<?php

namespace App\Actions\Pickup;

use App\Actions\Sms\QueueSms;
use App\Enums\PickupPersonKind;
use App\Enums\PickupPersonStatus;
use App\Enums\SmsEvent;
use App\Models\Guardian;
use App\Models\PickupPerson;
use App\Models\PickupPersonStudent;
use App\Support\Files\PrivateFile;
use App\Support\Phone;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * A guardian registers someone to collect some of their children (SPEC section 11): name,
 * phone, relationship, photo (required for a permanent person), and for drivers and riders the
 * vehicle. Each child is permanent or for set dates. The person waits as "pending" until the
 * guardian enters the 6-digit code sent by SMS to the guardian's own phone (ConfirmPickupPerson).
 */
class RegisterPickupPerson
{
    public const CODE_MINUTES = 10;

    public function __construct(private CurrentSchool $currentSchool, private QueueSms $queueSms) {}

    /**
     * @param  array{name?: string, phone?: string, relationship?: string, kind?: string, vehicle_type?: string|null, vehicle_plate?: string|null, student_ids?: list<int|string>, valid_from?: string|null, valid_until?: string|null}  $data
     */
    public function handle(Guardian $guardian, array $data, ?UploadedFile $photo = null): PickupPerson
    {
        $childIds = array_values(array_unique(array_map(intval(...), $data['student_ids'] ?? [])));
        if ($childIds === []) {
            throw ValidationException::withMessages(['student_ids' => 'Choose which children this person may collect.']);
        }
        if (array_diff($childIds, PickupRules::managedChildIds($guardian)) !== []) {
            throw new AuthorizationException('You can only add pickup persons for children you have full access to.');
        }

        $name = trim((string) ($data['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['name' => 'Give the person\'s full name.']);
        }
        $phone = Phone::normalise($data['phone'] ?? null)
            ?? throw ValidationException::withMessages(['phone' => 'Give a Ghana phone number, e.g. 024 412 3456. The PIN is sent to it.']);
        if ($phone === $guardian->phone) {
            throw ValidationException::withMessages(['phone' => 'That is your own number. You can already collect your children.']);
        }
        if (SetPickupRestriction::isRestricted($phone, $childIds)) {
            // Restrictions are never shown to parents, so the message does not say why.
            throw ValidationException::withMessages(['phone' => 'This person cannot be added. Please contact the school office.']);
        }
        $relationship = trim((string) ($data['relationship'] ?? ''));
        if (mb_strlen($relationship) < 2 || mb_strlen($relationship) > 60) {
            throw ValidationException::withMessages(['relationship' => 'Say how they are related to the children, e.g. aunt, family driver.']);
        }
        $kind = PickupPersonKind::tryFrom((string) ($data['kind'] ?? ''))
            ?? throw ValidationException::withMessages(['kind' => 'Choose who this person is.']);

        $vehicleType = trim((string) ($data['vehicle_type'] ?? ''));
        $plate = strtoupper(trim((string) ($data['vehicle_plate'] ?? '')));
        if ($kind->hasVehicle() && ($vehicleType === '' || $plate === '')) {
            throw ValidationException::withMessages(['vehicle_plate' => 'For a driver or rider, give the vehicle and its number plate.']);
        }

        [$from, $until] = $this->dates($data['valid_from'] ?? null, $data['valid_until'] ?? null);
        if ($from === null && $until === null && $photo === null) {
            throw ValidationException::withMessages(['photo' => 'Add a clear photo of the person\'s face. Staff compare it at the gate.']);
        }

        $school = $this->currentSchool->require();
        $stored = $photo === null ? null : PrivateFile::store("pickup/{$school->id}", $photo, 'photo', PrivateFile::IMAGES);
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $person = DB::transaction(function () use ($guardian, $name, $phone, $relationship, $kind, $vehicleType, $plate, $stored, $childIds, $from, $until, $code): PickupPerson {
            $person = PickupPerson::create([
                'guardian_id' => $guardian->id,
                'name' => $name,
                'phone' => $phone,
                'relationship' => $relationship,
                'kind' => $kind->value,
                'vehicle_type' => $kind->hasVehicle() ? $vehicleType : null,
                'vehicle_plate' => $kind->hasVehicle() ? $plate : null,
                'photo_path' => $stored['path'] ?? null,
                'photo_mime' => $stored['mime'] ?? null,
                'status' => PickupPersonStatus::Pending->value,
            ]);
            $person->forceFill(['confirm_code_hash' => Hash::make($code), 'confirm_expires_at' => now()->addMinutes(self::CODE_MINUTES)])->save();

            foreach ($childIds as $childId) {
                PickupPersonStudent::create(['pickup_person_id' => $person->id, 'student_id' => $childId, 'valid_from' => $from, 'valid_until' => $until]);
            }

            return $person;
        });

        $this->queueSms->handle($guardian->phone, "{$school->name}: your code to confirm {$name} as a pickup person is {$code}. It expires in ".self::CODE_MINUTES.' minutes.', SmsEvent::PickupCode);

        return $person;
    }

    /**
     * @return array{CarbonImmutable|null, CarbonImmutable|null}
     */
    private function dates(?string $from, ?string $until): array
    {
        $parse = fn (?string $value, string $field) => $value === null || $value === ''
            ? null
            : (CarbonImmutable::createFromFormat('!Y-m-d', $value) ?: throw ValidationException::withMessages([$field => 'Use a date.']));

        $start = $parse($from, 'valid_from');
        $end = $parse($until, 'valid_until');
        if ($start !== null && $end === null) {
            throw ValidationException::withMessages(['valid_until' => 'Give the last day too, or leave both dates empty for a permanent pickup person.']);
        }
        if ($end !== null && $end->lt(today())) {
            throw ValidationException::withMessages(['valid_until' => 'The last day has already passed.']);
        }
        if ($start !== null && $end->lt($start)) { // a start always comes with an end (above)
            throw ValidationException::withMessages(['valid_until' => 'The last day is before the first.']);
        }

        return [$start, $end];
    }
}
