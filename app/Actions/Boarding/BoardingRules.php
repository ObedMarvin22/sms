<?php

namespace App\Actions\Boarding;

use App\Enums\PermissionKey;
use App\Models\BedAllocation;
use App\Models\House;
use App\Models\HouseMaster;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;

/**
 * Boarding questions asked in several places: a boarder's house (through their current bed),
 * and which houses a user looks after (house masters), or all (heads, boarding.manage).
 */
final class BoardingRules
{
    public static function houseOf(Student $student): ?House
    {
        $allocation = BedAllocation::with('bed.dormitory.house')->current()->where('student_id', $student->id)->first();

        return $allocation?->bed->dormitory->house;
    }

    /**
     * The houses this user is house master of.
     *
     * @return list<int>
     */
    public static function houseIdsMasteredBy(User $user): array
    {
        $staff = Staff::where('user_id', $user->id)->first();
        if ($staff === null) {
            return [];
        }

        return array_values(array_map(intval(...), HouseMaster::where('staff_id', $staff->id)->pluck('house_id')->all()));
    }

    public static function managesBoarding(User $user): bool
    {
        return $user->can(PermissionKey::BoardingManage->value);
    }
}
