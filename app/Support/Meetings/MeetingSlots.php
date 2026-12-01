<?php

namespace App\Support\Meetings;

use App\Models\PtaMeeting;

/**
 * A meeting day's slots (Sprint 12): from the start to the end in steps of the slot length,
 * leaving out any slot that would run into the break. Every teacher has the same slots; a
 * teacher can block some of theirs (step 2).
 */
final class MeetingSlots
{
    /**
     * @return list<array{start: string, end: string}> "HH:MM"
     */
    public static function for(PtaMeeting $meeting): array
    {
        $start = self::minutes($meeting->starts_at);
        $end = self::minutes($meeting->ends_at);
        $breakStart = $meeting->break_starts_at === null ? null : self::minutes($meeting->break_starts_at);
        $breakEnd = $meeting->break_ends_at === null ? null : self::minutes($meeting->break_ends_at);

        $slots = [];
        for ($at = $start; $at + $meeting->slot_minutes <= $end; $at += $meeting->slot_minutes) {
            $finish = $at + $meeting->slot_minutes;
            if ($breakStart !== null && $breakEnd !== null && $at < $breakEnd && $breakStart < $finish) {
                continue;
            }
            $slots[] = ['start' => self::time($at), 'end' => self::time($finish)];
        }

        return $slots;
    }

    public static function minutes(string $time): int
    {
        [$h, $m] = array_map(intval(...), explode(':', $time) + [0, 0]);

        return $h * 60 + $m;
    }

    public static function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
