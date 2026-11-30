<?php

namespace App\Enums;

/**
 * Who a pickup person is. Drivers and riders also give their vehicle.
 */
enum PickupPersonKind: string
{
    case Relative = 'relative';
    case Driver = 'driver';
    case Rider = 'rider';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Relative => 'Relative or family friend',
            self::Driver => 'Driver',
            self::Rider => 'Motorbike rider',
            self::Other => 'Other',
        };
    }

    public function hasVehicle(): bool
    {
        return $this === self::Driver || $this === self::Rider;
    }
}
