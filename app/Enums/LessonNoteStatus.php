<?php

namespace App\Enums;

/**
 * Where a lesson note is: being written, waiting for review, approved, or sent back.
 */
enum LessonNoteStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Waiting for review',
            self::Approved => 'Approved',
            self::Returned => 'Returned',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Submitted => 'gold',
            self::Approved => 'naija',
            self::Returned => 'danger',
        };
    }

    /**
     * The author can still change it.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Returned;
    }
}
