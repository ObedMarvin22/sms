<?php

namespace App\Actions\Chat;

use App\Models\ChatThread;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Student;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Finds or starts the thread about a child between a guardian and a teacher. Either side may
 * start it, but only when ChatRules allow the pair: the guardian sees the child in the app and
 * the teacher teaches the child this year.
 */
class OpenChatThread
{
    public function handle(Student $student, Guardian $guardian, Staff $staff): ChatThread
    {
        if (! ChatRules::guardianCanSee($guardian, $student)) {
            throw new AuthorizationException('This guardian cannot message the school about this child.');
        }
        if (! ChatRules::isTeacherOf($staff, $student)) {
            throw new AuthorizationException("{$staff->full_name} does not teach this child this year.");
        }

        return ChatThread::firstOrCreate([
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'staff_id' => $staff->id,
        ]);
    }
}
