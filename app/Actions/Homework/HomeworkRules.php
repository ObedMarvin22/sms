<?php

namespace App\Actions\Homework;

use App\Actions\Assessment\ScoreRules;
use App\Actions\Assessment\TaskRules;
use App\Enums\PermissionKey;
use App\Models\ClassSubject;
use App\Models\Enrolment;
use App\Models\Homework;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sets homework, and whose homework a child gets (Sprint 8, Obed's defaults).
 *
 * - The subject's teacher in the class sets it (as for marks), and so may the class teacher for
 *   any subject their class takes (class teachers in primary teach most subjects), and heads.
 * - A child gets the homework of their current class this term, for the subjects they take
 *   (SHS electives only for students of those programmes).
 */
final class HomeworkRules
{
    public static function canSet(User $user, Stream $stream, Subject $subject, int $yearId): bool
    {
        if (TaskRules::canManage($user, $stream, $subject, $yearId)) {
            return true;
        }

        return $user->can(PermissionKey::GradesEnter->value)
            && in_array($stream->id, TaskRules::classTeacherStreamIds($user, $yearId), true)
            && ClassSubject::where('school_class_id', $stream->school_class_id)->where('subject_id', $subject->id)->exists();
    }

    /**
     * The child's homework this term, newest first.
     *
     * @return Builder<Homework>
     */
    public static function forChild(Student $student, Term $term): Builder
    {
        $enrolment = Enrolment::with('stream.schoolClass')->current()->where('student_id', $student->id)->first();
        if ($enrolment === null) {
            return Homework::query()->whereRaw('1 = 0');
        }

        $query = Homework::with(['subject', 'setter'])
            ->where('term_id', $term->id)
            ->where('stream_id', $enrolment->stream_id)
            ->latest('id');

        // SHS electives: leave out the subjects this student's programme does not take.
        $excluded = [];
        $subjectIds = Homework::where('term_id', $term->id)->where('stream_id', $enrolment->stream_id)->distinct()->pluck('subject_id');
        foreach (Subject::whereIn('id', $subjectIds)->get() as $subject) {
            $programmes = ScoreRules::electiveProgrammes($enrolment->stream, $subject);
            if ($programmes !== null && ! in_array($enrolment->programme_id, $programmes, true)) {
                $excluded[] = $subject->id;
            }
        }

        return $excluded === [] ? $query : $query->whereNotIn('subject_id', $excluded);
    }
}
