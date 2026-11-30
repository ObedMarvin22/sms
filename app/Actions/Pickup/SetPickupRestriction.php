<?php

namespace App\Actions\Pickup;

use App\Enums\PermissionKey;
use App\Models\PickupRestriction;
use App\Models\Student;
use App\Models\User;
use App\Support\Files\PrivateFile;
use App\Support\Phone;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Sets a "not allowed to collect" restriction on a child (heads and administrators only:
 * pickup.restrict), or lifts one. Parents cannot see, add or lift restrictions, and a parent
 * cannot authorise a restricted phone number for that child. Logged.
 */
class SetPickupRestriction
{
    public function __construct(private CurrentSchool $currentSchool) {}

    public static function canRestrict(User $user): bool
    {
        return $user->can(PermissionKey::PickupRestrict->value);
    }

    /**
     * @param  array{name?: string, phone?: string|null, description?: string|null, reason?: string}  $data
     */
    public function handle(User $user, Student $student, array $data, ?UploadedFile $photo = null): PickupRestriction
    {
        if (! self::canRestrict($user)) {
            throw new AuthorizationException('Only heads and administrators set pickup restrictions.');
        }

        $name = trim((string) ($data['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['name' => 'Give the name of the person who must not collect.']);
        }
        $phoneInput = trim((string) ($data['phone'] ?? ''));
        $phone = $phoneInput === '' ? null : (Phone::normalise($phoneInput) ?? throw ValidationException::withMessages(['phone' => 'Give a Ghana phone number, or leave it empty.']));
        $description = trim((string) ($data['description'] ?? ''));
        if (mb_strlen($description) > 200) {
            throw ValidationException::withMessages(['description' => 'Keep the description under 200 characters.']);
        }
        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Record why, e.g. "Court order of 12 Oct 2026 on file".']);
        }

        $stored = $photo === null ? null : PrivateFile::store("pickup/{$this->currentSchool->require()->id}/restrictions", $photo, 'photo', PrivateFile::IMAGES);

        return PickupRestriction::create([
            'student_id' => $student->id,
            'name' => $name,
            'phone' => $phone,
            'description' => $description === '' ? null : $description,
            'reason' => mb_substr($reason, 0, 2000),
            'photo_path' => $stored['path'] ?? null,
            'photo_mime' => $stored['mime'] ?? null,
            'set_by' => $user->id,
        ]);
    }

    public function lift(User $user, PickupRestriction $restriction): PickupRestriction
    {
        if (! self::canRestrict($user)) {
            throw new AuthorizationException('Only heads and administrators lift pickup restrictions.');
        }
        $restriction->forceFill(['lifted_at' => now(), 'lifted_by' => $user->id])->save();

        return $restriction;
    }

    /**
     * A phone number restricted for any of these children (so a parent cannot authorise it).
     *
     * @param  list<int>  $studentIds
     */
    public static function isRestricted(string $phone, array $studentIds): bool
    {
        return PickupRestriction::inForce()->where('phone', $phone)->whereIn('student_id', $studentIds)->exists();
    }
}
