<?php

namespace App\Enums;

enum StaffDocumentKind: string
{
    case Contract = 'contract';
    case Certificate = 'certificate';
    case Licence = 'licence';
    case Identity = 'identity';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Contract => 'Contract',
            self::Certificate => 'Certificate',
            self::Licence => 'Teaching licence',
            self::Identity => 'ID document',
            self::Other => 'Other',
        };
    }
}
