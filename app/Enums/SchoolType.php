<?php

namespace App\Enums;

enum SchoolType: string
{
    case NurseryPrimary = 'nursery_primary';
    case Secondary = 'secondary';
    case Combined = 'combined';
    case Islamiyya = 'islamiyya';
    case IntegratedIslamiyya = 'integrated_islamiyya';

    public function label(): string
    {
        return match ($this) {
            self::NurseryPrimary => 'Nursery & Primary',
            self::Secondary => 'Secondary (JSS & SSS)',
            self::Combined => 'Nursery to SSS',
            self::Islamiyya => 'Islamiyya / Qur’anic',
            self::IntegratedIslamiyya => 'Conventional + Islamiyya',
        };
    }

    /**
     * Whether the school teaches Islamiyya subjects (Arabic, Qur’an, Hadith and Fiqh).
     */
    public function teachesIslamiyya(): bool
    {
        return $this === self::Islamiyya || $this === self::IntegratedIslamiyya;
    }
}
