<?php

namespace App\Enums;

/**
 * Where an exeat request stands.
 */
enum ExeatStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case Out = 'out';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for the house master',
            self::Approved => 'Approved',
            self::Declined => 'Declined',
            self::Cancelled => 'Cancelled',
            self::Out => 'Out of school',
            self::Returned => 'Back at school',
        };
    }
}
