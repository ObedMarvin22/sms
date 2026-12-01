<?php

namespace App\Actions\Meetings;

use App\Models\AcademicYear;
use App\Models\ClassTeacherAssignment;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\Student;
use App\Models\TeachingAssignment;
use Illuminate\Support\Collection;

/**
 * Who meets whom at a PTA meeting (Obed's choice A, set per meeting): a child's class teacher,
 * and with "all teachers" also each teacher of their subjects, from this year's assignments.
 */
final class MeetingRules
{
    /**
     * The streams the meeting is for.
     *
     * @return Collection<int, Stream>
     */
    public static function streams(PtaMeeting $meeting): Collection
    {
        return Stream::with('schoolClass')
            ->when($meeting->school_class_ids !== null, fn ($q) => $q->whereIn('school_class_id', $meeting->school_class_ids ?? []))
            ->get()->toBase();
    }

    /**
     * Every teacher parents can book at this meeting, with what they teach there.
     *
     * @return Collection<int, array{staff: Staff, roles: non-empty-list<string>}> keyed by staff id
     */
    public static function teachers(PtaMeeting $meeting): Collection
    {
        $year = AcademicYear::current()->first();
        $streams = self::streams($meeting)->keyBy('id');
        if ($year === null || $streams->isEmpty()) {
            return collect();
        }

        $teachers = [];
        foreach (ClassTeacherAssignment::with('staff')->where('academic_year_id', $year->id)->whereIn('stream_id', $streams->keys())->get() as $a) {
            $teachers[$a->staff_id] ??= ['staff' => $a->staff, 'roles' => []];
            $teachers[$a->staff_id]['roles'][] = 'Class teacher, '.$streams[$a->stream_id]->full_name;
        }
        if ($meeting->teachers === PtaMeeting::ALL_TEACHERS) {
            foreach (TeachingAssignment::with(['staff', 'subject'])->where('academic_year_id', $year->id)->whereIn('stream_id', $streams->keys())->get() as $a) {
                $teachers[$a->staff_id] ??= ['staff' => $a->staff, 'roles' => []];
                $teachers[$a->staff_id]['roles'][] = "{$a->subject->name}, {$streams[$a->stream_id]->full_name}";
            }
        }

        return collect($teachers)->sortBy(fn (array $t) => $t['staff']->full_name);
    }

    /**
     * The pupils whose parents a teacher meets at this meeting (for adding a walk-in), by class
     * and name.
     *
     * @return Collection<int, Student>
     */
    public static function pupilsOf(PtaMeeting $meeting, Staff $teacher): Collection
    {
        $year = AcademicYear::current()->first();
        if ($year === null) {
            return collect();
        }
        $streamIds = ClassTeacherAssignment::where(['academic_year_id' => $year->id, 'staff_id' => $teacher->id])->pluck('stream_id');
        if ($meeting->teachers === PtaMeeting::ALL_TEACHERS) {
            $streamIds = $streamIds->merge(TeachingAssignment::where(['academic_year_id' => $year->id, 'staff_id' => $teacher->id])->pluck('stream_id'));
        }
        $streamIds = $streamIds->intersect(self::streams($meeting)->pluck('id'))->unique();

        return Student::with('currentEnrolment.stream.schoolClass')
            ->whereHas('currentEnrolment', fn ($q) => $q->whereIn('stream_id', $streamIds))
            ->get()->toBase()
            ->sortBy(fn (Student $s) => sprintf('%05d %s %s', $s->currentEnrolment->stream->schoolClass->sequence ?? 0, $s->currentEnrolment->stream->full_name ?? '', $s->full_name))
            ->values();
    }

    /**
     * The slot starts already booked with a teacher ("HH:MM").
     *
     * @return list<string>
     */
    public static function bookedStarts(PtaMeeting $meeting, Staff $teacher): array
    {
        return array_values(PtaBooking::where(['pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id])
            ->pluck('starts_at')->map(fn ($t) => substr((string) $t, 0, 5))->all());
    }

    /**
     * The teachers a child's parent can book: their class teacher first, then subject teachers.
     *
     * @return list<array{staff: Staff, role: string}>
     */
    public static function forStudent(PtaMeeting $meeting, Student $student): array
    {
        $year = AcademicYear::current()->first();
        $stream = $student->currentEnrolment?->stream;
        if ($year === null || $stream === null || ! self::streams($meeting)->contains('id', $stream->id)) {
            return [];
        }

        $list = [];
        $class = ClassTeacherAssignment::with('staff')->where(['academic_year_id' => $year->id, 'stream_id' => $stream->id])->first();
        if ($class !== null) {
            $list[$class->staff_id] = ['staff' => $class->staff, 'role' => 'Class teacher'];
        }
        if ($meeting->teachers === PtaMeeting::ALL_TEACHERS) {
            $subjects = TeachingAssignment::with(['staff', 'subject'])->where(['academic_year_id' => $year->id, 'stream_id' => $stream->id])->get()
                ->sortBy(fn (TeachingAssignment $a) => $a->subject->name);
            $taught = [];
            foreach ($subjects as $a) {
                $taught[$a->staff_id][] = $a->subject->name;
                $list[$a->staff_id] ??= ['staff' => $a->staff, 'role' => ''];
            }
            foreach ($taught as $staffId => $names) {
                // A primary class teacher teaches nearly everything: a count reads better than seven names.
                $what = count($names) > 2 ? count($names).' subjects' : implode(', ', $names);
                $list[$staffId]['role'] = $list[$staffId]['role'] === '' ? $what : "{$list[$staffId]['role']}, {$what}";
            }
        }

        return array_values($list);
    }
}
