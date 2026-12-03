<?php

namespace App\Enums;

/**
 * How hard a question bank item is, so a teacher can balance a paper.
 */
enum QuestionDifficulty: string
{
    case Easy = 'easy';
    case Medium = 'medium';
    case Hard = 'hard';

    public function label(): string
    {
        return match ($this) {
            self::Easy => 'Easy',
            self::Medium => 'Medium',
            self::Hard => 'Hard',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Easy => 'naija',
            self::Medium => 'gold',
            self::Hard => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $difficulty) => [$difficulty->value => $difficulty->label()])->all();
    }
}
