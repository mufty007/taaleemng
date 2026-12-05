<?php

namespace App\Enums;

/**
 * A standing reduction on a student's fees: a discount the school gives (sibling, staff
 * child), or a scholarship someone pays for or the school awards.
 */
enum ConcessionKind: string
{
    case Discount = 'discount';
    case Scholarship = 'scholarship';

    public function label(): string
    {
        return match ($this) {
            self::Discount => 'Discount',
            self::Scholarship => 'Scholarship',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Discount => 'brand',
            self::Scholarship => 'naija',
        };
    }
}
