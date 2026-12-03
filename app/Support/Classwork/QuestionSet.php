<?php

namespace App\Support\Classwork;

use App\Enums\QuestionType;
use App\Models\EntranceExamQuestion;
use App\Models\QuestionBankItem;
use App\Models\QuizQuestion;
use App\Models\SpecialExamQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A list of auto-marked questions as the question builder sends and shows it. Shared by
 * classwork quizzes, admissions entrance exams, special exam papers and the question bank,
 * which all store questions the same way.
 */
final class QuestionSet
{
    public const MAX_QUESTIONS = 200;

    /**
     * Validate the builder's whole question list and return it ready to store,
     * numbered from 1 in the order given.
     *
     * @return list<array{type: QuestionType, prompt: string, options: list<array{key: string, text: string}>|null, answer: list<string>, marks: int, position: int}>
     *
     * @throws ValidationException
     */
    public static function fromRequest(Request $request): array
    {
        $data = $request->validate([
            'questions' => ['present', 'array', 'max:'.self::MAX_QUESTIONS],
            'questions.*.type' => ['required', Rule::enum(QuestionType::class)],
            'questions.*.prompt' => ['required', 'string', 'max:2000'],
            'questions.*.marks' => ['required', 'integer', 'between:1,20'],
            'questions.*.options' => ['nullable', 'array', 'max:8'],
            'questions.*.options.*.key' => ['required', 'string', 'max:5'],
            'questions.*.options.*.text' => ['required', 'string', 'max:500'],
            'questions.*.answer' => ['required', 'array', 'min:1'],
            'questions.*.answer.*' => ['required', 'string', 'max:200'],
        ], [
            'questions.*.prompt.required' => 'Every question needs some text.',
            'questions.*.options.*.text.required' => 'Fill in every option, or remove the empty ones.',
            'questions.*.answer.required' => 'Mark the correct answer for every question.',
        ]);

        $rows = [];

        foreach (array_values($data['questions']) as $index => $question) {
            $type = QuestionType::from($question['type']);
            $keys = array_column($question['options'] ?? [], 'key');

            if (in_array($type, [QuestionType::SingleChoice, QuestionType::MultipleChoice], true) && (count($keys) < 2 || array_diff($question['answer'], $keys) !== [])) {
                throw ValidationException::withMessages(["questions.{$index}.answer" => 'Question '.($index + 1).' needs at least two options and a correct answer chosen from them.']);
            }

            $rows[] = [
                'type' => $type,
                'prompt' => $question['prompt'],
                'options' => match ($type) {
                    QuestionType::TrueFalse => [['key' => 'true', 'text' => 'True'], ['key' => 'false', 'text' => 'False']],
                    QuestionType::ShortAnswer => null,
                    default => array_values($question['options'] ?? []),
                },
                'answer' => array_values($question['answer']),
                'marks' => (int) $question['marks'],
                'position' => $index + 1,
            ];
        }

        return $rows;
    }

    /**
     * Stored questions as the builder edits them. Short answers are one line: "Abuja | FCT".
     *
     * @template TQuestion of QuizQuestion|EntranceExamQuestion|SpecialExamQuestion|QuestionBankItem
     *
     * @param  Collection<int, TQuestion>  $questions
     * @return Collection<int, array{type: string, prompt: string, options: list<array{key: string, text: string}>, answer: list<string>, marks: int}>
     */
    public static function forBuilder(Collection $questions): Collection
    {
        return $questions->map(fn (QuizQuestion|EntranceExamQuestion|SpecialExamQuestion|QuestionBankItem $question): array => [
            'type' => $question->type->value,
            'prompt' => $question->prompt,
            'options' => $question->options ?? [],
            'answer' => $question->type === QuestionType::ShortAnswer ? [implode(' | ', $question->answer)] : $question->answer,
            'marks' => $question->marks,
        ])->values();
    }

    /**
     * Marks earned for a set of answers keyed by question id.
     *
     * @template TQuestion of QuizQuestion|EntranceExamQuestion|SpecialExamQuestion|QuestionBankItem
     *
     * @param  Collection<int, TQuestion>  $questions
     * @param  array<int|string, mixed>  $answers
     */
    public static function score(Collection $questions, array $answers): float
    {
        return (float) $questions->sum(fn (QuizQuestion|EntranceExamQuestion|SpecialExamQuestion|QuestionBankItem $question): int => $question->type->isCorrect($question->answer, $answers[$question->id] ?? null) ? $question->marks : 0);
    }

    /**
     * The questions in a shuffled order that stays the same for one person, so the
     * paper doesn't rearrange itself when they reload the page.
     *
     * @template TQuestion of QuizQuestion|EntranceExamQuestion|SpecialExamQuestion|QuestionBankItem
     *
     * @param  Collection<int, TQuestion>  $questions
     * @return Collection<int, TQuestion>
     */
    public static function shuffledFor(Collection $questions, string $seed): Collection
    {
        return $questions->sortBy(fn (QuizQuestion|EntranceExamQuestion|SpecialExamQuestion|QuestionBankItem $question): string => hash('sha256', $seed.'|'.$question->id))->values();
    }

    /**
     * Answers as autosaved: blanks dropped.
     *
     * @param  array<int|string, mixed>  $answers
     * @return array<int|string, mixed>
     */
    public static function withoutBlanks(array $answers): array
    {
        return array_filter($answers, fn ($value) => $value !== null && $value !== '' && $value !== []);
    }
}
