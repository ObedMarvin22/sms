<?php

namespace App\Actions\Hr;

use App\Enums\CalendarEventKind;
use App\Models\CalendarEvent;
use App\Models\LeaveType;
use Carbon\CarbonImmutable;

/**
 * How many days a stretch of leave takes (Sprint 14, Obed's choice C): working-day types count
 * weekdays that are not a public holiday or school closure on the school calendar; calendar-day
 * types (maternity) count every day.
 */
final class LeaveDays
{
    public static function count(LeaveType $type, CarbonImmutable $from, CarbonImmutable $to): int
    {
        if ($to->lt($from)) {
            return 0;
        }
        if ($type->counts === LeaveType::CALENDAR) {
            return (int) $from->diffInDays($to) + 1;
        }

        return count(self::workingDays($from, $to));
    }

    /**
     * Weekdays in the stretch that are not a holiday or closure.
     *
     * @return list<string>
     */
    public static function workingDays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $closed = CalendarEvent::whereIn('kind', [CalendarEventKind::Holiday->value, CalendarEventKind::Closure->value])
            ->whereDate('ends_on', '>=', $from)->whereDate('starts_on', '<=', $to)->get(['starts_on', 'ends_on']);
        $days = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            if (! $day->isWeekend() && ! $closed->contains(fn (CalendarEvent $e) => $day->betweenIncluded($e->starts_on, $e->ends_on))) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }
}
