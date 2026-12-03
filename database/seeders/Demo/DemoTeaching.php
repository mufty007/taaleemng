<?php

namespace Database\Seeders\Demo;

use App\Enums\EnrolmentStatus;
use App\Enums\PaperMode;
use App\Enums\QuestionDifficulty;
use App\Enums\QuestionType;
use App\Enums\SpecialExamKind;
use App\Models\AcademicSession;
use App\Models\Enrolment;
use App\Models\QuestionBankItem;
use App\Models\Quiz;
use App\Models\SpecialExam;
use App\Models\SpecialExamPaper;
use App\Models\SpecialExamQuestion;
use App\Models\Subject;
use App\Models\User;
use App\Support\Classwork\QuestionBank;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Teaching extras for a demo school: a question bank built from the term's quizzes, and a
 * computer-based mock exam (one paper sat and marked, one open now for the demo students).
 */
final class DemoTeaching
{
    public function __construct(private int $schoolId, private NigerianPeople $people) {}

    /**
     * Bank every quiz's questions under its subject, class and title, as teachers would.
     */
    public function questionBank(): void
    {
        $creators = User::query()->pluck('id', 'id');

        Quiz::query()->with(['questions', 'classSubject.classArm'])->orderBy('id')->each(function (Quiz $quiz) use ($creators): void {
            $by = $quiz->created_by && $creators->has($quiz->created_by) ? User::query()->find($quiz->created_by) : null;
            QuestionBank::copy($quiz->questions, $quiz->classSubject->subject_id, $quiz->classSubject->classArm->class_level_id, $quiz->title, $by);
        });

        QuestionBankItem::query()->get()->each(fn (QuestionBankItem $item) => $item->update([
            'difficulty' => match (true) {
                $item->type === QuestionType::TrueFalse => QuestionDifficulty::Easy,
                $item->marks >= 2 && $item->type === QuestionType::MultipleChoice => QuestionDifficulty::Hard,
                $item->marks >= 2 => QuestionDifficulty::Medium,
                default => $this->people->chance(50) ? QuestionDifficulty::Easy : QuestionDifficulty::Medium,
            },
        ]));
    }

    /**
     * A JSS 2 and SS 1 mock on the computer: English sat and marked last week, Mathematics open
     * now. The named demo students (Aisha and Abubakar Bello) have not started Mathematics yet.
     */
    public function cbtMock(User $setBy): void
    {
        $session = AcademicSession::current();
        $subjects = Subject::query()->whereIn('code', ['ENG', 'MTH'])->pluck('id', 'code');

        if ($session === null || $subjects->count() < 2) {
            return;
        }

        $enrolments = Enrolment::query()
            ->with('student:id,first_name,last_name')
            ->where('academic_session_id', $session->id)
            ->whereHas('classArm.level', fn ($query) => $query->whereIn('name', ['JSS 2', 'SSS 1']))
            ->where('status', '!=', EnrolmentStatus::Withdrawn)
            ->get();

        if ($enrolments->isEmpty()) {
            return;
        }

        $exam = SpecialExam::query()->create([
            'academic_session_id' => $session->id,
            'title' => 'JSS 2 & SS 1 CBT mock',
            'kind' => SpecialExamKind::Mock,
            'held_on' => today()->subDays(6),
            'pass_mark' => 50,
            'created_by' => $setBy->id,
        ]);

        $english = $this->paper($exam, $subjects['ENG'], 'English Language', 1, 20, today()->subDays(6)->setTime(9, 0), today()->subDays(5)->setTime(12, 0), 'ENG');
        $maths = $this->paper($exam, $subjects['MTH'], 'Mathematics', 2, 30, now()->subHours(2)->startOfHour(), today()->addDays(3)->setTime(16, 0), 'MTH');

        foreach ($enrolments as $enrolment) {
            $candidate = $exam->candidates()->create(['student_id' => $enrolment->student_id, 'class_arm_id' => $enrolment->class_arm_id]);
            $named = $enrolment->student?->last_name === 'Bello';

            if ($this->people->chance(88)) {
                $this->sit($english, $candidate->id, $english->opens_at->copy()->addMinutes($this->people->between(0, 150)));
            }

            if (! $named && $this->people->chance(30)) {
                $this->sit($maths, $candidate->id, now()->subMinutes($this->people->between(20, 100)));
            }
        }
    }

    private function paper(SpecialExam $exam, int $subjectId, string $name, int $position, int $minutes, Carbon $opens, Carbon $closes, string $code): SpecialExamPaper
    {
        $paper = $exam->papers()->create([
            'subject_id' => $subjectId, 'name' => $name, 'max_score' => 100, 'position' => $position,
            'mode' => PaperMode::Online, 'duration_minutes' => $minutes, 'opens_at' => $opens, 'closes_at' => $closes, 'shuffle_questions' => true,
        ]);
        $paper->questions()->createMany(DemoClasswork::questions($code));

        return $paper->load('questions');
    }

    /**
     * A candidate who sat the paper: answers (right more often for stronger students) and the mark.
     */
    private function sit(SpecialExamPaper $paper, int $candidateId, Carbon $started): void
    {
        $ability = $this->people->between(40, 95);
        $answers = [];
        $score = 0;

        foreach ($paper->questions as $question) {
            $right = $this->people->chance($ability);
            $answers[$question->id] = $this->response($question, $right);
            $score += $question->type->isCorrect($question->answer, $answers[$question->id]) ? $question->marks : 0;
        }

        $outOf = (int) $paper->questions->sum('marks');
        $submitted = $started->copy()->addMinutes($this->people->between(8, max(9, (int) $paper->duration_minutes - 1)));

        DB::table('special_exam_attempts')->insert([
            'school_id' => $this->schoolId, 'special_exam_paper_id' => $paper->id, 'special_exam_candidate_id' => $candidateId,
            'started_at' => $started, 'submitted_at' => $submitted, 'answers' => json_encode($answers), 'score' => $score, 'max_score' => $outOf,
            'created_at' => $started, 'updated_at' => $submitted,
        ]);
        DB::table('special_exam_scores')->insert([
            'school_id' => $this->schoolId, 'special_exam_candidate_id' => $candidateId, 'special_exam_paper_id' => $paper->id,
            'score' => $paper->scale($score, $outOf), 'entered_by' => null, 'created_at' => $submitted, 'updated_at' => $submitted,
        ]);
    }

    private function response(SpecialExamQuestion $question, bool $right): mixed
    {
        $keys = collect($question->options ?? [])->pluck('key');

        return match ($question->type) {
            QuestionType::SingleChoice => $right ? $question->answer[0] : $keys->reject(fn ($key) => $key === $question->answer[0])->first(),
            QuestionType::MultipleChoice => $right ? $question->answer : [$keys->first()],
            QuestionType::TrueFalse => $right ? $question->answer[0] : ($question->answer[0] === 'true' ? 'false' : 'true'),
            QuestionType::ShortAnswer => $right ? $question->answer[0] : 'not sure',
        };
    }
}
