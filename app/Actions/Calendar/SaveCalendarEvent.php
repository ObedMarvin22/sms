<?php

namespace App\Actions\Calendar;

use App\Actions\Students\Enrolments;
use App\Enums\CalendarEventKind;
use App\Enums\PermissionKey;
use App\Models\AcademicYear;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Support\Calendar\GhanaPublicHolidays;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes and removes dates on the school calendar (Parent app 2). Staff who manage the
 * school's settings may. Every change is in the `calendar` activity log.
 */
class SaveCalendarEvent
{
    /** The longest one entry may run, in days (a long vacation is set by the terms instead). */
    public const MAX_DAYS = 31;

    /**
     * @param  array{title?: string, kind?: string, starts_on?: string, ends_on?: string, starts_at?: string|null, note?: string|null}  $data
     */
    public function handle(User $by, array $data, ?CalendarEvent $event = null): CalendarEvent
    {
        self::authorize($by);

        $title = trim((string) ($data['title'] ?? ''));
        if (mb_strlen($title) < 2 || mb_strlen($title) > 100) {
            throw ValidationException::withMessages(['title' => 'Give it a name of up to 100 characters.']);
        }
        $kind = CalendarEventKind::tryFrom((string) ($data['kind'] ?? '')) ?? throw ValidationException::withMessages(['kind' => 'Choose holiday, closure or event.']);
        $from = Enrolments::date((string) ($data['starts_on'] ?? '') ?: 'missing', 'starts_on');
        $to = ($data['ends_on'] ?? '') === '' ? $from : Enrolments::date((string) $data['ends_on'], 'ends_on');
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['ends_on' => 'The last day cannot be before the first.']);
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['ends_on' => 'One entry covers up to '.self::MAX_DAYS.' days. The long vacation is the gap between terms.']);
        }

        $time = trim((string) ($data['starts_at'] ?? ''));
        if ($time !== '') {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
                throw ValidationException::withMessages(['starts_at' => 'Enter a time like 15:00.']);
            }
            if ($kind !== CalendarEventKind::Event || ! $from->equalTo($to)) {
                throw ValidationException::withMessages(['starts_at' => 'Only a one-day event has a start time.']);
            }
        }
        $note = trim((string) ($data['note'] ?? ''));
        if (mb_strlen($note) > 255) {
            throw ValidationException::withMessages(['note' => 'Keep the note under 255 characters.']);
        }

        $event ??= new CalendarEvent(['created_by' => $by->id]);
        $event->fill([
            'title' => $title, 'kind' => $kind, 'starts_on' => $from, 'ends_on' => $to,
            'starts_at' => $time === '' ? null : $time.':00', 'note' => $note === '' ? null : $note,
        ])->save();

        return $event;
    }

    public function delete(User $by, CalendarEvent $event): void
    {
        self::authorize($by);
        $event->delete();
    }

    /**
     * Adds Ghana's public holidays for the calendar years the academic year spans, skipping any
     * already there (same name and day). Returns how many were added.
     */
    public function addPublicHolidays(User $by, AcademicYear $year): int
    {
        self::authorize($by);

        return DB::transaction(function () use ($by, $year): int {
            $added = 0;
            for ($y = $year->starts_on->year; $y <= $year->ends_on->year; $y++) {
                foreach (GhanaPublicHolidays::for($y) as $holiday) {
                    if ($holiday['date']->lt($year->starts_on) || $holiday['date']->gt($year->ends_on)) {
                        continue;
                    }
                    $exists = CalendarEvent::whereDate('starts_on', $holiday['date'])->where('title', $holiday['title'])->exists();
                    if (! $exists) {
                        CalendarEvent::create([
                            'title' => $holiday['title'], 'kind' => CalendarEventKind::Holiday, 'starts_on' => $holiday['date'],
                            'ends_on' => $holiday['date'], 'created_by' => $by->id,
                        ]);
                        $added++;
                    }
                }
            }

            return $added;
        });
    }

    public static function authorize(User $user): void
    {
        if (! $user->can(PermissionKey::SettingsManage->value)) {
            throw new AuthorizationException('Only staff who manage the school settings can change the calendar.');
        }
    }
}
