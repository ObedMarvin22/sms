<?php

namespace App\Actions\Meetings;

use App\Enums\PermissionKey;
use App\Models\PtaMeeting;
use App\Models\PtaMeetingTeacher;
use App\Models\Staff;
use App\Models\User;
use App\Support\Meetings\MeetingSlots;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * A teacher's own times for a PTA meeting (Sprint 12, step 2): where parents find them and
 * which slots they are not available. The teacher sets it, or staff who manage settings do it
 * for them. A booked slot cannot be blocked: the parent must be moved first.
 */
class SetMeetingTimes
{
    /**
     * @param  list<string>  $blocked  slot starts, "HH:MM"
     */
    public function handle(User $by, PtaMeeting $meeting, Staff $teacher, ?string $location, array $blocked): PtaMeetingTeacher
    {
        self::authorize($by, $teacher);
        if (! MeetingRules::teachers($meeting)->has($teacher->id)) {
            throw ValidationException::withMessages(['staff' => "{$teacher->full_name} does not meet parents at this meeting."]);
        }

        $location = trim((string) $location);
        if (mb_strlen($location) > 80) {
            throw ValidationException::withMessages(['location' => 'Keep the place under 80 characters.']);
        }
        $slots = array_column(MeetingSlots::for($meeting), 'start');
        $blocked = array_values(array_unique(array_map('strval', $blocked)));
        foreach ($blocked as $start) {
            if (! in_array($start, $slots, true)) {
                throw ValidationException::withMessages(['blocked' => 'Some times are not slots of this meeting. Reload the page.']);
            }
        }
        $booked = array_values(array_intersect($blocked, MeetingRules::bookedStarts($meeting, $teacher)));
        if ($booked !== []) {
            throw ValidationException::withMessages(['blocked' => 'A parent has booked '.implode(', ', $booked).'. Move them before blocking it.']);
        }
        sort($blocked);

        $row = PtaMeetingTeacher::firstOrNew(['pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id]);
        $row->fill(['location' => $location === '' ? null : $location, 'blocked' => $blocked])->save();

        return $row;
    }

    public static function authorize(User $user, Staff $teacher): void
    {
        if ($teacher->user_id !== $user->id && ! $user->can(PermissionKey::SettingsManage->value)) {
            throw new AuthorizationException('Only the teacher, or staff who manage settings, can change these times.');
        }
    }
}
