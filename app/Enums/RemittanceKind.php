<?php

namespace App\Enums;

enum RemittanceKind: string
{
    case Paye = 'paye';
    case Pension = 'pension';
    case Nhf = 'nhf';

    public function label(): string
    {
        return match ($this) {
            self::Paye => 'PAYE tax',
            self::Pension => 'Pension',
            self::Nhf => 'National Housing Fund',
        };
    }
}
