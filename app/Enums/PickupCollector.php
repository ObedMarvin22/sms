<?php

namespace App\Enums;

/**
 * Who a child was handed to at the gate, or why they were held.
 */
enum PickupCollector: string
{
    case Guardian = 'guardian';
    case PickupPerson = 'pickup_person';
    case Substitute = 'substitute';
    case HeadDecision = 'head_decision';
    case NotVerified = 'not_verified';

    public function label(): string
    {
        return match ($this) {
            self::Guardian => 'Parent or guardian',
            self::PickupPerson => 'Authorised pickup person',
            self::Substitute => 'One-time substitute',
            self::HeadDecision => "Head's decision",
            self::NotVerified => 'Could not be verified',
        };
    }
}
