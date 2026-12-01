<?php

namespace App\Actions\Meetings;

use App\Actions\ParentApp\FindParentChild;
use App\Models\Guardian;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\PtaMeetingTeacher;
use App\Models\Staff;
use App\Models\Student;
use App\Support\Meetings\MeetingSlots;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A parent books, moves or cancels a slot at a PTA meeting (Sprint 12, step 3), while booking is
 * open. Any guardian who can see the child in the app may. One slot per teacher per child; a
 * slot holds one family (choice B); and a parent is never in two places at once, even for
 * different children (choice C). The teacher row is locked while checking, and the unique index
 * is the last guard, so two parents can never take the same slot.
 */
class BookSlot
{
    public const TOPIC_MAX = 200;

    public function book(Guardian $guardian, PtaMeeting $meeting, int $studentId, int $staffId, string $start, string $topic = ''): PtaBooking
    {
        $child = app(FindParentChild::class)->handle($guardian, $studentId)->student;
        $this->assertOpen($meeting);
        $teacher = $this->teacherFor($meeting, $child, $staffId);
        $start = $this->slot($meeting, $start);
        $topic = $this->topic($topic);

        return DB::transaction(function () use ($guardian, $meeting, $child, $teacher, $start, $topic): PtaBooking {
            Staff::whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            if (PtaBooking::where(['pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id, 'student_id' => $child->id])->exists()) {
                throw ValidationException::withMessages(['staff_id' => "You already have a time with {$teacher->full_name} for {$child->first_name}. Change that one instead."]);
            }
            $this->assertFree($meeting, $guardian, $teacher, $start);

            try {
                $booking = PtaBooking::create([
                    'pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id, 'starts_at' => "{$start}:00",
                    'student_id' => $child->id, 'guardian_id' => $guardian->id, 'topic' => $topic,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['starts_at' => 'Someone has just booked that time. Choose another.']);
            }
            activity('meetings')->performedOn($booking)->event('booked')
                ->withProperties(['meeting_id' => $meeting->id, 'staff_id' => $teacher->id, 'student_id' => $child->id, 'starts_at' => $start])->log('slot booked');

            return $booking;
        });
    }

    /**
     * Moves a booking to another free time with the same teacher, in one step (the old time is
     * kept until the new one is safely taken).
     */
    public function move(Guardian $guardian, PtaBooking $booking, string $start): PtaBooking
    {
        $this->assertMine($guardian, $booking);
        $meeting = $booking->meeting;
        $this->assertOpen($meeting);
        $start = $this->slot($meeting, $start);

        return DB::transaction(function () use ($guardian, $booking, $meeting, $start): PtaBooking {
            Staff::whereKey($booking->staff_id)->lockForUpdate()->firstOrFail();
            $this->assertFree($meeting, $guardian, $booking->staff, $start, $booking->id);
            $old = substr($booking->starts_at, 0, 5);
            try {
                $booking->forceFill(['starts_at' => "{$start}:00"])->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['starts_at' => 'Someone has just booked that time. Choose another.']);
            }
            activity('meetings')->performedOn($booking)->event('moved')->withProperties(['from' => $old, 'to' => $start])->log('booking moved');

            return $booking;
        });
    }

    public function cancel(Guardian $guardian, PtaBooking $booking): void
    {
        $this->assertMine($guardian, $booking);
        $this->assertOpen($booking->meeting);
        activity('meetings')->performedOn($booking)->event('cancelled')
            ->withProperties(['staff_id' => $booking->staff_id, 'student_id' => $booking->student_id, 'starts_at' => substr($booking->starts_at, 0, 5)])->log('booking cancelled');
        $booking->delete();
    }

    /**
     * Free times with a teacher: the meeting's slots less the teacher's blocked and booked ones.
     *
     * @param  array<int, string>|null  $blocked
     * @param  array<int, string>|null  $booked
     * @return list<string>
     */
    public static function freeTimes(PtaMeeting $meeting, Staff $teacher, ?array $blocked = null, ?array $booked = null): array
    {
        $blocked ??= PtaMeetingTeacher::where(['pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id])->value('blocked') ?? [];
        $booked ??= MeetingRules::bookedStarts($meeting, $teacher);

        return array_values(array_diff(array_column(MeetingSlots::for($meeting), 'start'), (array) $blocked, $booked));
    }

    private function assertOpen(PtaMeeting $meeting): void
    {
        if (! $meeting->bookingIsOpen()) {
            throw ValidationException::withMessages(['meeting' => now()->lt($meeting->booking_opens_at)
                ? 'Booking opens '.$meeting->booking_opens_at->format('D j M \a\t H:i').'.'
                : 'Booking has closed. Please contact the school.']);
        }
    }

    private function assertMine(Guardian $guardian, PtaBooking $booking): void
    {
        abort_unless($booking->guardian_id === $guardian->id, 404);
    }

    private function teacherFor(PtaMeeting $meeting, Student $child, int $staffId): Staff
    {
        foreach (MeetingRules::forStudent($meeting, $child) as $t) {
            if ($t['staff']->id === $staffId) {
                return $t['staff'];
            }
        }

        throw ValidationException::withMessages(['staff_id' => "That teacher is not meeting {$child->first_name}'s parents at this meeting."]);
    }

    private function slot(PtaMeeting $meeting, string $start): string
    {
        $start = substr(trim($start), 0, 5);
        if (! in_array($start, array_column(MeetingSlots::for($meeting), 'start'), true)) {
            throw ValidationException::withMessages(['starts_at' => 'Choose one of the times shown.']);
        }

        return $start;
    }

    private function topic(string $topic): ?string
    {
        $topic = trim($topic);
        if (mb_strlen($topic) > self::TOPIC_MAX) {
            throw ValidationException::withMessages(['topic' => 'Keep it under '.self::TOPIC_MAX.' characters.']);
        }

        return $topic === '' ? null : $topic;
    }

    /**
     * The teacher is free then, and the parent is not with another teacher at that time.
     */
    private function assertFree(PtaMeeting $meeting, Guardian $guardian, Staff $teacher, string $start, ?int $ignore = null): void
    {
        if (! in_array($start, self::freeTimes($meeting, $teacher), true)) {
            throw ValidationException::withMessages(['starts_at' => "{$teacher->full_name} is not free at {$start}. Choose another time."]);
        }
        $clash = PtaBooking::with('staff')->where(['pta_meeting_id' => $meeting->id, 'guardian_id' => $guardian->id, 'starts_at' => "{$start}:00"])
            ->when($ignore !== null, fn ($q) => $q->whereKeyNot($ignore))->first();
        if ($clash !== null) {
            throw ValidationException::withMessages(['starts_at' => "You are with {$clash->staff->full_name} at {$start}. Choose another time."]);
        }
    }
}
