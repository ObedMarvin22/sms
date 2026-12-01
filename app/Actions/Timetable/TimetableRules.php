<?php

namespace App\Actions\Timetable;

use App\Enums\SubjectType;
use App\Models\BellSchedule;
use App\Models\ProgrammeSubject;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\TimetableLesson;
use Illuminate\Database\Eloquent\Collection;

/**
 * Shared timetable rules (Sprint 10): which bell schedule a class follows, who teaches a lesson
 * (the stream's teacher for the subject that year), when a teacher is busy, which subjects may
 * share a period in an SHS elective block, and whether periods or classes have lessons.
 */
final class TimetableRules
{
    /** A teacher with more lessons than this in a day gets a warning. */
    public const MAX_LESSONS_A_DAY = 7;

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
     * The term's timetable, made (as a draft) the first time it is needed.
     */
    public static function forTerm(Term $term): Timetable
    {
        return Timetable::firstOrCreate(['term_id' => $term->id]);
    }

    public static function periodInUse(int $periodId): bool
    {
        return TimetableLesson::where('bell_period_id', $periodId)->exists();
    }

    /**
     * The class has lessons on the current term's timetable.
     */
    public static function classHasLessons(SchoolClass $class): bool
    {
        $term = Term::current()->first();
        $timetable = $term === null ? null : Timetable::where('term_id', $term->id)->first();

        return $timetable !== null && TimetableLesson::where('timetable_id', $timetable->id)
            ->whereIn('stream_id', $class->streams()->pluck('id'))->exists();
    }

    /**
     * An SHS elective: in a programme as an elective and in none as a core subject. Only these
     * may share a period with other subjects (an elective block).
     */
    public static function isElective(Subject $subject): bool
    {
        $types = ProgrammeSubject::where('subject_id', $subject->id)->pluck('type');

        return $types->contains(SubjectType::Elective) && ! $types->contains(SubjectType::Core);
    }

    /**
     * Every SHS elective's id, in one query (see isElective).
     *
     * @return list<int>
     */
    public static function electiveIds(): array
    {
        $types = ProgrammeSubject::query()->get(['subject_id', 'type'])->groupBy('subject_id');
        $ids = [];
        foreach ($types as $subjectId => $rows) {
            $kinds = $rows->pluck('type');
            if ($kinds->contains(SubjectType::Elective) && ! $kinds->contains(SubjectType::Core)) {
                $ids[] = (int) $subjectId;
            }
        }

        return $ids;
    }

    /**
     * Who teaches each stream's subject in the year: "stream-subject" => staff.
     *
     * @param  iterable<int>  $streamIds
     * @return array<string, Staff>
     */
    public static function teachers(int $academicYearId, iterable $streamIds): array
    {
        $ids = [...$streamIds];
        if ($ids === []) {
            return [];
        }

        $map = [];
        foreach (TeachingAssignment::with('staff')->where('academic_year_id', $academicYearId)->whereIn('stream_id', $ids)->get() as $a) {
            $map["{$a->stream_id}-{$a->subject_id}"] = $a->staff;
        }

        return $map;
    }

    /**
     * The teacher's lessons on a weekday of the timetable, with their periods.
     *
     * @return Collection<int, TimetableLesson>
     */
    public static function teacherLessons(Timetable $timetable, int $staffId, ?int $weekday = null): Collection
    {
        $pairs = TeachingAssignment::where('academic_year_id', $timetable->term->academic_year_id)->where('staff_id', $staffId)->get(['stream_id', 'subject_id']);
        if ($pairs->isEmpty()) {
            return new Collection;
        }

        return TimetableLesson::with(['period', 'stream.schoolClass', 'subject'])->where('timetable_id', $timetable->id)
            ->when($weekday !== null, fn ($q) => $q->where('weekday', $weekday))
            ->where(function ($q) use ($pairs): void {
                foreach ($pairs as $pair) {
                    $q->orWhere(fn ($q) => $q->where('stream_id', $pair->stream_id)->where('subject_id', $pair->subject_id));
                }
            })->get();
    }

    /**
     * Two periods overlap in time ("08:15:00" strings compare in order).
     */
    public static function overlaps(string $startA, string $endA, string $startB, string $endB): bool
    {
        return $startA < $endB && $startB < $endA;
    }
}
