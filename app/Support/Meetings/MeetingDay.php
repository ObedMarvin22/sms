<?php

namespace App\Support\Meetings;

use App\Actions\Meetings\MeetingRules;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\PtaMeetingTeacher;
use App\Models\Staff;

/**
 * A PTA meeting on the day (Sprint 12, step 4): one teacher's list of slots, and the head's
 * count per teacher. Shared by the screen and the print-out.
 */
final class MeetingDay
{
    /**
     * Every slot of the meeting for one teacher: booked (with the family), not available, or free.
     *
     * @return list<array{start: string, end: string, state: 'booked'|'blocked'|'free', booking: PtaBooking|null}>
     */
    public static function rows(PtaMeeting $meeting, Staff $teacher): array
    {
        $bookings = PtaBooking::with(['guardian', 'student.currentEnrolment.stream'])
            ->where(['pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id])->get()
            ->keyBy(fn (PtaBooking $b) => substr($b->starts_at, 0, 5));
        $blocked = self::setting($meeting, $teacher)->blocked ?? [];

        return array_map(function (array $slot) use ($bookings, $blocked): array {
            $booking = $bookings->get($slot['start']);

            return [...$slot, 'state' => $booking !== null ? 'booked' : (in_array($slot['start'], $blocked, true) ? 'blocked' : 'free'), 'booking' => $booking];
        }, MeetingSlots::for($meeting));
    }

    public static function setting(PtaMeeting $meeting, Staff $teacher): ?PtaMeetingTeacher
    {
        return PtaMeetingTeacher::where(['pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id])->first();
    }

    /**
     * Each teacher at the meeting with their place and counts, for the head's view.
     *
     * @return list<array{staff: Staff, roles: non-empty-list<string>, location: string|null, booked: int, walk_ins: int, came: int}>
     */
    public static function summary(PtaMeeting $meeting): array
    {
        $bookings = PtaBooking::where('pta_meeting_id', $meeting->id)->get()->groupBy('staff_id');
        $places = PtaMeetingTeacher::where('pta_meeting_id', $meeting->id)->pluck('location', 'staff_id');

        return array_values(MeetingRules::teachers($meeting)->map(function (array $t, int $id) use ($bookings, $places): array {
            $list = $bookings->get($id, collect());

            return [
                ...$t,
                'location' => $places->get($id),
                'booked' => $list->whereNotNull('guardian_id')->count(),
                'walk_ins' => $list->whereNull('guardian_id')->count(),
                'came' => $list->whereNotNull('attended_at')->count(),
            ];
        })->all());
    }
}
