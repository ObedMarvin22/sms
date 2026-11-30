<?php

namespace App\Actions\Pickup;

use App\Actions\Attendance\AttendanceRules;
use App\Actions\Boarding\ExeatRules;
use App\Enums\PermissionKey;
use App\Enums\PickupPersonStatus;
use App\Enums\Residence;
use App\Enums\RoleKey;
use App\Models\Enrolment;
use App\Models\Exeat;
use App\Models\GuardianStudent;
use App\Models\OneTimePickup;
use App\Models\PickupPersonStudent;
use App\Models\PickupRestriction;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who works the handover screen and who may take a child today (SPEC section 11, Obed's
 * choice): gate staff and heads for the whole school, class teachers for their own classes.
 * A child may go to a guardian allowed to pick up, an active pickup person valid today, or
 * today's substitute, never to anyone under a restriction for that child.
 */
final class HandoverRules
{
    public static function canUse(User $user): bool
    {
        return $user->can(PermissionKey::PickupRelease->value);
    }

    public static function wholeSchool(User $user): bool
    {
        return $user->can(PermissionKey::PickupRestrict->value) || $user->hasRole(RoleKey::GateStaff->value);
    }

    /**
     * The streams this user hands over from, or null for the whole school.
     *
     * @return list<int>|null
     */
    public static function streamIdsFor(User $user): ?array
    {
        return self::wholeSchool($user) ? null : AttendanceRules::classTeacherStreamIds($user);
    }

    public static function canHandle(User $user, Student $student): bool
    {
        if (! self::canUse($user)) {
            return false;
        }
        $streams = self::streamIdsFor($user);

        return $streams === null || Enrolment::current()->where('student_id', $student->id)->whereIn('stream_id', $streams)->exists();
    }

    /**
     * Everyone who may (or must not) collect the child today.
     *
     * @return array{
     *     restrictions: Collection<int, PickupRestriction>,
     *     guardians: Collection<int, GuardianStudent>,
     *     persons: Collection<int, PickupPersonStudent>,
     *     substitutes: Collection<int, OneTimePickup>,
     *     boarder: bool,
     *     exeat: Exeat|null
     * }
     */
    public static function optionsFor(Student $student, CarbonImmutable $day): array
    {
        $restrictions = PickupRestriction::inForce()->where('student_id', $student->id)->get();
        $blocked = $restrictions->pluck('phone')->filter()->all();

        $guardians = GuardianStudent::with('guardian')->where('student_id', $student->id)->where('can_pick_up', true)
            ->whereHas('guardian')->get()
            ->reject(fn (GuardianStudent $link) => in_array($link->guardian->phone, $blocked, true))->values();

        $persons = PickupPersonStudent::with('person')->where('student_id', $student->id)->validOn($day)
            ->whereHas('person', fn ($q) => $q->where('status', PickupPersonStatus::Active->value))->get()
            ->reject(fn (PickupPersonStudent $link) => in_array($link->person->phone, $blocked, true))->values();

        $substitutes = OneTimePickup::with('guardian')->openOn($day)
            ->whereHas('students', fn ($q) => $q->where('students.id', $student->id))->get()
            ->reject(fn (OneTimePickup $s) => in_array($s->phone, $blocked, true))->values();

        $boarder = $student->residence === Residence::Boarding;

        return [
            'restrictions' => $restrictions, 'guardians' => $guardians, 'persons' => $persons, 'substitutes' => $substitutes,
            // A boarder leaves only on an approved exeat (SPEC section 12).
            'boarder' => $boarder,
            'exeat' => $boarder ? ExeatRules::leavingNow($student, now()->toImmutable()) : null,
        ];
    }
}
