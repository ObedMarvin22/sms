<?php

namespace App\Actions\Timetable;

use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\AcademicYear;
use App\Models\ClassTeacherAssignment;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\User;

/**
 * Who sees which timetable (step 4). Staff who manage settings see everything, drafts too.
 * Teachers see the published timetable: their own week, and the weeks of the classes they
 * teach or are class teacher of.
 */
final class TimetableAccess
{
    public static function canManage(User $user): bool
    {
        return $user->can(PermissionKey::SettingsManage->value);
    }

    public static function staffFor(User $user): ?Staff
    {
        return Staff::where('user_id', $user->id)->where('status', StaffStatus::Active)->first();
    }

    /**
     * The term's timetable as this user may see it: null while it is a draft, unless they build it.
     */
    public static function timetableFor(User $user, Term $term): ?Timetable
    {
        $timetable = Timetable::with('term')->where('term_id', $term->id)->first();
        if ($timetable === null) {
            return self::canManage($user) ? TimetableRules::forTerm($term)->load('term') : null;
        }

        return $timetable->isPublished() || self::canManage($user) ? $timetable : null;
    }

    public static function canSeeTeacher(User $user, Staff $teacher): bool
    {
        return self::canManage($user) || $teacher->user_id === $user->id;
    }

    public static function canSeeStream(User $user, Stream $stream): bool
    {
        if (self::canManage($user)) {
            return true;
        }
        $staff = self::staffFor($user);
        $year = AcademicYear::current()->first();
        if ($staff === null || $year === null) {
            return false;
        }

        return ClassTeacherAssignment::where(['academic_year_id' => $year->id, 'stream_id' => $stream->id, 'staff_id' => $staff->id])->exists()
            || TeachingAssignment::where(['academic_year_id' => $year->id, 'stream_id' => $stream->id, 'staff_id' => $staff->id])->exists();
    }

    /**
     * The streams this user may open: all of them for managers, else the ones they teach.
     *
     * @return list<int>
     */
    public static function streamIds(User $user): array
    {
        if (self::canManage($user)) {
            return array_values(array_map(intval(...), Stream::pluck('id')->all()));
        }
        $staff = self::staffFor($user);
        $year = AcademicYear::current()->first();
        if ($staff === null || $year === null) {
            return [];
        }

        return array_values(array_unique(array_map(intval(...), [
            ...ClassTeacherAssignment::where(['academic_year_id' => $year->id, 'staff_id' => $staff->id])->pluck('stream_id')->all(),
            ...TeachingAssignment::where(['academic_year_id' => $year->id, 'staff_id' => $staff->id])->pluck('stream_id')->all(),
        ])));
    }
}
