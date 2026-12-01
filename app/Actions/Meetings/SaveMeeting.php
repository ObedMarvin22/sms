<?php

namespace App\Actions\Meetings;

use App\Actions\Calendar\SaveCalendarEvent;
use App\Actions\Students\Enrolments;
use App\Enums\PermissionKey;
use App\Models\CalendarEvent;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Meetings\MeetingSlots;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets up a PTA meeting day (Sprint 12, step 1; Obed's choice E: staff who manage the school's
 * settings): its date and hours, slot length and optional break, the booking window, who meets
 * parents, and which classes. The day goes on the school calendar, and moves with it.
 */
class SaveMeeting
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $by, array $data, ?PtaMeeting $meeting = null): PtaMeeting
    {
        self::authorize($by);

        $title = trim((string) ($data['title'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 100) {
            throw ValidationException::withMessages(['title' => 'Give the meeting a name of up to 100 characters.']);
        }
        $day = Enrolments::date((string) ($data['meets_on'] ?? '') ?: 'missing', 'meets_on');
        if ($meeting === null && $day->lt(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['meets_on' => 'Choose today or a later day.']);
        }

        $time = function (string $field, bool $required) use ($data): ?string {
            $value = trim((string) ($data[$field] ?? ''));
            if ($value === '' && ! $required) {
                return null;
            }
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) !== 1) {
                throw ValidationException::withMessages([$field => 'Enter a time like 14:00.']);
            }

            return $value;
        };
        $starts = (string) $time('starts_at', true);
        $ends = (string) $time('ends_at', true);
        if ($ends <= $starts) {
            throw ValidationException::withMessages(['ends_at' => 'The meeting must end after it starts.']);
        }
        $slot = (int) ($data['slot_minutes'] ?? 0);
        if ($slot < 5 || $slot > 30) {
            throw ValidationException::withMessages(['slot_minutes' => 'Make each slot 5 to 30 minutes.']);
        }
        $breakStart = $time('break_starts_at', false);
        $breakEnd = $time('break_ends_at', false);
        if (($breakStart === null) !== ($breakEnd === null) || ($breakStart !== null && ($breakEnd <= $breakStart || $breakStart < $starts || $breakEnd > $ends))) {
            throw ValidationException::withMessages(['break_starts_at' => 'Give the break a start and an end inside the meeting hours, or leave both empty.']);
        }

        $opens = $this->moment((string) ($data['booking_opens_at'] ?? ''), 'booking_opens_at');
        $closes = $this->moment((string) ($data['booking_closes_at'] ?? ''), 'booking_closes_at');
        if ($closes->lte($opens)) {
            throw ValidationException::withMessages(['booking_closes_at' => 'Booking must close after it opens.']);
        }
        if ($closes->gt(CarbonImmutable::parse($day->toDateString().' '.$starts))) {
            throw ValidationException::withMessages(['booking_closes_at' => 'Booking must close before the meeting starts.']);
        }

        $teachers = (string) ($data['teachers'] ?? PtaMeeting::ALL_TEACHERS);
        if (! in_array($teachers, [PtaMeeting::CLASS_TEACHERS, PtaMeeting::ALL_TEACHERS], true)) {
            throw ValidationException::withMessages(['teachers' => 'Choose class teachers only, or all teachers.']);
        }
        $classIds = array_values(array_unique(array_map(intval(...), (array) ($data['school_class_ids'] ?? []))));
        if ($classIds !== [] && SchoolClass::whereKey($classIds)->count() !== count($classIds)) {
            throw ValidationException::withMessages(['school_class_ids' => 'Choose classes from the list.']);
        }
        $note = trim((string) ($data['note'] ?? ''));
        if (mb_strlen($note) > 255) {
            throw ValidationException::withMessages(['note' => 'Keep the note under 255 characters.']);
        }

        $fields = [
            'title' => $title, 'meets_on' => $day, 'starts_at' => "{$starts}:00", 'ends_at' => "{$ends}:00", 'slot_minutes' => $slot,
            'break_starts_at' => $breakStart === null ? null : "{$breakStart}:00", 'break_ends_at' => $breakEnd === null ? null : "{$breakEnd}:00",
            'booking_opens_at' => $opens, 'booking_closes_at' => $closes, 'teachers' => $teachers,
            'school_class_ids' => $classIds === [] ? null : $classIds, 'note' => $note === '' ? null : $note,
        ];
        $probe = new PtaMeeting($fields);
        $slots = array_column(MeetingSlots::for($probe), 'start');
        if ($slots === []) {
            throw ValidationException::withMessages(['slot_minutes' => 'There is no room for a slot in those hours.']);
        }
        if ($meeting !== null) {
            $this->keepBookings($meeting, $day, $slots);
        }

        return DB::transaction(function () use ($by, $meeting, $fields, $day, $starts, $title, $note): PtaMeeting {
            $meeting ??= new PtaMeeting(['created_by' => $by->id]);
            $meeting->fill($fields)->save();

            // On the school calendar as an event at its start time.
            $event = app(SaveCalendarEvent::class)->handle($by, [
                'title' => $title, 'kind' => 'event', 'starts_on' => $day->toDateString(), 'starts_at' => $starts,
                'note' => $note === '' ? 'Book a time with your child\'s teachers in the parent app.' : $note,
            ], $meeting->calendar_event_id === null ? null : CalendarEvent::find($meeting->calendar_event_id)); // by id: a cached empty relation would add a second entry
            $meeting->forceFill(['calendar_event_id' => $event->id])->save();

            return $meeting;
        });
    }

    /**
     * Once parents have booked, the day stays put and every booked time must still be a slot:
     * an edit never quietly strands a family's booking.
     *
     * @param  list<string>  $slots
     */
    private function keepBookings(PtaMeeting $meeting, CarbonImmutable $day, array $slots): void
    {
        $booked = PtaBooking::where('pta_meeting_id', $meeting->id)->pluck('starts_at')->map(fn ($t) => substr((string) $t, 0, 5))->unique();
        if ($booked->isEmpty()) {
            return;
        }
        if (! $day->isSameDay($meeting->meets_on)) {
            throw ValidationException::withMessages(['meets_on' => "Parents have booked {$booked->count()} times, so the day can't change. Ask them to cancel first."]);
        }
        $lost = $booked->diff($slots)->sort()->values();
        if ($lost->isNotEmpty()) {
            throw ValidationException::withMessages(['slot_minutes' => 'Parents have booked '.$lost->implode(', ').', which would no longer be times at this meeting.']);
        }
    }

    private function moment(string $value, string $field): CarbonImmutable
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([$field => 'Enter a date and time.']);
        }

        return CarbonImmutable::parse($value);
    }

    public static function authorize(User $user): void
    {
        if (! $user->can(PermissionKey::SettingsManage->value)) {
            throw new AuthorizationException('Only staff who manage the school settings can set up PTA meetings.');
        }
    }
}
