<?php

namespace App\Enums;

enum SickbayOutcome: string
{
    case BackToClass = 'back_to_class';
    case Rested = 'rested';
    case SentHome = 'sent_home';
    case Referred = 'referred';

    public function label(): string
    {
        return match ($this) {
            self::BackToClass => 'Back to class',
            self::Rested => 'Rested in the sickbay',
            self::SentHome => 'Sent home',
            self::Referred => 'Referred to hospital',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::BackToClass => 'naija',
            self::Rested => 'brand',
            self::SentHome => 'gold',
            self::Referred => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $outcome) => [$outcome->value => $outcome->label()])->all();
    }
}
