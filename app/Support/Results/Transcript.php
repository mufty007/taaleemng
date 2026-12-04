<?php

namespace App\Support\Results;

use App\Models\Enrolment;
use App\Models\Student;
use App\Models\Term;
use Illuminate\Support\Collection;

/**
 * A student's academic record across every session at the school: for each term with
 * scores, the total and grade in each subject, and the term average.
 *
 * @phpstan-type TermResult array{term: Term, class: string, subjects: array<string, array{total: float, grade: string}>, average: float|null, position: int|null, size: int}
 */
final readonly class Transcript
{
    /**
     * @param  Collection<int, array{session: string, class: string, terms: list<TermResult>}>  $sessions
     * @param  list<string>  $subjects
     */
    public function __construct(public Student $student, public Collection $sessions, public array $subjects) {}

    public static function for(Student $student, bool $publishedOnly = false): self
    {
        $calculator = app(ResultCalculator::class);
        $sessions = collect();
        $subjects = [];

        $enrolments = Enrolment::query()
            ->with(['academicSession', 'classArm.level'])
            ->where('student_id', $student->id)
            ->get()
            ->sortBy(fn (Enrolment $enrolment) => $enrolment->academicSession->starts_on ?? $enrolment->academic_session_id);

        foreach ($enrolments as $enrolment) {
            $terms = [];

            foreach (Term::query()->where('academic_session_id', $enrolment->academic_session_id)->orderBy('sequence')->get() as $term) {
                if ($publishedOnly && ! ReportCard::isPublished($term, $enrolment->class_arm_id)) {
                    continue;
                }

                $results = $calculator->forClass($enrolment->classArm, $term);
                $row = $results->forStudent($student->id);

                if ($row === null || $row['subject_count'] === 0) {
                    continue;
                }

                $bySubject = [];

                foreach ($results->classSubjects as $classSubject) {
                    $subject = $row['subjects'][$classSubject->id] ?? null;

                    if ($subject !== null) {
                        $bySubject[$classSubject->subject->name] = ['total' => $subject['total'], 'grade' => $subject['grade']];
                        $subjects[$classSubject->subject->name] = true;
                    }
                }

                $terms[] = [
                    'term' => $term,
                    'class' => $enrolment->classArm->displayName(),
                    'subjects' => $bySubject,
                    'average' => $row['average'],
                    'position' => $row['complete'] ? ($row['position'] ?? null) : null,
                    'size' => $results->classSize,
                ];
            }

            if ($terms !== []) {
                $sessions->push(['session' => $enrolment->academicSession->name, 'class' => $enrolment->classArm->displayName(), 'terms' => $terms]);
            }
        }

        $names = array_keys($subjects);
        sort($names);

        return new self($student, $sessions, $names);
    }
}
