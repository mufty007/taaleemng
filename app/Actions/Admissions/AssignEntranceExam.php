<?php

namespace App\Actions\Admissions;

use App\Enums\ApplicantStatus;
use App\Enums\EntranceExamStatus;
use App\Models\Applicant;
use App\Models\EntranceExam;
use App\Models\EntranceExamSitting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Give an applicant a place in an entrance exam, with a temporary code to open it.
 * The application moves to "Exam booked" (when it can) and takes the exam date.
 * Assigning the same exam again keeps the sitting and its code.
 */
class AssignEntranceExam
{
    public function handle(EntranceExam $exam, Applicant $applicant, ?Carbon $examAt = null): EntranceExamSitting
    {
        if ($exam->status === EntranceExamStatus::Closed) {
            throw ValidationException::withMessages(['entrance_exam_id' => "{$exam->title} is closed. Open it again before adding candidates."]);
        }

        return DB::transaction(function () use ($exam, $applicant, $examAt): EntranceExamSitting {
            $examAt ??= $applicant->exam_at;
            $sitting = EntranceExamSitting::query()->firstOrNew(['entrance_exam_id' => $exam->id, 'applicant_id' => $applicant->id]);

            if (! $sitting->exists) {
                $sitting->max_score = $exam->totalMarks();
                $sitting->issueCode($examAt);
            }

            $applicant->update(array_filter([
                'exam_at' => $examAt,
                'status' => in_array(ApplicantStatus::ExamScheduled, $applicant->status->nextSteps(), true) ? ApplicantStatus::ExamScheduled : null,
            ]));

            return $sitting->setRelation('exam', $exam)->setRelation('applicant', $applicant);
        });
    }
}
