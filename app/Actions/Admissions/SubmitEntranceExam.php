<?php

namespace App\Actions\Admissions;

use App\Models\EntranceExamSitting;
use App\Support\Classwork\QuestionSet;

/**
 * Hand in a candidate's entrance exam on the computer and mark it. The percentage
 * goes onto the application, where the admissions team sorts and decides on it.
 */
class SubmitEntranceExam
{
    public function handle(EntranceExamSitting $sitting): EntranceExamSitting
    {
        if ($sitting->isHandedIn()) {
            return $sitting;
        }

        $questions = $sitting->exam->questions()->get();

        $sitting->recordResult(
            QuestionSet::score($questions, $sitting->answers ?? []),
            (int) $questions->sum('marks'),
            EntranceExamSitting::MARKED_BY_COMPUTER,
        );

        activity('admissions')->performedOn($sitting->applicant)->log("{$sitting->applicant->fullName()} handed in “{$sitting->exam->title}”");

        return $sitting;
    }
}
