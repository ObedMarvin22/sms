<?php

namespace App\Enums;

/**
 * How a staff member is paid (Sprint 14): the school pays from its own account using the
 * payroll's payment list (Sprint 15). Orange Tree never holds the money.
 */
enum PayMethod: string
{
    case Bank = 'bank';
    case MobileMoney = 'momo';
    case Cash = 'cash';

    public function label(): string
    {
        return match ($this) {
            self::Bank => 'Bank transfer',
            self::MobileMoney => 'Mobile money',
            self::Cash => 'Cash',
        };
    }
}
