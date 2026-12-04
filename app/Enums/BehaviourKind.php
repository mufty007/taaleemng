<?php

namespace App\Enums;

enum BehaviourKind: string
{
    case Merit = 'merit';
    case Incident = 'incident';

    public function label(): string
    {
        return match ($this) {
            self::Merit => 'Merit',
            self::Incident => 'Incident',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Merit => 'naija',
            self::Incident => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Merit => 'award',
            self::Incident => 'shield-alert',
        };
    }
}
