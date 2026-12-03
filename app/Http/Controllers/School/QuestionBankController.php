<?php

namespace App\Http\Controllers\School;

use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Models\ClassLevel;
use App\Models\QuestionBankItem;
use App\Models\Quiz;
use App\Models\Subject;
use App\Support\Classwork\ClassworkAccess;
use App\Support\Classwork\QuestionBank;
use App\Support\Classwork\QuestionSet;
use App\Support\Tenancy\TenantRule;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The school's question bank: browse it, add questions by subject, class and topic,
 * fix or remove a question, and pull questions into a quiz or exam paper.
 */
class QuestionBankController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->only(['subject', 'level', 'topic', 'type', 'difficulty', 'q']);
        $items = QuestionBank::search($filters)
            ->with(['subject', 'classLevel', 'creator'])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('school.question-bank.index', [
            'items' => $items,
            'filters' => $filters,
            'total' => QuestionBankItem::query()->count(),
            'bySubject' => QuestionBankItem::query()->whereNotNull('subject_id')->selectRaw('subject_id, count(*) as total')->groupBy('subject_id')->pluck('total', 'subject_id'),
            ...$this->options($request->integer('subject') ?: null),
        ]);
    }

    public function create(Request $request): View
    {
        return view('school.question-bank.builder', [
            'item' => null,
            'questions' => [],
            'meta' => [
                'subject_id' => $request->integer('subject') ?: null,
                'class_level_id' => $request->integer('level') ?: null,
                'topic' => (string) $request->query('topic', ''),
                'difficulty' => '',
            ],
            ...$this->options(),
        ]);
    }

    /**
     * Bank the builder's questions (JSON).
     */
    public function store(Request $request): JsonResponse
    {
        $meta = $this->meta($request);
        $questions = QuestionSet::fromRequest($request);

        if ($questions === []) {
            throw ValidationException::withMessages(['questions' => 'Add at least one question.']);
        }

        $result = QuestionBank::add($questions, $meta['subject_id'], $meta['class_level_id'], $meta['topic'], $meta['difficulty'], $request->user());

        if ($result['added'] > 0) {
            activity('academics')->log("added {$result['added']} ".str('question')->plural($result['added']).' to the question bank');
        }

        $request->session()->flash('status', $this->summary($result));

        return response()->json([...$result, 'redirect' => route('school.question-bank.index', array_filter(['subject' => $meta['subject_id'], 'level' => $meta['class_level_id']]))]);
    }

    public function edit(Request $request, QuestionBankItem $item): View
    {
        abort_unless(QuestionBank::canEdit($request->user(), $item), 403);

        return view('school.question-bank.builder', [
            'item' => $item,
            'questions' => QuestionSet::forBuilder(collect([$item])),
            'meta' => [
                'subject_id' => $item->subject_id,
                'class_level_id' => $item->class_level_id,
                'topic' => (string) $item->topic,
                'difficulty' => $item->difficulty->value ?? '',
            ],
            ...$this->options(),
        ]);
    }

    /**
     * Save a banked question (JSON from the single-question builder).
     */
    public function update(Request $request, QuestionBankItem $item): JsonResponse
    {
        abort_unless(QuestionBank::canEdit($request->user(), $item), 403);

        $meta = $this->meta($request);
        $questions = QuestionSet::fromRequest($request);

        if (count($questions) !== 1) {
            throw ValidationException::withMessages(['questions' => 'Keep exactly one question here. Add new ones from “Add questions”.']);
        }

        $question = $questions[0];
        $fingerprint = QuestionBankItem::fingerprint($question['type'], $question['prompt'], $question['options']);

        if (QuestionBankItem::query()->where('fingerprint', $fingerprint)->whereKeyNot($item->id)->exists()) {
            throw ValidationException::withMessages(['questions' => 'That question is already in the bank.']);
        }

        $item->update([
            ...$meta,
            'type' => $question['type'],
            'prompt' => $question['prompt'],
            'options' => $question['options'],
            'answer' => $question['answer'],
            'marks' => $question['marks'],
            'fingerprint' => $fingerprint,
        ]);

        $request->session()->flash('status', 'Question saved.');

        return response()->json(['saved' => 1, 'redirect' => route('school.question-bank.index', array_filter(['subject' => $item->subject_id]))]);
    }

    public function destroy(Request $request, QuestionBankItem $item): RedirectResponse
    {
        abort_unless(QuestionBank::canEdit($request->user(), $item), 403);

        $item->delete();

        return back()->with('status', 'Question removed from the bank.');
    }

    /**
     * Questions for the "Add from question bank" picker, ready to drop into a builder.
     */
    public function search(Request $request): JsonResponse
    {
        $items = QuestionBank::search($request->only(['subject', 'level', 'topic', 'type', 'difficulty', 'q']))
            ->with(['subject', 'classLevel'])
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json([
            'topics' => QuestionBank::topics($request->integer('subject') ?: null),
            'items' => $items->map(fn (QuestionBankItem $item): array => [
                'id' => $item->ulid,
                'label' => collect([$item->subject?->name, $item->classLevel?->name, $item->topic])->filter()->join(' · '),
                'difficulty' => $item->difficulty?->label(),
                'question' => QuestionSet::forBuilder(collect([$item]))->first(),
            ])->values(),
        ]);
    }

    /**
     * "Save to question bank" on a quiz: bank its questions under its subject and class.
     */
    public function fromQuiz(Request $request, Quiz $quiz): RedirectResponse
    {
        abort_unless(ClassworkAccess::canManage($request->user(), $quiz->classSubject), 403);

        $quiz->load(['questions', 'classSubject.classArm']);
        $result = QuestionBank::copy($quiz->questions, $quiz->classSubject->subject_id, $quiz->classSubject->classArm->class_level_id, $quiz->title, $request->user());

        if ($result['added'] > 0) {
            activity('academics')->performedOn($quiz)->log("added {$result['added']} ".str('question')->plural($result['added'])." from “{$quiz->title}” to the question bank");
        }

        return back()->with('status', $this->summary($result));
    }

    /**
     * Subject, class level, topic and difficulty for the banked questions.
     *
     * @return array{subject_id: ?int, class_level_id: ?int, topic: ?string, difficulty: ?QuestionDifficulty}
     */
    private function meta(Request $request): array
    {
        $data = $request->validate([
            'subject_id' => ['nullable', 'integer', TenantRule::exists('subjects')],
            'class_level_id' => ['nullable', 'integer', TenantRule::exists('class_levels')],
            'topic' => ['nullable', 'string', 'max:120'],
            'difficulty' => ['nullable', Rule::enum(QuestionDifficulty::class)],
        ]);

        return [
            'subject_id' => $data['subject_id'] ?? null,
            'class_level_id' => $data['class_level_id'] ?? null,
            'topic' => filled($data['topic'] ?? null) ? trim((string) $data['topic']) : null,
            'difficulty' => filled($data['difficulty'] ?? null) ? QuestionDifficulty::from($data['difficulty']) : null,
        ];
    }

    /**
     * @param  array{added: int, duplicates: int}  $result
     */
    private function summary(array $result): string
    {
        return collect([
            $result['added'] > 0 ? "{$result['added']} ".str('question')->plural($result['added']).' added to the question bank.' : 'No new questions added.',
            $result['duplicates'] > 0 ? "{$result['duplicates']} ".($result['duplicates'] === 1 ? 'was' : 'were').' already there.' : null,
        ])->filter()->join(' ');
    }

    /**
     * Choices for the filter bar and the builder's "file under" fields.
     *
     * @return array{subjects: array<int, string>, levels: array<int, string>, topics: list<string>, types: array<string, string>, difficulties: array<string, string>}
     */
    private function options(?int $subjectId = null): array
    {
        return [
            'subjects' => Subject::query()->orderBy('name')->pluck('name', 'id')->all(),
            'levels' => ClassLevel::query()->orderBy('position')->pluck('name', 'id')->all(),
            'topics' => QuestionBank::topics($subjectId),
            'types' => collect(QuestionType::cases())->mapWithKeys(fn (QuestionType $type) => [$type->value => $type->label()])->all(),
            'difficulties' => QuestionDifficulty::options(),
        ];
    }
}
