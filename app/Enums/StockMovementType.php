<?php

namespace App\Enums;

/**
 * Why stock moved in or out of the store (Sprint 17). The sign of the quantity says which way.
 */
enum StockMovementType: string
{
    case Received = 'received'; // a delivery from a supplier
    case Adjusted = 'adjusted'; // damaged, lost, found, or an opening balance
    case Sold = 'sold'; // sold to a pupil at the counter
    case Returned = 'returned'; // a pupil brought a sold item back
    case Issued = 'issued'; // given to a department on a staff request
    case Counted = 'counted'; // the difference found at a stock-take

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::Adjusted => 'Adjusted',
            self::Sold => 'Sold',
            self::Returned => 'Returned',
            self::Issued => 'Issued',
            self::Counted => 'Stock-take',
        };
    }
}
