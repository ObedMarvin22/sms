<?php

namespace App\Actions\Chat;

use App\Actions\Assessment\ScoreRules;
use App\Actions\ParentApp\FindParentChild;
use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\AcademicYear;
use App\Models\ChatThread;
use App\Models\ClassTeacherAssignment;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Models\User;

/**
 * Who may chat with whom (SPEC section 10, Obed's choice for Sprint 7): a guardian who can see
 * the child in the parent app (any access but "contact only") and the child's teachers this
 * year — the class teacher of the child's stream and the teachers of the subjects the child
 * takes (SHS electives only for students of those programmes). The teacher must be active,
 * have a login and the messages.parents permission. Never students.
 */
final class ChatRules
{
    /**
     * The child's teachers this year, class teacher first.
     *
     * @return array<int, array{staff: Staff, class_teacher: bool, subjects: list<string>}> staff id => contact
     */
    public static function teachersFor(Student $student): array
    {
        $enrolment = Enrolment::with('stream.schoolClass')->current()->where('student_id', $student->id)->first();
        if ($enrolment === null) {
            return [];
        }

        $roles = [];
        $classTeacherId = ClassTeacherAssignment::where('academic_year_id', $enrolment->academic_year_id)
            ->where('stream_id', $enrolment->stream_id)->value('staff_id');
        if ($classTeacherId !== null) {
            $roles[(int) $classTeacherId] = ['class_teacher' => true, 'subjects' => []];
        }

        $assignments = TeachingAssignment::with('subject')->where('academic_year_id', $enrolment->academic_year_id)
            ->where('stream_id', $enrolment->stream_id)->get();
        foreach ($assignments as $assignment) {
            $programmes = ScoreRules::electiveProgrammes($enrolment->stream, $assignment->subject);
            if ($programmes !== null && ! in_array($enrolment->programme_id, $programmes, true)) {
                continue;
            }
            $roles[$assignment->staff_id] ??= ['class_teacher' => false, 'subjects' => []];
            $roles[$assignment->staff_id]['subjects'][] = $assignment->subject->name;
        }

        if ($roles === []) {
            return [];
        }

        $contacts = [];
        $staff = Staff::with('user')->whereIn('id', array_keys($roles))->where('status', StaffStatus::Active)->whereNotNull('user_id')->get();
        foreach ($staff as $member) {
            if (! self::mayMessageParents($member->user)) {
                continue;
            }
            $subjects = $roles[$member->id]['subjects'];
            sort($subjects);
            $contacts[$member->id] = ['staff' => $member, 'class_teacher' => $roles[$member->id]['class_teacher'], 'subjects' => $subjects];
        }

        uasort($contacts, fn (array $a, array $b) => [$b['class_teacher'], $a['staff']->full_name] <=> [$a['class_teacher'], $b['staff']->full_name]);

        return $contacts;
    }

    /**
     * The children this teacher teaches this year (the reverse of teachersFor): everyone in the
     * streams they are class teacher of, and the students of the subjects they teach.
     *
     * @return list<int> student ids
     */
    public static function studentIdsTaughtBy(Staff $staff): array
    {
        $yearId = AcademicYear::current()->value('id');
        if ($yearId === null) {
            return [];
        }

        $ids = Enrolment::current()->where('academic_year_id', $yearId)
            ->whereIn('stream_id', ClassTeacherAssignment::where('academic_year_id', $yearId)->where('staff_id', $staff->id)->select('stream_id'))
            ->pluck('student_id')->all();

        $assignments = TeachingAssignment::with(['stream.schoolClass', 'subject'])->where('academic_year_id', $yearId)->where('staff_id', $staff->id)->get();
        foreach ($assignments as $assignment) {
            $programmes = ScoreRules::electiveProgrammes($assignment->stream, $assignment->subject);
            $students = Enrolment::current()->where('academic_year_id', $yearId)->where('stream_id', $assignment->stream_id);
            if ($programmes !== null) {
                $students->whereIn('programme_id', $programmes);
            }
            array_push($ids, ...$students->pluck('student_id')->all());
        }

        return array_values(array_unique(array_map(intval(...), $ids)));
    }

    public static function isTeacherOf(Staff $staff, Student $student): bool
    {
        return isset(self::teachersFor($student)[$staff->id]);
    }

    /**
     * The guardian can see this child in the parent app.
     */
    public static function guardianCanSee(Guardian $guardian, Student $student): bool
    {
        return FindParentChild::visibleLinks($guardian)->where('student_id', $student->id)->exists();
    }

    /**
     * The thread can still take new messages: both sides still have their link to the child.
     * A closed thread (a new school year, a guardian's access removed) stays readable.
     */
    public static function isOpen(ChatThread $thread): bool
    {
        return ! $thread->guardian->trashed()
            && ! $thread->student->trashed()
            && self::guardianCanSee($thread->guardian, $thread->student)
            && self::isTeacherOf($thread->staff, $thread->student);
    }

    /**
     * The staff record behind a login that may chat with parents, if any.
     */
    public static function staffFor(User $user): ?Staff
    {
        if (! self::mayMessageParents($user)) {
            return null;
        }

        return Staff::where('user_id', $user->id)->where('status', StaffStatus::Active)->first();
    }

    private static function mayMessageParents(?User $user): bool
    {
        return $user !== null && $user->deactivated_at === null && $user->can(PermissionKey::MessagesParents->value);
    }
}
