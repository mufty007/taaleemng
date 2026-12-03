<?php

namespace App\Enums;

/**
 * How a special exam paper is sat: on paper with marks typed in, or on the computer.
 */
enum PaperMode: string
{
    case Paper = 'paper';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Paper => 'On paper',
            self::Online => 'On the computer (CBT)',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $mode) => [$mode->value => $mode->label()])->all();
    }
}
