<?php

namespace App\Support\Timetable;

use App\Actions\Timetable\TimetableRules;
use App\Enums\PeriodKind;
use App\Models\BellPeriod;
use App\Models\PeriodTarget;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Timetable;
use App\Models\TimetableLesson;
use Illuminate\Support\Collection;

/**
 * A stream's week on a timetable, as the builder shows it (step 3): the school day's rows, the
 * lessons in each cell with their teachers, each subject's periods placed against its target,
 * and, for a chosen subject, the cells where its teacher is already teaching another class.
 * A fixed handful of queries, however full the school is.
 */
final readonly class StreamWeek
{
    /**
     * @param  Collection<int, BellPeriod>  $rows
     * @param  array<int, array<int, list<array{id: int, subject: Subject, teacher: Staff|null, venue: string|null}>>>  $cells  weekday => period id => lessons
     * @param  list<array{subject: Subject, teacher: Staff|null, target: int, placed: int}>  $palette
     * @param  array<string, string>  $busy  "weekday-periodId" => what the teacher is doing then
     */
    public function __construct(
        public Collection $rows,
        public array $cells,
        public array $palette,
        public array $busy,
    ) {}

    public static function for(Timetable $timetable, Stream $stream, ?int $subjectId = null): self
    {
        $stream->loadMissing('schoolClass');
        $schedule = TimetableRules::scheduleFor($stream->schoolClass);
        $rows = $schedule === null ? collect() : $schedule->periods->toBase();
        $teachers = TimetableRules::teachers($timetable->term->academic_year_id, [$stream->id]);

        $lessons = TimetableLesson::with('subject')->where(['timetable_id' => $timetable->id, 'stream_id' => $stream->id])->get();
        $cells = [];
        foreach ($lessons as $lesson) {
            $cells[$lesson->weekday][$lesson->bell_period_id][] = [
                'id' => $lesson->id, 'subject' => $lesson->subject,
                'teacher' => $teachers["{$stream->id}-{$lesson->subject_id}"] ?? null, 'venue' => $lesson->venue,
            ];
        }

        $targets = PeriodTarget::where('school_class_id', $stream->school_class_id)->pluck('periods', 'subject_id');
        $placed = $lessons->countBy('subject_id');
        $palette = [];
        foreach ($stream->schoolClass->subjects()->get() as $subject) {
            $palette[] = [
                'subject' => $subject, 'teacher' => $teachers["{$stream->id}-{$subject->id}"] ?? null,
                'target' => (int) ($targets[$subject->id] ?? 0), 'placed' => (int) ($placed[$subject->id] ?? 0),
            ];
        }
        // Subjects with periods to place first, then by name.
        usort($palette, fn ($a, $b) => [$a['target'] === 0, $a['subject']->name] <=> [$b['target'] === 0, $b['subject']->name]);

        $busy = [];
        $teacher = $subjectId === null ? null : ($teachers["{$stream->id}-{$subjectId}"] ?? null);
        if ($teacher !== null) {
            $elsewhere = TimetableRules::teacherLessons($timetable, $teacher->id)->reject(fn (TimetableLesson $l) => $l->stream_id === $stream->id);
            foreach ($elsewhere as $other) {
                foreach ($rows as $row) {
                    if ($row->kind === PeriodKind::Lesson && TimetableRules::overlaps($row->starts_at, $row->ends_at, $other->period->starts_at, $other->period->ends_at)) {
                        $busy["{$other->weekday}-{$row->id}"] = "{$other->subject->name}, {$other->stream->full_name}";
                    }
                }
            }
        }

        return new self($rows, $cells, $palette, $busy);
    }
}
