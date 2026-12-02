<?php

namespace App\Enums;

/**
 * What happened to a rider on a trip (Sprint 16, Obed's choice C). In the morning "dropped off"
 * means arrived at school; in the afternoon it means left at their stop. A pupil who must be met
 * and has nobody approved at the stop is brought back to school.
 */
enum TripStatus: string
{
    case OnBoard = 'on';
    case NotHere = 'not_here';
    case DroppedOff = 'dropped';
    case BackToSchool = 'returned';

    public function label(string $trip = 'afternoon'): string
    {
        return match ($this) {
            self::OnBoard => 'On the bus',
            self::NotHere => 'Not here',
            self::DroppedOff => $trip === 'morning' ? 'At school' : 'Dropped off',
            self::BackToSchool => 'Back to school',
        };
    }
}
