<?php

namespace App\Http\Controllers\Admissions;

use App\Actions\Admissions\SubmitEntranceExam;
use App\Enums\EntranceExamStatus;
use App\Http\Controllers\Controller;
use App\Models\EntranceExamSitting;
use App\Models\School;
use App\Support\Admissions\ExamCode;
use App\Support\Classwork\QuestionSet;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The exam room: one link per school. A candidate types the temporary code the school
 * sent, checks it is them, and sits the entrance exam on the computer. It works at home
 * or on the school's computers on exam day, where "Next candidate" clears the screen.
 * No sign-in: the code is the key, and the sitting it opened is kept in the session.
 */
class ExamRoomController extends Controller
{
    /** A minute's grace for the last autosave on a slow connection. */
    private const GRACE_SECONDS = 60;

    public function __construct(private CurrentSchool $currentSchool) {}

    public function show(Request $request): View|RedirectResponse
    {
        $school = $this->school();

        if ($this->currentSitting($request) !== null) {
            return to_route('exam.sitting');
        }

        return view('admissions.exam.code', ['school' => $school]);
    }

    public function enter(Request $request): RedirectResponse
    {
        $this->school();
        $typed = (string) $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Type the code the school sent you.'])['code'];

        $sitting = ExamCode::looksValid($typed)
            ? EntranceExamSitting::query()->with('exam')->where('code_hash', ExamCode::hash($typed))->first()
            : null;

        $problem = match (true) {
            $sitting === null => 'That code isn’t right. Check each letter and try again, or ask the school.',
            $sitting->isHandedIn() => 'This code has already been used to hand in the exam.',
            ! $sitting->exam->isOnline() => 'This exam is written on paper at the school, not on the computer.',
            $sitting->hasStarted() => null,
            $sitting->codeHasExpired() => 'This code has expired. Ask the school for a new one.',
            $sitting->exam->status === EntranceExamStatus::Draft => 'This exam hasn’t opened yet. Try again at the exam time, or ask the school.',
            $sitting->exam->status === EntranceExamStatus::Closed => 'This exam has closed. Please contact the school.',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['code' => $problem]);
        }

        $request->session()->regenerate();
        $request->session()->put($this->key(), $sitting->id);

        return to_route('exam.sitting');
    }

    public function sitting(Request $request): View|RedirectResponse
    {
        $school = $this->school();
        $sitting = $this->currentSitting($request);

        if ($sitting === null) {
            return to_route('exam.show');
        }

        $exam = $sitting->exam->load('questions');

        if ($sitting->hasStarted() && ! $sitting->isHandedIn() && $this->timeIsUp($sitting)) {
            app(SubmitEntranceExam::class)->handle($sitting);
        }

        return view('admissions.exam.sitting', [
            'school' => $school,
            'sitting' => $sitting,
            'exam' => $exam,
            'applicant' => $sitting->applicant->load('classLevel'),
            'questions' => $exam->shuffle_questions ? QuestionSet::shuffledFor($exam->questions, $sitting->ulid) : $exam->questions,
            'deadline' => $sitting->deadline($exam),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $this->school();
        $sitting = $this->currentSitting($request) ?? abort(404);

        if (! $sitting->hasStarted()) {
            if (! $sitting->exam->acceptsCandidates()) {
                return to_route('exam.sitting')->with('status', 'This exam isn’t open right now. Please ask the school.');
            }

            $sitting->update(['started_at' => now(), 'answers' => [], 'max_score' => $sitting->exam->totalMarks()]);
        }

        return to_route('exam.sitting');
    }

    /**
     * Autosave answers while the candidate works (JSON).
     */
    public function answer(Request $request): JsonResponse
    {
        $this->school();
        $sitting = $this->openSitting($request);
        $data = $request->validate(['answers' => ['present', 'array'], 'answers.*' => ['nullable']]);

        $sitting->update(['answers' => $this->keepAnswers($sitting, $data['answers'])]);

        return response()->json(['saved' => true]);
    }

    public function submit(Request $request, SubmitEntranceExam $submit): RedirectResponse
    {
        $this->school();
        $sitting = $this->openSitting($request, allowLate: true);

        if ($request->has('answers') && ! $this->timeIsUp($sitting)) {
            $sitting->update(['answers' => $this->keepAnswers($sitting, (array) $request->input('answers', []))]);
        }

        $submit->handle($sitting);

        return to_route('exam.sitting');
    }

    /**
     * Only answers to this exam's own questions are kept, each a short text or a list of
     * option keys, so the page can't be used to store anything else.
     *
     * @param  array<int|string, mixed>  $answers
     * @return array<int|string, string|list<string>>
     */
    private function keepAnswers(EntranceExamSitting $sitting, array $answers): array
    {
        $questionIds = $sitting->exam->questions()->pluck('id')->all();

        return collect(QuestionSet::withoutBlanks(array_intersect_key($answers, array_flip($questionIds))))
            ->map(fn (mixed $answer): string|array => is_array($answer)
                ? array_values(array_map(fn (mixed $key): string => mb_substr((string) $key, 0, 5), array_filter($answer, 'is_scalar')))
                : mb_substr((string) (is_scalar($answer) ? $answer : ''), 0, 200))
            ->all();
    }

    /**
     * Clear the screen for the next candidate (or a mistyped code).
     */
    public function leave(Request $request): RedirectResponse
    {
        $handedIn = (bool) $this->currentSitting($request)?->isHandedIn();
        $request->session()->forget($this->key());
        $request->session()->regenerate();

        return to_route('exam.show')->with('status', $handedIn ? 'Ready for the next candidate.' : null);
    }

    private function openSitting(Request $request, bool $allowLate = false): EntranceExamSitting
    {
        $sitting = $this->currentSitting($request) ?? abort(404);

        abort_unless($sitting->hasStarted(), 409, 'Start the exam first.');
        abort_if($sitting->isHandedIn(), 409, 'This has already been handed in.');
        abort_if(! $allowLate && $this->timeIsUp($sitting), 409, 'Time is up.');

        return $sitting;
    }

    private function timeIsUp(EntranceExamSitting $sitting): bool
    {
        $deadline = $sitting->deadline($sitting->exam);

        return $deadline !== null && now()->gt($deadline->copy()->addSeconds(self::GRACE_SECONDS));
    }

    /**
     * The sitting this browser opened with a code, in this school.
     */
    private function currentSitting(Request $request): ?EntranceExamSitting
    {
        $id = $request->session()->get($this->key());

        return $id ? EntranceExamSitting::query()->with(['exam', 'applicant'])->find($id) : null;
    }

    private function key(): string
    {
        return 'exam_room.'.$this->currentSchool->getOrFail()->id;
    }

    /**
     * The exam room is part of Admissions: closed when the school doesn't have it.
     */
    private function school(): School
    {
        $school = $this->currentSchool->getOrFail();
        abort_unless($school->hasModule('admissions'), 404);

        return $school;
    }
}
