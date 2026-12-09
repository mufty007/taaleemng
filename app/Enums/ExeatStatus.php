<?php

namespace App\Enums;

enum ExeatStatus: string
{
    case Approved = 'approved';
    case Out = 'out';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Approved',
            self::Out => 'Out of school',
            self::Returned => 'Returned',
            self::Cancelled => 'Cancelled',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Approved => 'brand',
            self::Out => 'gold',
            self::Returned => 'naija',
            self::Cancelled => 'neutral',
        };
    }
}
