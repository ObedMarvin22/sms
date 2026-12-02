<?php

namespace App\Enums;

/**
 * A month's payroll (Sprint 15): worked out and changed as a draft, submitted for approval,
 * approved (locked for ever), then marked paid when the school has paid everyone.
 */
enum PayrollStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Waiting for approval',
            self::Approved => 'Approved',
            self::Paid => 'Paid',
        };
    }

    public function locked(): bool
    {
        return $this === self::Approved || $this === self::Paid;
    }
}
