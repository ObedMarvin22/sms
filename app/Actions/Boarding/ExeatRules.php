<?php

namespace App\Actions\Boarding;

use App\Enums\ExeatStatus;
use App\Enums\PermissionKey;
use App\Models\BedAllocation;
use App\Models\Exeat;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Who decides exeats (Obed's choice): the house master of the boarder's house, or a head (who
 * may also restrict pickup). And whether a boarder may leave at the gate now: only on an
 * approved exeat whose leaving time is today and has come.
 */
final class ExeatRules
{
    public static function canDecide(User $user, Exeat $exeat): bool
    {
        if (! $user->can(PermissionKey::ExeatApprove->value)) {
            return false;
        }
        if ($user->can(PermissionKey::PickupRestrict->value)) {
            return true; // heads and administrators
        }
        $house = BoardingRules::houseOf($exeat->student);

        return $house !== null && in_array($house->id, BoardingRules::houseIdsMasteredBy($user), true);
    }

    /**
     * Exeats this user may see on the Exeats screen: all for heads, their houses' boarders for
     * house masters.
     *
     * @return list<int>|null student ids, or null for all
     */
    public static function studentIdsFor(User $user): ?array
    {
        if ($user->can(PermissionKey::PickupRestrict->value)) {
            return null;
        }
        $houses = BoardingRules::houseIdsMasteredBy($user);
        if ($houses === []) {
            return [];
        }

        return array_values(array_map(intval(...), BedAllocation::current()
            ->whereHas('bed.dormitory', fn ($q) => $q->whereIn('house_id', $houses))
            ->pluck('student_id')->all()));
    }

    /**
     * The approved exeat that lets this boarder leave now (leaving time today, already reached).
     */
    public static function leavingNow(Student $student, CarbonImmutable $now): ?Exeat
    {
        return Exeat::where('student_id', $student->id)
            ->where('status', ExeatStatus::Approved->value)
            ->whereDate('leaves_at', $now->toDateString())
            ->where('leaves_at', '<=', $now->addMinutes(30)) // a little early is fine
            ->where('returns_at', '>', $now)
            ->latest('id')->first();
    }
}
