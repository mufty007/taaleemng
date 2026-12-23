<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Fees\AllocatePayments;
use App\Enums\ClassworkStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\BehaviourRecord;
use App\Models\ClassSubject;
use App\Models\ExamPaper;
use App\Models\HostelAllocation;
use App\Models\LibraryLoan;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\ResultPublication;
use App\Models\SpecialExam;
use App\Models\Student;
use App\Models\Term;
use App\Models\TransportRider;
use App\Support\Attendance\AttendanceSummary;
use App\Support\Exams\SpecialExamResults;
use App\Support\Finance\FeeStatement;
use App\Support\Results\ResultCalculator;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Timetable\Timetable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * The parent and student side of a school: a parent sees their children,
 * a student sees their own class, subjects and teachers.
 *
 * @phpstan-import-type CandidateResult from SpecialExamResults
 */
class PortalController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $guardian = $user->guardianRecord();
        $student = $user->studentRecord();

        abort_if($guardian === null && $student === null, 404);

        $term = Term::current();

        if ($guardian) {
            $children = $guardian->students()
                ->with(['currentEnrolment.classArm' => fn ($query) => $query->with(['level', 'stream', 'formTeacher'])])
                ->orderBy('first_name')
                ->get();

            return view('portal.parent', [
                'guardian' => $guardian,
                'children' => $children,
                'balances' => $children->mapWithKeys(fn (Student $child) => [$child->id => AllocatePayments::balance($child)]),
                'canPayOnline' => FeeStatement::canPayOnline(),
                'term' => $term,
                'latestNotices' => $this->latestNotices($request),
                // The same figures the report card prints.
                'attendance' => $term ? AttendanceSummary::forReports($term, $children->pluck('currentEnrolment')->filter()->values()) : [],
            ]);
        }

        return $this->studentView($student, $term, ownProfile: true);
    }

    public function child(Request $request, Student $student): View
    {
        Gate::authorize('view', $student);
        abort_unless($request->user()->guardianRecord()?->students()->whereKey($student->id)->exists(), 404);

        return $this->studentView($student, Term::current(), ownProfile: false);
    }

    /**
     * @return Collection<int, Announcement>
     */
    private function latestNotices(Request $request): Collection
    {
        $user = $request->user();

        return Announcement::query()
            ->visibleTo($user)
            ->whereDoesntHave('reads', fn ($query) => $query->where('user_id', $user->id))
            ->with(['reads' => fn ($query) => $query->where('user_id', $user->id)])
            ->noticeBoardOrder()
            ->limit(5)
            ->get();
    }

    /**
     * This term's register and classwork for the student, for both portals.
     *
     * @return array<string, mixed>
     */
    private function attendanceAndWork(Student $student, ?Term $term): array
    {
        $enrolment = $student->currentEnrolment;
        $subjectIds = $enrolment ? ClassSubject::query()->where('class_arm_id', $enrolment->class_arm_id)->pluck('id') : collect();
        $lessons = $enrolment ? Timetable::forClass($enrolment->classArm) : collect();

        return [
            'latestNotices' => $this->latestNotices(request()),
            'examPapers' => $term && $enrolment
                ? ExamPaper::query()->with(['subject', 'invigilator'])->where('term_id', $term->id)->where('class_level_id', $enrolment->classArm->class_level_id)->orderBy('starts_at')->get()
                : collect(),
            'periods' => Timetable::periods(),
            'timetable' => Timetable::grid($lessons),
            'todayLessons' => Timetable::today($lessons),
            'attendance' => $term && $enrolment ? AttendanceSummary::forTerm($term, [$enrolment->id])[$enrolment->id] : null,
            // The headline figure: the same one the report card prints.
            'termAttendance' => $term && $enrolment ? AttendanceSummary::forReports($term, collect([$enrolment]))[$enrolment->id] : null,
            'recentAttendance' => $enrolment ? AttendanceRecord::query()->where('enrolment_id', $enrolment->id)->latest('date')->limit(15)->get() : collect(),
            'assignments' => Assignment::query()->with('classSubject.subject')->whereIn('class_subject_id', $subjectIds)
                ->where('status', ClassworkStatus::Published)->latest('due_at')->limit(20)->get(),
            'submissions' => AssignmentSubmission::query()->where('student_id', $student->id)->get()->keyBy('assignment_id'),
            'quizzes' => Quiz::query()->with('classSubject.subject')->whereIn('class_subject_id', $subjectIds)
                ->where('status', ClassworkStatus::Published)->latest()->limit(20)->get(),
            'quizAttempts' => QuizAttempt::query()->where('student_id', $student->id)->get()->keyBy('quiz_id'),
        ];
    }

    private function studentView(Student $student, ?Term $term, bool $ownProfile): View
    {
        $student->load([
            'guardians',
            'currentEnrolment.classArm' => fn ($query) => $query->with([
                'level', 'stream', 'formTeacher',
                'classSubjects' => fn ($query) => $query->with(['subject', 'teacher']),
            ]),
        ]);

        $classmates = $student->currentEnrolment
            ? $student->currentEnrolment->classArm->enrolments()->where('academic_session_id', $student->currentEnrolment->academic_session_id)->count()
            : 0;

        // Only results the school has published for the student's class that term.
        $publishedResults = [];
        $enrolments = $student->enrolments()->with('classArm.level')->get()->keyBy('academic_session_id');

        ResultPublication::query()
            ->whereIn('class_arm_id', $enrolments->pluck('class_arm_id'))
            ->get()
            ->each(function (ResultPublication $publication) use ($enrolments, $student, &$publishedResults): void {
                $resultTerm = Term::query()->with('academicSession')->find($publication->term_id);
                $enrolment = $enrolments->get($resultTerm?->academic_session_id);

                if ($resultTerm === null || $enrolment === null || $enrolment->class_arm_id !== $publication->class_arm_id) {
                    return;
                }

                $classResults = app(ResultCalculator::class)->forClass($enrolment->classArm, $resultTerm);
                $row = $classResults->forStudent($student->id);

                if ($row && $row['subject_count'] > 0) {
                    $publishedResults[] = ['term' => $resultTerm, 'arm' => $enrolment->classArm, 'row' => $row, 'size' => $classResults->classSize, 'offered' => $classResults->classSubjects->count()];
                }
            });

        return view('portal.student', [
            'student' => $student,
            'term' => $term,
            'classmates' => $classmates,
            'ownProfile' => $ownProfile,
            'invoices' => $student->invoices()->with('term.academicSession')->where('status', '!=', InvoiceStatus::Void)->latest('issued_at')->get(),
            'payments' => $student->payments()->whereIn('status', [PaymentStatus::Confirmed, PaymentStatus::Reversed])->latest('paid_at')->limit(10)->get(),
            'balance' => AllocatePayments::balance($student),
            'canPayOnline' => ! $ownProfile && FeeStatement::canPayOnline(),
            'transferDetails' => FeeStatement::transferDetails(),
            ...$this->attendanceAndWork($student, $term),
            'publishedResults' => collect($publishedResults)->sortByDesc(fn (array $result) => $result['term']->starts_on)->values(),
            'specialExams' => $this->specialExamResults($student),
            'life' => $this->schoolLife($student),
        ]);
    }

    /**
     * Behaviour the school shared with the family, and the student's hostel, bus and library books.
     *
     * @return array<string, mixed>
     */
    private function schoolLife(Student $student): array
    {
        $school = app(CurrentSchool::class)->getOrFail();
        $loans = $school->hasModule('library') ? LibraryLoan::query()->with('book')->where('student_id', $student->id)->whereNull('returned_on')->orderBy('due_on')->get() : collect();

        return array_filter([
            'behaviour' => BehaviourRecord::query()->where('student_id', $student->id)->where('share_with_parents', true)->latest('occurred_on')->limit(20)->get(),
            'hostel' => $school->hasModule('hostel') ? HostelAllocation::query()->with('room.hostel.warden')->where('student_id', $student->id)->whereNull('vacated_on')->first() : null,
            'transport' => $school->hasModule('transport') ? TransportRider::query()->with('route')->where('student_id', $student->id)->whereNull('ended_on')->first() : null,
            'loans' => $loans->isEmpty() ? null : $loans,
        ], fn ($value) => $value !== null);
    }

    /**
     * Mock and practice exams the student sat, once the school has published them.
     *
     * @return Collection<int, array{exam: SpecialExam, results: SpecialExamResults, row: CandidateResult}>
     */
    private function specialExamResults(Student $student): Collection
    {
        $exams = SpecialExam::query()
            ->whereNotNull('published_at')
            ->whereHas('candidates', fn ($query) => $query->where('student_id', $student->id))
            ->latest('held_on')
            ->get();

        $sat = [];

        foreach ($exams as $exam) {
            $results = SpecialExamResults::for($exam);
            $row = $results->forStudent($student->id);

            if ($row !== null && $row['sat'] > 0) {
                $sat[] = ['exam' => $exam, 'results' => $results, 'row' => $row];
            }
        }

        return collect($sat);
    }
}
