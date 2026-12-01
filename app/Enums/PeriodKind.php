<?php

namespace App\Enums;

/**
 * A row of a bell schedule (timetable). Only lessons hold a subject.
 */
enum PeriodKind: string
{
    case Lesson = 'lesson';
    case Break = 'break';
    case Assembly = 'assembly';

    public function label(): string
    {
        return match ($this) {
            self::Lesson => 'Lesson',
            self::Break => 'Break',
            self::Assembly => 'Assembly',
        };
    }
}
