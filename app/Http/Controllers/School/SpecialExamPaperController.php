<?php

namespace App\Http\Controllers\School;

use App\Enums\PaperMode;
use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Models\SpecialExam;
use App\Models\SpecialExamAttempt;
use App\Models\SpecialExamCandidate;
use App\Models\SpecialExamPaper;
use App\Models\SpecialExamScore;
use App\Support\Classwork\QuestionBank;
use App\Support\Classwork\QuestionSet;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One special exam paper: sit it on paper, or set it up as a computer-based test with
 * questions, a time limit and an exam window. Candidates sit it from their portal and it
 * marks itself into the exam's mark sheet.
 */
class SpecialExamPaperController extends Controller
{
    public function show(SpecialExam $specialExam, SpecialExamPaper $paper): View
    {
        $this->ensurePaperOf($specialExam, $paper);
        $paper->load(['questions', 'subject']);

        $attempts = $paper->attempts()->get()->keyBy('special_exam_candidate_id');
        $candidates = $specialExam->candidates()
            ->whereHas('student')
            ->with(['student', 'classArm.level'])
            ->get()
            ->sortBy(fn (SpecialExamCandidate $candidate) => ($candidate->classArm?->displayName() ?? '').' '.$candidate->student->last_name.' '.$candidate->student->first_name)
            ->values();

        return view('school.special-exams.paper', [
            'exam' => $specialExam,
            'paper' => $paper,
            'questions' => QuestionSet::forBuilder($paper->questions),
            'types' => collect(QuestionType::cases())->mapWithKeys(fn (QuestionType $type) => [$type->value => $type->label()])->all(),
            'modes' => PaperMode::options(),
            'locked' => $attempts->isNotEmpty(),
            'candidates' => $candidates,
            'attempts' => $attempts,
            'stats' => [
                'candidates' => $candidates->count(),
                'started' => $attempts->count(),
                'handedIn' => $attempts->whereNotNull('submitted_at')->count(),
                'average' => $attempts->whereNotNull('submitted_at')->isEmpty() ? null : round($attempts->whereNotNull('submitted_at')->avg(fn (SpecialExamAttempt $attempt) => $attempt->percent()), 1),
            ],
        ]);
    }

    public function update(Request $request, SpecialExam $specialExam, SpecialExamPaper $paper): RedirectResponse
    {
        $this->ensurePaperOf($specialExam, $paper);

        $data = $request->validateWithBag('paper', [
            'mode' => ['required', Rule::enum(PaperMode::class)],
            'max_score' => ['required', 'integer', 'min:10', 'max:400'],
            'duration_minutes' => ['nullable', 'integer', 'between:5,300'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after:opens_at'],
            'shuffle_questions' => ['boolean'],
        ], ['closes_at.after' => 'The paper must close after it opens.']);

        $mode = PaperMode::from($data['mode']);

        if ($mode === PaperMode::Paper && $paper->attempts()->exists()) {
            return back()->with('status', 'Candidates have sat this paper on the computer, so it can’t go back to paper.');
        }

        if ((int) $data['max_score'] !== $paper->max_score && SpecialExamScore::query()->where('special_exam_paper_id', $paper->id)->exists() && ! $paper->isOnline()) {
            return back()->with('status', 'Marks are already in for this paper, so its maximum can’t change.');
        }

        $paper->update($mode === PaperMode::Online ? $data : ['mode' => $mode, 'max_score' => $data['max_score'], 'duration_minutes' => null, 'opens_at' => null, 'closes_at' => null]);

        // CBT marks are kept raw on each attempt, so a new maximum rescales them.
        if ($paper->isOnline() && $paper->wasChanged('max_score')) {
            $paper->attempts()->whereNotNull('submitted_at')->get()->each(fn (SpecialExamAttempt $attempt) => SpecialExamScore::query()
                ->where('special_exam_candidate_id', $attempt->special_exam_candidate_id)
                ->where('special_exam_paper_id', $paper->id)
                ->update(['score' => $paper->scale((float) $attempt->score, $attempt->max_score)]));
        }

        activity('academics')->performedOn($specialExam)->log("changed the {$paper->name} paper of {$specialExam->title}");

        return back()->with('status', match (true) {
            ! $paper->isOnline() => "{$paper->name} is sat on paper. Type the marks on the mark sheet.",
            $paper->isOpen() => "{$paper->name} is open. Candidates can start it from their portal.",
            $paper->opens_at !== null && ! $paper->hasClosed() => "{$paper->name} opens ".$paper->opens_at->format('l j F, g:ia').'.',
            $paper->hasClosed() => "{$paper->name} has closed.",
            default => "Settings saved. Add the questions, then set when {$paper->name} opens.",
        });
    }

    /**
     * Save every question at once (JSON, from the builder). Locked once a candidate has started.
     */
    public function saveQuestions(Request $request, SpecialExam $specialExam, SpecialExamPaper $paper): JsonResponse
    {
        $this->ensurePaperOf($specialExam, $paper);
        abort_unless($paper->isOnline(), 404);

        if ($paper->attempts()->exists()) {
            throw ValidationException::withMessages(['questions' => 'Candidates have started this paper, so its questions can no longer change.']);
        }

        $questions = QuestionSet::fromRequest($request);

        DB::transaction(function () use ($paper, $questions): void {
            $paper->questions()->delete();
            $paper->questions()->createMany($questions);
        });

        return response()->json(['saved' => count($questions), 'total_marks' => array_sum(array_column($questions, 'marks'))]);
    }

    /**
     * Copy the paper's questions into the question bank under its subject.
     */
    public function toBank(Request $request, SpecialExam $specialExam, SpecialExamPaper $paper): RedirectResponse
    {
        $this->ensurePaperOf($specialExam, $paper);

        $level = $specialExam->candidates()->with('classArm')->first()?->classArm?->class_level_id;
        $result = QuestionBank::copy($paper->questions()->get(), $paper->subject_id, $level, $specialExam->title, $request->user());

        return back()->with('status', $result['added'] > 0
            ? "{$result['added']} ".str('question')->plural($result['added']).' added to the question bank.'.($result['duplicates'] > 0 ? " {$result['duplicates']} were already there." : '')
            : 'Every question on this paper is already in the bank.');
    }

    /**
     * Let a candidate start again (a power cut, the wrong student at the computer): their
     * attempt and its mark are removed.
     */
    public function resetAttempt(SpecialExam $specialExam, SpecialExamPaper $paper, SpecialExamCandidate $candidate): RedirectResponse
    {
        $this->ensurePaperOf($specialExam, $paper);
        abort_unless($candidate->special_exam_id === $specialExam->id, 404);

        DB::transaction(function () use ($paper, $candidate): void {
            $paper->attempts()->where('special_exam_candidate_id', $candidate->id)->delete();
            SpecialExamScore::query()->where('special_exam_paper_id', $paper->id)->where('special_exam_candidate_id', $candidate->id)->delete();
        });

        $name = $candidate->student()->value('first_name');
        activity('academics')->performedOn($specialExam)->log("let {$name} restart the {$paper->name} paper of {$specialExam->title}");

        return back()->with('status', "{$name} can start {$paper->name} again.");
    }

    private function ensurePaperOf(SpecialExam $exam, SpecialExamPaper $paper): void
    {
        abort_unless($paper->special_exam_id === $exam->id, 404);
    }
}
