<?php

namespace App\Enums;

/**
 * Whether candidates can start an entrance exam with their code.
 */
enum EntranceExamStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Open => 'Open',
            self::Closed => 'Closed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'gold',
            self::Open => 'naija',
            self::Closed => 'neutral',
        };
    }

    /**
     * What it means for a family who types their code.
     */
    public function hint(): string
    {
        return match ($this) {
            self::Draft => 'Being prepared: codes don’t open it yet.',
            self::Open => 'Candidates with a code can start.',
            self::Closed => 'Closed: no one new can start.',
        };
    }
}
