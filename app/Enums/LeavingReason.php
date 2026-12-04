<?php

namespace App\Enums;

/**
 * Why a student left, and the student status that goes with it.
 */
enum LeavingReason: string
{
    case Graduated = 'graduated';
    case Transferred = 'transferred';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Graduated => 'Completed their studies',
            self::Transferred => 'Transferred to another school',
            self::Withdrawn => 'Withdrawn by the parents',
        };
    }

    public function status(): StudentStatus
    {
        return match ($this) {
            self::Graduated => StudentStatus::Graduated,
            self::Transferred => StudentStatus::Transferred,
            self::Withdrawn => StudentStatus::Withdrawn,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $reason) => [$reason->value => $reason->label()])->all();
    }
}
