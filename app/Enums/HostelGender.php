<?php

namespace App\Enums;

enum HostelGender: string
{
    case Male = 'male';
    case Female = 'female';
    case Mixed = 'mixed';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'Boys',
            self::Female => 'Girls',
            self::Mixed => 'Mixed',
        };
    }

    public function admits(Gender $gender): bool
    {
        return $this === self::Mixed || $this->value === $gender->value;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $gender) => [$gender->value => $gender->label()])->all();
    }
}
