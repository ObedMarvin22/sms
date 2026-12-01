<?php

namespace App\Actions\Meetings;

use App\Enums\PermissionKey;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A PTA meeting on the day (Sprint 12, step 4; Obed's choice F): a teacher (or staff who manage
 * settings) adds a family who walks in to a free slot, marks who came, and the school cancels a
 * booking once parents can no longer change it themselves. All of it is logged.
 */
class RunMeetingDay
{
    public function addWalkIn(User $by, PtaMeeting $meeting, Staff $teacher, int $studentId, string $family, string $start, string $topic = ''): PtaBooking
    {
        self::authorize($by, $teacher);
        if (CarbonImmutable::today()->gt($meeting->meets_on)) {
            throw ValidationException::withMessages(['walk_in' => 'This meeting is over.']);
        }
        $family = trim($family);
        if (mb_strlen($family) < 2 || mb_strlen($family) > 100) {
            throw ValidationException::withMessages(['walk_in_name' => 'Write who came, e.g. "Mr Mensah (father)".']);
        }
        $child = Student::with('currentEnrolment.stream')->find($studentId);
        if ($child === null || ! collect(MeetingRules::forStudent($meeting, $child))->contains(fn (array $t) => $t['staff']->id === $teacher->id)) {
            throw ValidationException::withMessages(['walk_in_student' => "Choose one of {$teacher->full_name}'s pupils."]);
        }
        $topic = trim($topic);
        if (mb_strlen($topic) > BookSlot::TOPIC_MAX) {
            throw ValidationException::withMessages(['walk_in_topic' => 'Keep it under '.BookSlot::TOPIC_MAX.' characters.']);
        }

        return DB::transaction(function () use ($meeting, $teacher, $child, $family, $start, $topic): PtaBooking {
            Staff::whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            if (! in_array($start, BookSlot::freeTimes($meeting, $teacher), true)) {
                throw ValidationException::withMessages(['walk_in' => "{$start} is not free. Choose another time."]);
            }
            if (PtaBooking::where(['pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id, 'student_id' => $child->id])->exists()) {
                throw ValidationException::withMessages(['walk_in_student' => "{$child->first_name}'s family already has a time with {$teacher->full_name}."]);
            }
            try {
                $booking = PtaBooking::create([
                    'pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id, 'starts_at' => "{$start}:00",
                    'student_id' => $child->id, 'walk_in_name' => $family, 'topic' => $topic === '' ? null : $topic,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['walk_in' => "{$start} has just been taken. Choose another time."]);
            }
            activity('meetings')->performedOn($booking)->event('walk-in')
                ->withProperties(['staff_id' => $teacher->id, 'student_id' => $child->id, 'starts_at' => $start, 'family' => $family])->log('walk-in added');

            return $booking;
        });
    }

    /**
     * Marks a family as come (or not), from the meeting day on.
     */
    public function markAttended(User $by, PtaBooking $booking, bool $came): PtaBooking
    {
        self::authorize($by, $booking->staff);
        if (CarbonImmutable::today()->lt($booking->meeting->meets_on)) {
            throw ValidationException::withMessages(['attended' => 'You can mark who came on the day of the meeting.']);
        }
        if ($came === ($booking->attended_at !== null)) {
            return $booking;
        }
        $booking->forceFill(['attended_at' => $came ? now() : null])->save();
        activity('meetings')->performedOn($booking)->event($came ? 'attended' : 'not-attended')
            ->withProperties(['staff_id' => $booking->staff_id, 'student_id' => $booking->student_id, 'starts_at' => substr($booking->starts_at, 0, 5)])
            ->log($came ? 'family came' : 'family marked as not come');

        return $booking;
    }

    /**
     * The school takes a booking off the list (a parent phoned to say they can't come).
     */
    public function cancel(User $by, PtaBooking $booking): void
    {
        self::authorize($by, $booking->staff);
        if ($booking->attended_at !== null) {
            throw ValidationException::withMessages(['cancel' => 'This family came; their time stays on the list.']);
        }
        activity('meetings')->performedOn($booking)->event('cancelled')
            ->withProperties(['staff_id' => $booking->staff_id, 'student_id' => $booking->student_id, 'starts_at' => substr($booking->starts_at, 0, 5), 'by_school' => true])
            ->log('booking cancelled by the school');
        $booking->delete();
    }

    /**
     * The teacher themself, or staff who manage settings.
     */
    public static function authorize(User $user, Staff $teacher): void
    {
        if ($teacher->user_id !== $user->id && ! $user->can(PermissionKey::SettingsManage->value)) {
            throw new AuthorizationException('Only the teacher, or staff who manage settings, can change this list.');
        }
    }
}
