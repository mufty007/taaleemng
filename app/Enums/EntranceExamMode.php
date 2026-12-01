<?php

namespace App\Enums;

/**
 * How an entrance exam is sat: on a computer or phone (marked automatically),
 * or on paper at the school with the scores typed in afterwards.
 */
enum EntranceExamMode: string
{
    case Online = 'online';
    case Paper = 'paper';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'On the computer (CBT)',
            self::Paper => 'On paper',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Online => 'CBT',
            self::Paper => 'Paper',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Online => 'monitor-check',
            self::Paper => 'file-pen-line',
        };
    }
}
