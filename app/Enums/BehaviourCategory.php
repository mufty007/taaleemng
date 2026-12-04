<?php

namespace App\Enums;

/**
 * What a merit or incident was for, with the points it usually carries.
 */
enum BehaviourCategory: string
{
    case Academic = 'academic';
    case Helpfulness = 'helpfulness';
    case Leadership = 'leadership';
    case GoodConduct = 'good_conduct';
    case SportsArts = 'sports_arts';
    case Lateness = 'lateness';
    case Uniform = 'uniform';
    case Phone = 'phone';
    case Disrespect = 'disrespect';
    case Truancy = 'truancy';
    case Fighting = 'fighting';
    case Bullying = 'bullying';
    case Vandalism = 'vandalism';
    case ExamMalpractice = 'exam_malpractice';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Academic => 'Academic excellence',
            self::Helpfulness => 'Helpfulness',
            self::Leadership => 'Leadership',
            self::GoodConduct => 'Good conduct',
            self::SportsArts => 'Sports, arts or clubs',
            self::Lateness => 'Lateness',
            self::Uniform => 'Uniform or appearance',
            self::Phone => 'Phone or gadget',
            self::Disrespect => 'Disrespect',
            self::Truancy => 'Truancy (left school or class)',
            self::Fighting => 'Fighting',
            self::Bullying => 'Bullying',
            self::Vandalism => 'Damage to property',
            self::ExamMalpractice => 'Exam malpractice',
            self::Other => 'Other',
        };
    }

    public function kind(): ?BehaviourKind
    {
        return match ($this) {
            self::Academic, self::Helpfulness, self::Leadership, self::GoodConduct, self::SportsArts => BehaviourKind::Merit,
            self::Other => null,
            default => BehaviourKind::Incident,
        };
    }

    /**
     * Points for (merits) or against (incidents), before any change by the teacher.
     */
    public function points(BehaviourKind $kind): int
    {
        $size = match ($this) {
            self::Academic, self::Leadership, self::Disrespect, self::Truancy => 3,
            self::Helpfulness, self::SportsArts, self::Phone => 2,
            self::Vandalism => 4,
            self::Fighting, self::Bullying => 5,
            self::ExamMalpractice => 8,
            default => 1,
        };

        return $kind === BehaviourKind::Merit ? $size : -$size;
    }

    /**
     * @return array<string, string>
     */
    public static function optionsFor(BehaviourKind $kind): array
    {
        return collect(self::cases())
            ->filter(fn (self $category) => $category->kind() === $kind || $category->kind() === null)
            ->mapWithKeys(fn (self $category) => [$category->value => $category->label()])
            ->all();
    }
}
