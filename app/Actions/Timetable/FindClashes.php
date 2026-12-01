<?php

namespace App\Actions\Timetable;

use App\Models\Staff;
use App\Models\Timetable;
use App\Models\TimetableLesson;

/**
 * Teachers in two places at once on a timetable (step 3). Placing a lesson refuses a clash, but
 * one can still appear when a teaching assignment changes or a timetable is copied, so the
 * builder lists them. Two queries for the whole school, whatever its size.
 */
class FindClashes
{
    /**
     * @return list<array{teacher: Staff, weekday: int, first: TimetableLesson, second: TimetableLesson}>
     */
    public function handle(Timetable $timetable): array
    {
        $lessons = TimetableLesson::with(['period', 'stream', 'subject'])->where('timetable_id', $timetable->id)->get();
        $teachers = TimetableRules::teachers($timetable->term->academic_year_id, $lessons->pluck('stream_id')->unique());

        // Each teacher's lessons a day, in time order.
        $byTeacherDay = [];
        foreach ($lessons as $lesson) {
            $teacher = $teachers["{$lesson->stream_id}-{$lesson->subject_id}"] ?? null;
            if ($teacher !== null) {
                $byTeacherDay["{$teacher->id}-{$lesson->weekday}"][] = [$teacher, $lesson];
            }
        }

        $clashes = [];
        foreach ($byTeacherDay as $rows) {
            usort($rows, fn ($a, $b) => $a[1]->period->starts_at <=> $b[1]->period->starts_at);
            for ($i = 1, $n = count($rows); $i < $n; $i++) {
                [$teacher, $current] = $rows[$i];
                $previous = $rows[$i - 1][1];
                if (TimetableRules::overlaps($previous->period->starts_at, $previous->period->ends_at, $current->period->starts_at, $current->period->ends_at)) {
                    $clashes[] = ['teacher' => $teacher, 'weekday' => $current->weekday, 'first' => $previous, 'second' => $current];
                }
            }
        }

        return $clashes;
    }
}
