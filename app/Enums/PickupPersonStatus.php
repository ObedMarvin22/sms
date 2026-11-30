<?php

namespace App\Enums;

/**
 * A pickup person waits for the guardian's SMS confirmation, then may collect until removed.
 */
enum PickupPersonStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for your confirmation code',
            self::Active => 'Can collect',
            self::Removed => 'Removed',
        };
    }
}
