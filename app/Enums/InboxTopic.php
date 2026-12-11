<?php

namespace App\Enums;

/**
 * What a parent's message to the school is about. It decides who on the staff sees it:
 * fees go to the bursary as well as the office; anything about a child also goes to
 * the child's form teacher.
 */
enum InboxTopic: string
{
    case General = 'general';
    case Fees = 'fees';
    case Lessons = 'class';
    case Absence = 'absence';
    case Welfare = 'welfare';

    public function label(): string
    {
        return match ($this) {
            self::General => 'General enquiry',
            self::Fees => 'Fees & payments',
            self::Lessons => 'Class & lessons',
            self::Absence => 'Absence or lateness',
            self::Welfare => 'Health & welfare',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::General => 'message-circle',
            self::Fees => 'receipt-text',
            self::Lessons => 'book-open',
            self::Absence => 'user-x',
            self::Welfare => 'heart-pulse',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $topic) => [$topic->value => $topic->label()])->all();
    }
}
