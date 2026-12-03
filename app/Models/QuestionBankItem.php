<?php

namespace App\Models;

use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question kept in the school's bank, shaped like a quiz question: options are
 * [{key, text}]; the answer is a list of correct option keys, or of accepted short answers.
 * The fingerprint stops the same question being banked twice.
 *
 * @property QuestionType $type
 * @property QuestionDifficulty|null $difficulty
 * @property list<array{key: string, text: string}>|null $options
 * @property list<string> $answer
 */
#[Fillable(['subject_id', 'class_level_id', 'topic', 'difficulty', 'type', 'prompt', 'options', 'answer', 'marks', 'fingerprint', 'created_by'])]
class QuestionBankItem extends Model
{
    use BelongsToSchool, HasUlids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'difficulty' => QuestionDifficulty::class,
            'options' => 'array',
            'answer' => 'array',
            'marks' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<ClassLevel, $this>
     */
    public function classLevel(): BelongsTo
    {
        return $this->belongsTo(ClassLevel::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The same question typed twice (spacing and capitals aside) has the same fingerprint.
     *
     * @param  list<array{key: string, text: string}>|null  $options
     */
    public static function fingerprint(QuestionType $type, string $prompt, ?array $options): string
    {
        $normalise = fn (string $text): string => mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $text)));

        return sha1($type->value.'|'.$normalise($prompt).'|'.collect($options ?? [])->map(fn (array $option) => $normalise((string) $option['text']))->join('|'));
    }
}
