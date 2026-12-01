<?php

namespace App\Enums;

/**
 * Why a parent says their child will be away (Parent app 2).
 */
enum AbsenceReason: string
{
    case Sick = 'sick';
    case Appointment = 'appointment';
    case Family = 'family';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Sick => 'Sick',
            self::Appointment => 'Hospital or clinic appointment',
            self::Family => 'Family matter',
            self::Other => 'Other',
        };
    }
}
