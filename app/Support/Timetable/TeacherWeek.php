<?php

namespace App\Support\Timetable;

use App\Actions\Timetable\TimetableRules;
use App\Models\Staff;
use App\Models\Timetable;
use App\Models\TimetableLesson;
use Carbon\CarbonImmutable;

/**
 * A teacher's week (step 4): each day's lessons in time order. A teacher's classes can follow
 * different school days, so this is a list by time rather than a grid of period numbers.
 */
final readonly class TeacherWeek
{
    /**
     * @param  array<int, list<TimetableLesson>>  $days  weekday (1–5) => lessons in time order
     */
    public function __construct(public Staff $teacher, public array $days) {}

    public static function for(Timetable $timetable, Staff $teacher): self
    {
        $days = array_fill_keys(array_keys(TimetableLesson::DAYS), []);
        $lessons = TimetableRules::teacherLessons($timetable, $teacher->id)
            ->sortBy(fn (TimetableLesson $l) => [$l->weekday, $l->period->starts_at]);
        foreach ($lessons as $lesson) {
            $days[$lesson->weekday][] = $lesson;
        }

        return new self($teacher, $days);
    }

    public function count(): int
    {
        return array_sum(array_map(count(...), $this->days));
    }

    /**
     * Today's lessons, the one going on now and the next one (for the dashboard).
     *
     * @return array{today: list<TimetableLesson>, now: TimetableLesson|null, next: TimetableLesson|null}
     */
    public function at(CarbonImmutable $moment): array
    {
        $today = $this->days[$moment->dayOfWeekIso] ?? [];
        $time = $moment->format('H:i:s');
        $now = null;
        $next = null;
        foreach ($today as $lesson) {
            if ($lesson->period->starts_at <= $time && $time < $lesson->period->ends_at) {
                $now = $lesson;
            } elseif ($next === null && $lesson->period->starts_at > $time) {
                $next = $lesson;
            }
        }

        return ['today' => $today, 'now' => $now, 'next' => $next];
    }
}
