<?php

namespace App\Actions\Exams;

use App\Models\SpecialExamAttempt;
use App\Models\SpecialExamPaper;
use App\Models\SpecialExamScore;
use App\Support\Classwork\QuestionSet;
use Illuminate\Support\Facades\DB;

/**
 * Hand in a candidate's computer-based paper and mark it. The raw mark is kept on the
 * attempt; the mark scaled to the paper's maximum goes into the exam's mark sheet, so it
 * ranks with the papers sat on paper.
 */
class SubmitSpecialExamAttempt
{
    public function handle(SpecialExamAttempt $attempt, SpecialExamPaper $paper): SpecialExamAttempt
    {
        if ($attempt->submitted_at !== null) {
            return $attempt;
        }

        $questions = $paper->questions()->get();
        $score = QuestionSet::score($questions, $attempt->answers ?? []);
        $outOf = (int) $questions->sum('marks');

        DB::transaction(function () use ($attempt, $paper, $score, $outOf): void {
            $attempt->update(['submitted_at' => now(), 'score' => $score, 'max_score' => $outOf]);

            SpecialExamScore::query()->updateOrCreate(
                ['special_exam_candidate_id' => $attempt->special_exam_candidate_id, 'special_exam_paper_id' => $paper->id],
                ['score' => $paper->scale($score, $outOf), 'entered_by' => null],
            );
        });

        return $attempt;
    }
}
