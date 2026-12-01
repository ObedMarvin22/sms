<?php

namespace App\Enums;

/**
 * A term's timetable: staff build a draft; parents and teachers see it once published.
 */
enum TimetableStatus: string
{
    case Draft = 'draft';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
        };
    }
}
