<?php

namespace App\Actions\Chat;

use App\Models\ChatThread;
use App\Models\ClassTeacherAssignment;
use App\Models\Enrolment;
use App\Models\Staff;

/**
 * When a teacher leaves (SPEC section 10), each of their conversations moves to the class teacher
 * of the child's current class, so families are not left writing to nobody. The new teacher sees
 * the whole conversation. A thread stays put (closed, still reviewable) when the child has no
 * class teacher, the leaver was the class teacher, or the class teacher already has their own
 * conversation with that family about that child. Each move is logged. Called by MarkStaffLeft
 * before the leaver's assignments are removed.
 */
class MoveChatThreadsToClassTeacher
{
    public function handle(Staff $leaving): int
    {
        $moved = 0;

        foreach (ChatThread::where('staff_id', $leaving->id)->get() as $thread) {
            $enrolment = Enrolment::current()->where('student_id', $thread->student_id)->first();
            if ($enrolment === null) {
                continue;
            }
            $classTeacherId = ClassTeacherAssignment::where('academic_year_id', $enrolment->academic_year_id)
                ->where('stream_id', $enrolment->stream_id)->value('staff_id');
            if ($classTeacherId === null || (int) $classTeacherId === $leaving->id) {
                continue;
            }
            $taken = ChatThread::where(['student_id' => $thread->student_id, 'guardian_id' => $thread->guardian_id, 'staff_id' => $classTeacherId])->exists();
            if ($taken) {
                continue;
            }

            $thread->forceFill(['staff_id' => (int) $classTeacherId])->save();
            activity('chat')->performedOn($thread)->event('moved')
                ->withProperties(['from_staff_id' => $leaving->id, 'to_staff_id' => (int) $classTeacherId])
                ->log('conversation moved to the class teacher when a teacher left');
            $moved++;
        }

        return $moved;
    }
}
