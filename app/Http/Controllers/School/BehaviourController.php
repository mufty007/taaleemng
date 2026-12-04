<?php

namespace App\Http\Controllers\School;

use App\Enums\BehaviourAction;
use App\Enums\BehaviourCategory;
use App\Enums\BehaviourKind;
use App\Http\Controllers\Controller;
use App\Models\BehaviourRecord;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\Messaging\ParentMessages;
use App\Support\People\StudentPicker;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Merits and incidents. Teachers record them for students they teach; the principal,
 * head teacher and school admin see the whole school's record, who keeps getting into
 * trouble and who keeps earning merits, and can suspend or exclude.
 */
class BehaviourController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $manager = $user->can('behaviour.manage');
        $term = Term::current();
        $kind = BehaviourKind::tryFrom((string) $request->query('kind'));

        $scope = fn (): Builder => BehaviourRecord::query()
            ->when(! $manager, fn (Builder $query) => $query->where('recorded_by', $user->id))
            ->when($term, fn (Builder $query) => $query->where('term_id', $term->id));

        $records = $scope()
            ->with(['student.currentEnrolment.classArm.level', 'recorder'])
            ->when($kind, fn (Builder $query) => $query->where('kind', $kind))
            ->latest('occurred_on')->latest('id')
            ->paginate(30)
            ->withQueryString();

        $byStudent = $scope()->selectRaw('student_id, kind, count(*) as total, sum(points) as points')->groupBy('student_id', 'kind')->get();
        $students = Student::query()->whereKey($byStudent->pluck('student_id')->unique())->get()->keyBy('id');

        return view('school.behaviour.index', [
            'term' => $term,
            'manager' => $manager,
            'kind' => $kind,
            'records' => $records,
            'stats' => [
                'merits' => (int) $byStudent->where('kind', BehaviourKind::Merit)->sum(fn (BehaviourRecord $row) => (int) $row->getAttribute('total')),
                'incidents' => (int) $byStudent->where('kind', BehaviourKind::Incident)->sum(fn (BehaviourRecord $row) => (int) $row->getAttribute('total')),
            ],
            // Three or more incidents this term: worth a word with the parents.
            'watch' => $byStudent->where('kind', BehaviourKind::Incident)->where('total', '>=', 3)->sortByDesc('total')->take(8)
                ->map(fn (BehaviourRecord $row) => ['student' => $students[$row->student_id] ?? null, 'count' => (int) $row->getAttribute('total')])
                ->filter(fn (array $row) => $row['student'] !== null)->values(),
            'stars' => $byStudent->where('kind', BehaviourKind::Merit)->sortByDesc('points')->take(8)
                ->map(fn (BehaviourRecord $row) => ['student' => $students[$row->student_id] ?? null, 'points' => $row->points])
                ->filter(fn (array $row) => $row['student'] !== null)->values(),
            ...$this->formOptions($user),
        ]);
    }

    public function store(Request $request, ParentMessages $messages): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validateWithBag('behaviour', [
            'student' => ['required', 'string'],
            'kind' => ['required', Rule::enum(BehaviourKind::class)],
            'category' => ['required', Rule::enum(BehaviourCategory::class)],
            'points' => ['nullable', 'integer', 'between:0,20'],
            'description' => ['required', 'string', 'max:2000'],
            'action' => ['nullable', Rule::enum(BehaviourAction::class)],
            'action_until' => ['nullable', 'date', 'after_or_equal:occurred_on'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
            'share_with_parents' => ['boolean'],
        ], ['description.required' => 'Say briefly what happened.']);

        $student = Student::query()->where('ulid', $data['student'])->firstOrFail();
        Gate::authorize('view', $student);

        $kind = BehaviourKind::from($data['kind']);
        $category = BehaviourCategory::from($data['category']);
        $action = $kind === BehaviourKind::Incident && filled($data['action'] ?? null) ? BehaviourAction::from($data['action']) : null;
        abort_if($action?->needsManager() && ! $user->can('behaviour.manage'), 403, 'Only the principal, head teacher or school admin can suspend or exclude.');

        $size = isset($data['points']) ? abs((int) $data['points']) : abs($category->points($kind));
        $record = BehaviourRecord::query()->create([
            'student_id' => $student->id,
            'term_id' => Term::current()?->id,
            'kind' => $kind,
            'category' => $category,
            'points' => $kind === BehaviourKind::Merit ? $size : -$size,
            'description' => trim($data['description']),
            'action' => $action,
            'action_until' => $action ? ($data['action_until'] ?? null) : null,
            'occurred_on' => $data['occurred_on'],
            'share_with_parents' => (bool) ($data['share_with_parents'] ?? false),
            'recorded_by' => $user->id,
        ]);

        activity('people')->performedOn($record)->log("recorded {$kind->label()} for {$student->fullName()}: {$category->label()}");

        $told = $record->share_with_parents ? $messages->behaviour($record->setRelation('student', $student), $user) : 0;

        return back()->with('status', "{$kind->label()} recorded for {$student->fullName()}.".($told > 0 ? ' The parents are being told.' : ''));
    }

    public function destroy(Request $request, BehaviourRecord $record): RedirectResponse
    {
        abort_unless($request->user()->can('behaviour.manage') || $record->recorded_by === $request->user()->id, 403);

        $record->delete();

        return back()->with('status', 'Record removed.');
    }

    /**
     * Students the user can record for (grouped by class), categories and actions.
     *
     * @return array{studentOptions: Collection<string, array<string, string>>, meritCategories: array<string, string>, incidentCategories: array<string, string>, actions: array<string, string>}
     */
    public static function formOptions(User $user): array
    {
        return [
            'studentOptions' => StudentPicker::options($user),
            'meritCategories' => BehaviourCategory::optionsFor(BehaviourKind::Merit),
            'incidentCategories' => BehaviourCategory::optionsFor(BehaviourKind::Incident),
            'actions' => BehaviourAction::options($user->can('behaviour.manage')),
        ];
    }
}
