<?php

namespace App\Enums;

/**
 * What a date on the school calendar is (Parent app 2). Holidays and closures mean no school.
 */
enum CalendarEventKind: string
{
    case Holiday = 'holiday';
    case Closure = 'closure';
    case Event = 'event';

    public function label(): string
    {
        return match ($this) {
            self::Holiday => 'Public holiday',
            self::Closure => 'School closed',
            self::Event => 'School event',
        };
    }

    /**
     * No school that day: no register, no absence report.
     */
    public function closesSchool(): bool
    {
        return $this !== self::Event;
    }
}
