<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Exams\SubmitSpecialExamAttempt;
use App\Enums\PaperMode;
use App\Http\Controllers\Controller;
use App\Models\SpecialExamAttempt;
use App\Models\SpecialExamCandidate;
use App\Models\SpecialExamPaper;
use App\Models\Student;
use App\Support\Classwork\QuestionSet;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * A candidate sits a computer-based special exam paper (a WAEC mock, JAMB practice…)
 * from their portal: start while it is open, answers autosave, and it hands itself in
 * when time is up. The mark joins the exam's mark sheet; the student sees it once the
 * school publishes the exam's results.
 */
class SpecialExamController extends Controller
{
    public function show(Request $request, SpecialExamPaper $paper, SubmitSpecialExamAttempt $submit): View
    {
        $candidate = $this->candidate($request, $paper);
        $paper->load(['questions', 'exam']);
        $attempt = $paper->attempts()->where('special_exam_candidate_id', $candidate->id)->first();

        if ($attempt && $attempt->submitted_at === null && $this->timeIsUp($attempt, $paper)) {
            $attempt = $submit->handle($attempt, $paper);
        }

        return view('portal.special-exams.paper', [
            'paper' => $paper,
            'exam' => $paper->exam,
            'attempt' => $attempt,
            'questions' => $paper->shuffle_questions && $attempt ? QuestionSet::shuffledFor($paper->questions, (string) $attempt->id) : $paper->questions,
            'deadline' => $attempt?->deadline($paper),
        ]);
    }

    public function start(Request $request, SpecialExamPaper $paper): RedirectResponse
    {
        $candidate = $this->candidate($request, $paper);
        abort_unless($paper->isOpen() && $paper->questions()->exists(), 403);

        SpecialExamAttempt::query()->firstOrCreate(
            ['special_exam_paper_id' => $paper->id, 'special_exam_candidate_id' => $candidate->id],
            ['started_at' => now(), 'answers' => [], 'max_score' => (int) $paper->questions()->sum('marks')],
        );

        return to_route('school.portal.special-exams.show', $paper);
    }

    public function answer(Request $request, SpecialExamPaper $paper): JsonResponse
    {
        $attempt = $this->openAttempt($request, $paper);
        $data = $request->validate(['answers' => ['present', 'array'], 'answers.*' => ['nullable']]);

        $attempt->update(['answers' => QuestionSet::withoutBlanks($data['answers'])]);

        return response()->json(['saved' => true]);
    }

    public function submit(Request $request, SpecialExamPaper $paper, SubmitSpecialExamAttempt $submit): RedirectResponse
    {
        $attempt = $this->openAttempt($request, $paper, allowLate: true);

        if ($request->has('answers') && ! $this->timeIsUp($attempt, $paper)) {
            $attempt->update(['answers' => QuestionSet::withoutBlanks((array) $request->input('answers', []))]);
        }

        $submit->handle($attempt, $paper);

        return to_route('school.portal.special-exams.show', $paper)->with('status', 'Handed in. Your result shows once the school publishes this exam’s results.');
    }

    private function candidate(Request $request, SpecialExamPaper $paper): SpecialExamCandidate
    {
        $student = $request->user()->studentRecord() ?? abort(403);
        abort_unless($paper->isOnline(), 404);

        return SpecialExamCandidate::query()
            ->where('special_exam_id', $paper->special_exam_id)
            ->where('student_id', $student->id)
            ->first() ?? abort(404);
    }

    private function openAttempt(Request $request, SpecialExamPaper $paper, bool $allowLate = false): SpecialExamAttempt
    {
        $candidate = $this->candidate($request, $paper);
        $attempt = $paper->attempts()->where('special_exam_candidate_id', $candidate->id)->firstOrFail();

        abort_if($attempt->submitted_at !== null, 409, 'This paper has already been handed in.');
        abort_if(! $allowLate && $this->timeIsUp($attempt, $paper), 409, 'Time is up.');

        return $attempt;
    }

    private function timeIsUp(SpecialExamAttempt $attempt, SpecialExamPaper $paper): bool
    {
        $deadline = $attempt->deadline($paper);

        // A minute's grace for the last autosave on a slow connection.
        return $deadline !== null && now()->gt($deadline->copy()->addMinute());
    }

    /**
     * Computer-based papers this student is a candidate for that are open, coming up, or recently
     * sat, for the "My work" page.
     *
     * @return Collection<int, SpecialExamPaper>
     */
    public static function papersFor(Student $student): Collection
    {
        $examIds = SpecialExamCandidate::query()->where('student_id', $student->id)->pluck('special_exam_id');

        return SpecialExamPaper::query()
            ->with('exam')
            ->withCount('questions')
            ->whereIn('special_exam_id', $examIds)
            ->where('mode', PaperMode::Online)
            ->whereNotNull('opens_at')
            ->where(fn ($query) => $query->whereNull('closes_at')->orWhere('closes_at', '>=', now()->subDays(14)))
            ->orderBy('opens_at')
            ->get();
    }
}
