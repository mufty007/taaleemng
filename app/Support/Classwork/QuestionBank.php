<?php

namespace App\Support\Classwork;

use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Models\EntranceExamQuestion;
use App\Models\QuestionBankItem;
use App\Models\QuizQuestion;
use App\Models\SpecialExamQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Keeping questions in the school's bank and finding them again. Questions are banked
 * by subject, class level and topic; the same question is only ever banked once.
 */
final class QuestionBank
{
    /**
     * Who may change or remove a banked question: whoever wrote it, or academic staff.
     */
    public static function canEdit(User $user, QuestionBankItem $item): bool
    {
        return $user->can('academics.manage') || $item->created_by === $user->id;
    }

    /**
     * Bank a list of questions (as QuestionSet::fromRequest returns them). Questions already
     * in the bank are skipped.
     *
     * @param  iterable<array{type: QuestionType, prompt: string, options: list<array{key: string, text: string}>|null, answer: list<string>, marks: int}>  $questions
     * @return array{added: int, duplicates: int}
     */
    public static function add(iterable $questions, ?int $subjectId, ?int $classLevelId, ?string $topic, ?QuestionDifficulty $difficulty, ?User $by): array
    {
        $rows = collect($questions)->map(fn (array $question): array => [
            ...$question,
            'fingerprint' => QuestionBankItem::fingerprint($question['type'], $question['prompt'], $question['options']),
        ])->unique('fingerprint');

        $existing = QuestionBankItem::query()->whereIn('fingerprint', $rows->pluck('fingerprint'))->pluck('fingerprint')->flip();
        $added = 0;

        foreach ($rows as $row) {
            if ($existing->has($row['fingerprint'])) {
                continue;
            }

            QuestionBankItem::query()->create([
                'subject_id' => $subjectId,
                'class_level_id' => $classLevelId,
                'topic' => filled($topic) ? trim((string) $topic) : null,
                'difficulty' => $difficulty,
                'type' => $row['type'],
                'prompt' => $row['prompt'],
                'options' => $row['options'],
                'answer' => $row['answer'],
                'marks' => $row['marks'],
                'fingerprint' => $row['fingerprint'],
                'created_by' => $by?->id,
            ]);
            $added++;
        }

        return ['added' => $added, 'duplicates' => collect($questions)->count() - $added];
    }

    /**
     * Copy stored questions (from a quiz or exam paper) into the bank.
     *
     * @param  Collection<int, QuizQuestion>|Collection<int, SpecialExamQuestion>|Collection<int, EntranceExamQuestion>  $questions
     * @return array{added: int, duplicates: int}
     */
    public static function copy(Collection $questions, ?int $subjectId, ?int $classLevelId, ?string $topic, ?User $by): array
    {
        return self::add($questions->map(fn (QuizQuestion|SpecialExamQuestion|EntranceExamQuestion $question): array => [
            'type' => $question->type,
            'prompt' => (string) $question->prompt,
            'options' => $question->options,
            'answer' => $question->answer,
            'marks' => (int) $question->marks,
        ])->values(), $subjectId, $classLevelId, $topic, null, $by);
    }

    /**
     * Banked questions matching the filters a teacher chose.
     *
     * @param  array{subject?: int|string|null, level?: int|string|null, topic?: string|null, type?: string|null, difficulty?: string|null, q?: string|null}  $filters
     * @return Builder<QuestionBankItem>
     */
    public static function search(array $filters): Builder
    {
        return QuestionBankItem::query()
            ->when(filled($filters['subject'] ?? null), fn (Builder $query) => $query->where('subject_id', (int) $filters['subject']))
            ->when(filled($filters['level'] ?? null), fn (Builder $query) => $query->where('class_level_id', (int) $filters['level']))
            ->when(filled($filters['topic'] ?? null), fn (Builder $query) => $query->where('topic', $filters['topic']))
            ->when(QuestionType::tryFrom((string) ($filters['type'] ?? '')), fn (Builder $query, QuestionType $type) => $query->where('type', $type))
            ->when(QuestionDifficulty::tryFrom((string) ($filters['difficulty'] ?? '')), fn (Builder $query, QuestionDifficulty $difficulty) => $query->where('difficulty', $difficulty))
            ->when(filled($filters['q'] ?? null), fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('prompt', 'like', '%'.addcslashes((string) $filters['q'], '%_\\').'%')
                ->orWhere('topic', 'like', '%'.addcslashes((string) $filters['q'], '%_\\').'%')));
    }

    /**
     * Topics already used for a subject (or every subject), for the topic box's suggestions.
     *
     * @return list<string>
     */
    public static function topics(?int $subjectId = null): array
    {
        return QuestionBankItem::query()
            ->whereNotNull('topic')
            ->when($subjectId, fn (Builder $query) => $query->where('subject_id', $subjectId))
            ->distinct()
            ->orderBy('topic')
            ->pluck('topic')
            ->all();
    }
}
