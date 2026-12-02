<?php

namespace App\Enums;

/**
 * Which of the day's two trips a pupil rides (Sprint 16, Obed's choice C).
 */
enum RiderTrips: string
{
    case Both = 'both';
    case Morning = 'morning';
    case Afternoon = 'afternoon';

    public function label(): string
    {
        return match ($this) {
            self::Both => 'Morning and afternoon',
            self::Morning => 'Morning only',
            self::Afternoon => 'Afternoon only',
        };
    }

    public function rides(string $trip): bool
    {
        return $this === self::Both || $this->value === $trip;
    }
}
