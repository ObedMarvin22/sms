<?php

namespace App\Enums;

/**
 * The kind of engagement (Sprint 14, Obed's choice F). Payroll (Sprint 15) reads it: national
 * service personnel and volunteers pay no SSNIT.
 */
enum StaffKind: string
{
    case Permanent = 'permanent';
    case Contract = 'contract';
    case PartTime = 'part_time';
    case NationalService = 'national_service';
    case Volunteer = 'volunteer';

    public function label(): string
    {
        return match ($this) {
            self::Permanent => 'Permanent',
            self::Contract => 'Contract',
            self::PartTime => 'Part-time',
            self::NationalService => 'National service',
            self::Volunteer => 'Volunteer',
        };
    }

    public function paysSsnit(): bool
    {
        return ! in_array($this, [self::NationalService, self::Volunteer], true);
    }
}
