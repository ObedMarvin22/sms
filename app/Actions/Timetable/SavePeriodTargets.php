<?php

namespace App\Actions\Timetable;

use App\Enums\PeriodKind;
use App\Enums\SchoolLevel;
use App\Models\AcademicYear;
use App\Models\ClassSubject;
use App\Models\PeriodTarget;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\Timetable\DefaultPeriodTargets;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Weekly period targets (timetable step 2): saving a class's, filling in the usual numbers, and
 * the summary the screen and the builder show (total against the week, streams with no teacher
 * for a subject). Staff who manage settings may change them.
 */
class SavePeriodTargets
{
    public const MAX_PERIODS = 15;

    /**
     * @param  array<int|string, int|string|null>  $periods  subject id => periods a week (0 or empty: not timetabled)
     */
    public function handle(User $by, SchoolClass $class, array $periods): void
    {
        SaveBellSchedule::authorize($by);

        $taught = ClassSubject::where('school_class_id', $class->id)->pluck('subject_id')->all();
        $clean = [];
        foreach ($periods as $subjectId => $value) {
            if (! in_array((int) $subjectId, $taught, true)) {
                throw ValidationException::withMessages(['periods' => 'Some subjects are not taught in this class. Reload the page.']);
            }
            $value = trim((string) $value);
            if ($value === '') {
                $value = '0';
            }
            if (preg_match('/^\d{1,2}$/', $value) !== 1 || (int) $value > self::MAX_PERIODS) {
                throw ValidationException::withMessages(["periods.{$subjectId}" => 'Enter a whole number from 0 to '.self::MAX_PERIODS.'.']);
            }
            $clean[(int) $subjectId] = (int) $value;
        }

        DB::transaction(function () use ($class, $clean): void {
            foreach ($clean as $subjectId => $count) {
                PeriodTarget::updateOrCreate(['school_class_id' => $class->id, 'subject_id' => $subjectId], ['periods' => $count]);
            }
        });

        activity('timetable')->performedOn($class)->event('period_targets_saved')
            ->withProperties(['periods' => $clean])->log('period targets saved');
    }

    /**
     * The usual numbers for every subject a class takes that has no target yet.
     *
     * @return int targets added
     */
    public function fillDefaults(User $by): int
    {
        SaveBellSchedule::authorize($by);

        return DB::transaction(function (): int {
            $added = 0;
            $subjects = Subject::all()->keyBy('id');
            $classes = SchoolClass::all()->keyBy('id');
            $existing = PeriodTarget::get(['school_class_id', 'subject_id'])->map(fn ($t) => "{$t->school_class_id}-{$t->subject_id}")->flip();

            foreach (ClassSubject::all() as $link) {
                $class = $classes->get($link->school_class_id);
                $subject = $subjects->get($link->subject_id);
                if ($class === null || $subject === null || $existing->has("{$class->id}-{$subject->id}")) {
                    continue;
                }
                PeriodTarget::create(['school_class_id' => $class->id, 'subject_id' => $subject->id, 'periods' => DefaultPeriodTargets::for($class->level, $subject->name)]);
                $added++;
            }

            return $added;
        });
    }

    /**
     * What the targets screen shows for a class: each subject's target, the week's total against
     * its lessons, and the streams with no teacher for a subject this year.
     *
     * @return array{rows: list<array{subject: Subject, periods: int, missing: list<string>}>, total: int, capacity: int|null, electives: bool}
     */
    public static function summary(SchoolClass $class): array
    {
        $targets = PeriodTarget::where('school_class_id', $class->id)->pluck('periods', 'subject_id');
        $subjects = $class->subjects()->orderBy('name')->get();
        $streams = $class->streams()->orderBy('name')->get();
        $year = AcademicYear::current()->first();
        $assigned = $year === null ? collect() : TeachingAssignment::where('academic_year_id', $year->id)->whereIn('stream_id', $streams->modelKeys())
            ->get(['stream_id', 'subject_id'])->map(fn ($a) => "{$a->stream_id}-{$a->subject_id}")->flip();

        $rows = [];
        foreach ($subjects as $subject) {
            $periods = (int) ($targets[$subject->id] ?? 0);
            $missing = $periods === 0 ? [] : array_values($streams->reject(fn ($s) => $assigned->has("{$s->id}-{$subject->id}"))->map(fn ($s) => $s->full_name)->all());
            $rows[] = ['subject' => $subject, 'periods' => $periods, 'missing' => $missing];
        }

        $schedule = TimetableRules::scheduleFor($class);
        $capacity = $schedule === null ? null : $schedule->periods->where('kind', PeriodKind::Lesson)->count() * 5;

        return [
            'rows' => $rows,
            'total' => array_sum(array_column($rows, 'periods')),
            'capacity' => $capacity,
            'electives' => $class->level === SchoolLevel::Shs,
        ];
    }
}
