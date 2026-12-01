<?php

namespace App\Support\Timetable;

use App\Enums\SchoolLevel;

/**
 * Typical Ghanaian school days, used to set up a school's bell schedules (all editable):
 * 35-minute periods for nursery to primary, 40-minute periods for JHS and SHS.
 */
final class DefaultBellSchedules
{
    public const PRIMARY = 'Primary day';

    public const SECONDARY = 'Secondary day';

    /**
     * @return array<string, list<array{kind: string, label: string, starts_at: string, ends_at: string}>>
     */
    public static function all(): array
    {
        return [
            self::PRIMARY => self::rows([
                ['assembly', 'Assembly', '08:00', '08:15'],
                ['lesson', 'Period 1', '08:15', '08:50'],
                ['lesson', 'Period 2', '08:50', '09:25'],
                ['lesson', 'Period 3', '09:25', '10:00'],
                ['break', 'Break', '10:00', '10:30'],
                ['lesson', 'Period 4', '10:30', '11:05'],
                ['lesson', 'Period 5', '11:05', '11:40'],
                ['lesson', 'Period 6', '11:40', '12:15'],
                ['break', 'Lunch', '12:15', '12:45'],
                ['lesson', 'Period 7', '12:45', '13:20'],
                ['lesson', 'Period 8', '13:20', '13:55'],
            ]),
            self::SECONDARY => self::rows([
                ['assembly', 'Assembly', '07:30', '07:45'],
                ['lesson', 'Period 1', '07:45', '08:25'],
                ['lesson', 'Period 2', '08:25', '09:05'],
                ['lesson', 'Period 3', '09:05', '09:45'],
                ['break', 'Break', '09:45', '10:15'],
                ['lesson', 'Period 4', '10:15', '10:55'],
                ['lesson', 'Period 5', '10:55', '11:35'],
                ['lesson', 'Period 6', '11:35', '12:15'],
                ['break', 'Lunch', '12:15', '12:55'],
                ['lesson', 'Period 7', '12:55', '13:35'],
                ['lesson', 'Period 8', '13:35', '14:15'],
                ['lesson', 'Period 9', '14:15', '14:55'],
            ]),
        ];
    }

    public static function forLevel(SchoolLevel $level): string
    {
        return in_array($level, [SchoolLevel::Jhs, SchoolLevel::Shs], true) ? self::SECONDARY : self::PRIMARY;
    }

    /**
     * @param  list<array{string, string, string, string}>  $rows
     * @return list<array{kind: string, label: string, starts_at: string, ends_at: string}>
     */
    private static function rows(array $rows): array
    {
        return array_map(fn (array $r) => ['kind' => $r[0], 'label' => $r[1], 'starts_at' => $r[2], 'ends_at' => $r[3]], $rows);
    }
}
