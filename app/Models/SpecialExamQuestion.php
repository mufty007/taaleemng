<?php

namespace App\Models;

use App\Enums\QuestionType;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One question on a computer-based special exam paper, shaped like a quiz question:
 * options are [{key, text}]; the answer is a list of correct option keys, or of accepted short answers.
 *
 * @property QuestionType $type
 * @property list<array{key: string, text: string}>|null $options
 * @property list<string> $answer
 */
#[Fillable(['special_exam_paper_id', 'type', 'prompt', 'options', 'answer', 'marks', 'position'])]
class SpecialExamQuestion extends Model
{
    use BelongsToSchool;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'options' => 'array',
            'answer' => 'array',
            'marks' => 'integer',
            'position' => 'integer',
        ];
    }
}
