<?php

namespace App\Actions\Timetable;

use App\Models\BellSchedule;
use App\Models\SchoolClass;

/**
 * Shared timetable rules: which bell schedule a class follows, and whether periods or classes
 * already have lessons (which protects them from edits that would lose those lessons).
 */
final class TimetableRules
{
    /**
     * The class's own schedule, else the school's default; null when none is set up yet.
     */
    public static function scheduleFor(SchoolClass $class): ?BellSchedule
    {
        $id = $class->bell_schedule_id;

        return ($id !== null ? BellSchedule::with('periods')->find($id) : null)
            ?? BellSchedule::with('periods')->where('is_default', true)->first();
    }

    /**
     * Lessons are placed on this period. Lessons arrive in step 3 (the builder), which fills
     * this in; until then nothing can be placed.
     */
    public static function periodInUse(int $periodId): bool
    {
        return false;
    }

    /**
     * The class has lessons on a timetable. Filled in with the builder (step 3).
     */
    public static function classHasLessons(SchoolClass $class): bool
    {
        return false;
    }
}
