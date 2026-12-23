<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\ClassArm;
use App\Models\Enrolment;
use App\Models\ResultPublication;
use App\Models\School;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermReport;
use App\Support\Messaging\ParentAlerts;
use App\Support\Messaging\ParentMessages;
use App\Support\Results\ReportCard;
use App\Support\Results\ResultCalculator;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Broadsheets, publishing results to families, and printable report cards.
 */
class ResultController extends Controller
{
    public function index(Request $request): View
    {
        $term = $this->selectedTerm($request);
        $user = $request->user();
        $armIds = $user->can('students.view-all') ? null : ($user->staffRecord()?->classArmIds() ?? []);

        $arms = ClassArm::query()
            ->with('level')
            ->when($armIds !== null, fn ($query) => $query->whereIn('id', $armIds))
            ->withCount(['enrolments' => fn ($query) => $query->where('academic_session_id', $term?->academic_session_id)])
            ->get()
            ->sortBy(fn (ClassArm $arm) => sprintf('%03d-%s', $arm->level->position, $arm->name))
            ->values();

        return view('school.results.index', [
            'term' => $term,
            'terms' => Term::options(),
            'arms' => $arms,
            'published' => $term ? ResultPublication::query()->where('term_id', $term->id)->pluck('published_at', 'class_arm_id') : collect(),
            'remarked' => $term ? TermReport::query()
                ->where('term_reports.term_id', $term->id)
                ->whereNotNull('term_reports.teacher_comment')
                ->join('enrolments', 'enrolments.id', '=', 'term_reports.enrolment_id')
                ->selectRaw('enrolments.class_arm_id, count(*) as total')
                ->groupBy('enrolments.class_arm_id')
                ->pluck('total', 'class_arm_id') : collect(),
            'remarkable' => $arms->filter(fn (ClassArm $arm) => ReportRemarksController::canRemark($user, $arm))->pluck('id')->flip(),
        ]);
    }

    public function show(Request $request, ClassArm $classArm, ResultCalculator $calculator, CurrentSchool $currentSchool): View
    {
        $this->authorizeClass($request, $classArm);
        $term = $this->selectedTerm($request) ?? abort(404);

        $results = $calculator->forClass($classArm, $term);
        $publication = ResultPublication::query()->where('term_id', $term->id)->where('class_arm_id', $classArm->id)->first();

        return view('school.results.show', [
            'results' => $results,
            'terms' => Term::options(),
            'publication' => $publication,
            'canRemark' => ReportRemarksController::canRemark($request->user(), $classArm),
            // Once published, each report card can be sent to the parent on WhatsApp.
            'shares' => $publication ? $this->whatsAppShares($results->students->pluck('student'), $term, $currentSchool->getOrFail()) : [],
            'parentCount' => ParentAlerts::parentCount(
                Enrolment::query()->where('class_arm_id', $classArm->id)->where('academic_session_id', $term->academic_session_id)->pluck('student_id')->all()
            ),
            'publishBlockers' => $results->publishBlockers(),
        ]);
    }

    public function togglePublication(Request $request, ClassArm $classArm, ParentMessages $messages): RedirectResponse
    {
        $term = $this->selectedTerm($request) ?? abort(404);
        $classArm->load('level');
        $existing = ResultPublication::query()->where('term_id', $term->id)->where('class_arm_id', $classArm->id)->first();

        if ($existing) {
            $existing->delete();
            activity('results')->performedOn($classArm)->log("withdrew {$classArm->displayName()} {$term->name} results");

            return back()->with('status', "{$classArm->displayName()} results are hidden from parents and students again.");
        }

        ResultPublication::query()->create([
            'term_id' => $term->id,
            'class_arm_id' => $classArm->id,
            'published_by' => $request->user()->id,
            'published_at' => now(),
        ]);
        activity('results')->performedOn($classArm)->log("published {$classArm->displayName()} {$term->name} results");
        $told = $messages->resultsPublished($classArm, $term, $request->user());

        return back()->with('status', "{$classArm->displayName()} results are now visible to parents and students.".($told > 0 ? " {$told} ".str('message')->plural($told).' to parents '.($told === 1 ? 'is' : 'are').' on the way, each with a link to the report card.' : ''));
    }

    /**
     * A printable report card. Staff see any term; families only published ones.
     */
    public function report(Request $request, Student $student): View
    {
        Gate::authorize('view', $student);
        $term = $this->selectedTerm($request) ?? abort(404);

        // Parents and students only see a report card once the class's results are published.
        $data = ReportCard::data($student, $term, publishedOnly: ! $request->user()->isStaffInCurrentSchool()) ?? abort(404);

        return view('school.results.report', $data);
    }

    private function authorizeClass(Request $request, ClassArm $classArm): void
    {
        $user = $request->user();

        abort_unless(
            $user->can('results.view') && ($user->can('students.view-all') || in_array($classArm->id, $user->staffRecord()?->classArmIds() ?? [], true)),
            403,
        );
    }

    /**
     * @param  Collection<int, Student>  $students
     * @return array<int, string|null> WhatsApp links by student id
     */
    private function whatsAppShares(Collection $students, Term $term, School $school): array
    {
        $guardians = Student::query()
            ->whereKey($students->pluck('id'))
            ->with(['guardians' => fn ($query) => $query->orderByDesc('guardian_student.is_primary')])
            ->get()
            ->mapWithKeys(fn (Student $student) => [$student->id => $student->guardians->first()]);

        return $students->mapWithKeys(fn (Student $student) => [$student->id => ReportCard::whatsAppUrl($school, $student, $term, $guardians[$student->id] ?? null)])->all();
    }

    private function selectedTerm(Request $request): ?Term
    {
        $termId = $request->integer('term');

        return $termId ? Term::query()->with('academicSession')->find($termId) : Term::current();
    }
}
