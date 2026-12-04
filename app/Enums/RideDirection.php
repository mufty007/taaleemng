<?php

namespace App\Enums;

enum RideDirection: string
{
    case Both = 'both';
    case Morning = 'morning';
    case Afternoon = 'afternoon';

    public function label(): string
    {
        return match ($this) {
            self::Both => 'Both ways',
            self::Morning => 'Mornings only',
            self::Afternoon => 'Afternoons only',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $direction) => [$direction->value => $direction->label()])->all();
    }
}
