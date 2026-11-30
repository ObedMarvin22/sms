<?php

namespace App\Actions\Chat;

use App\Actions\ParentApp\FindParentChild;
use App\Enums\AnnouncementAudience;
use App\Models\Announcement;
use App\Models\ChatThread;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Student;

/**
 * Class broadcasts (SPEC section 10): a class teacher's announcement to their class is one-way,
 * and a parent replies privately. For an announcement, this lists the private conversations the
 * guardian may start or continue with its sender: one per child it concerns whom the sender
 * teaches this year. Whole-school notices from the office have none.
 */
class AnnouncementReplyOptions
{
    /**
     * @return list<array{child_id: int, child_name: string, teacher_id: int, teacher_name: string, thread_id: int|null}>
     */
    public function handle(Guardian $guardian, Announcement $announcement): array
    {
        if ($announcement->sent_by === null) {
            return [];
        }
        $sender = Staff::where('user_id', $announcement->sent_by)->first();
        if ($sender === null) {
            return [];
        }

        $childIds = FindParentChild::visibleLinks($guardian)->pluck('student_id');
        if ($announcement->audience === AnnouncementAudience::Streams) {
            $childIds = Enrolment::current()->whereIn('student_id', $childIds)
                ->whereIn('stream_id', $announcement->streams()->pluck('streams.id'))->pluck('student_id');
        }

        $options = [];
        foreach (Student::whereIn('id', $childIds)->orderBy('first_name')->get() as $child) {
            if (! ChatRules::isTeacherOf($sender, $child)) {
                continue;
            }
            $options[] = [
                'child_id' => $child->id,
                'child_name' => $child->first_name,
                'teacher_id' => $sender->id,
                'teacher_name' => $sender->full_name,
                'thread_id' => ChatThread::where(['student_id' => $child->id, 'guardian_id' => $guardian->id, 'staff_id' => $sender->id])->value('id'),
            ];
        }

        return $options;
    }
}
