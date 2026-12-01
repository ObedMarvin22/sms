<?php

namespace App\Actions\Timetable;

use App\Enums\PeriodKind;
use App\Enums\SchoolLevel;
use App\Models\BellPeriod;
use App\Models\ClassSubject;
use App\Models\PeriodTarget;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Timetable;
use App\Models\TimetableLesson;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts a subject in a stream's period on a weekday (timetable builder, step 3), replacing what
 * was there, or adding it to an SHS elective block. Refused when the subject's teacher is
 * teaching elsewhere at that time (by the clock, so classes on different school days are
 * compared properly). Warns, without refusing, when the subject goes over its periods a week,
 * has no teacher yet, or the teacher's day gets long.
 *
 * Also removes lessons and clears a stream's week. Changes to a published timetable are logged.
 */
class PlaceLesson
{
    /**
     * @return array{lesson: TimetableLesson, warnings: list<string>}
     */
    public function handle(User $by, Timetable $timetable, Stream $stream, int $weekday, BellPeriod $period, Subject $subject, bool $addToBlock = false, ?string $venue = null): array
    {
        SaveBellSchedule::authorize($by);
        $stream->loadMissing('schoolClass');
        $class = $stream->schoolClass;

        if (! isset(TimetableLesson::DAYS[$weekday])) {
            throw ValidationException::withMessages(['weekday' => 'Choose a day from Monday to Friday.']);
        }
        $schedule = TimetableRules::scheduleFor($class);
        if ($period->kind !== PeriodKind::Lesson || $schedule === null || $period->bell_schedule_id !== $schedule->id) {
            throw ValidationException::withMessages(['period' => "That is not one of {$class->name}'s lesson periods."]);
        }
        if (! ClassSubject::where(['school_class_id' => $class->id, 'subject_id' => $subject->id])->exists()) {
            throw ValidationException::withMessages(['subject' => "{$class->name} does not take {$subject->name}."]);
        }
        $venue = trim((string) $venue);
        if (mb_strlen($venue) > 60) {
            throw ValidationException::withMessages(['venue' => 'Keep the venue under 60 characters.']);
        }

        return DB::transaction(function () use ($by, $timetable, $stream, $class, $weekday, $period, $subject, $addToBlock, $venue): array {
            $cell = TimetableLesson::with('subject')->where(['timetable_id' => $timetable->id, 'stream_id' => $stream->id, 'weekday' => $weekday, 'bell_period_id' => $period->id])
                ->lockForUpdate()->get();
            if ($cell->contains('subject_id', $subject->id)) {
                throw ValidationException::withMessages(['subject' => "{$subject->name} is already in this period."]);
            }
            if ($addToBlock && $cell->isNotEmpty()) {
                $electives = TimetableRules::electiveIds();
                $all = $cell->pluck('subject')->push($subject);
                if ($class->level !== SchoolLevel::Shs || $all->contains(fn (Subject $s) => ! in_array($s->id, $electives, true))) {
                    throw ValidationException::withMessages(['subject' => 'Only SHS electives share a period. Core subjects are taught to the whole class.']);
                }
            }
            $replacing = $addToBlock ? collect() : $cell;

            $teachers = TimetableRules::teachers($timetable->term->academic_year_id, [$stream->id]);
            $teacher = $teachers["{$stream->id}-{$subject->id}"] ?? null;
            $warnings = [];
            if ($teacher !== null) {
                $day = TimetableRules::teacherLessons($timetable, $teacher->id, $weekday)->reject(fn (TimetableLesson $l) => $replacing->contains('id', $l->id));
                $clash = $day->first(fn (TimetableLesson $l) => TimetableRules::overlaps($l->period->starts_at, $l->period->ends_at, $period->starts_at, $period->ends_at));
                if ($clash !== null) {
                    throw ValidationException::withMessages(['subject' => "{$teacher->full_name} is teaching {$clash->subject->name} to {$clash->stream->full_name} then ({$clash->period->times()})."]);
                }
                if ($day->count() + 1 > TimetableRules::MAX_LESSONS_A_DAY) {
                    $warnings[] = "{$teacher->full_name} now has ".($day->count() + 1).' lessons on '.TimetableLesson::DAYS[$weekday].'.';
                }
            } else {
                $warnings[] = "No teacher for {$subject->name} in {$stream->full_name} yet. Assign one under Staff.";
            }

            foreach ($replacing as $old) {
                $this->forget($by, $timetable, $old);
            }
            $lesson = TimetableLesson::create([
                'timetable_id' => $timetable->id, 'stream_id' => $stream->id, 'bell_period_id' => $period->id,
                'weekday' => $weekday, 'subject_id' => $subject->id, 'venue' => $venue === '' ? null : $venue,
            ]);
            $this->log($by, $timetable, $lesson, 'lesson_placed');

            $target = (int) PeriodTarget::where(['school_class_id' => $class->id, 'subject_id' => $subject->id])->value('periods');
            $placed = TimetableLesson::where(['timetable_id' => $timetable->id, 'stream_id' => $stream->id, 'subject_id' => $subject->id])->count();
            if ($placed > $target) {
                $warnings[] = $target === 0
                    ? "{$subject->name} has no periods a week set for {$class->name}."
                    : "{$subject->name} now has {$placed} periods; the target is {$target}.";
            }

            return ['lesson' => $lesson, 'warnings' => $warnings];
        });
    }

    public function remove(User $by, TimetableLesson $lesson): void
    {
        SaveBellSchedule::authorize($by);
        $this->forget($by, $lesson->timetable, $lesson);
    }

    /**
     * Empties a stream's week on the timetable. Returns how many lessons were removed.
     */
    public function clearStream(User $by, Timetable $timetable, Stream $stream): int
    {
        SaveBellSchedule::authorize($by);

        return DB::transaction(function () use ($by, $timetable, $stream): int {
            $lessons = TimetableLesson::where(['timetable_id' => $timetable->id, 'stream_id' => $stream->id])->get();
            $lessons->each(fn (TimetableLesson $l) => $this->forget($by, $timetable, $l));

            return $lessons->count();
        });
    }

    private function forget(User $by, Timetable $timetable, TimetableLesson $lesson): void
    {
        $this->log($by, $timetable, $lesson, 'lesson_removed');
        $lesson->delete();
    }

    /**
     * Building a draft is not logged lesson by lesson; changes once parents can see it are.
     */
    private function log(User $by, Timetable $timetable, TimetableLesson $lesson, string $event): void
    {
        if (! $timetable->isPublished()) {
            return;
        }
        activity('timetable')->performedOn($timetable)->causedBy($by)->event($event)
            ->withProperties(['stream_id' => $lesson->stream_id, 'weekday' => $lesson->weekday, 'bell_period_id' => $lesson->bell_period_id, 'subject_id' => $lesson->subject_id])
            ->log(str_replace('_', ' ', $event));
    }
}
