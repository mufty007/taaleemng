<?php

namespace App\Http\Controllers\School;

use App\Enums\ExeatStatus;
use App\Http\Controllers\Controller;
use App\Models\Exeat;
use App\Models\Student;
use App\Models\User;
use App\Support\People\StudentPicker;
use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Exeats: permission for a student to leave school (mostly boarders). Staff give one, print
 * the gate pass, and sign the student out at the gate and back in when they return.
 */
class ExeatController extends Controller
{
    public const VIEWS = ['out' => 'Out now', 'upcoming' => 'Approved', 'overdue' => 'Overdue', 'history' => 'History'];

    public function index(Request $request): View
    {
        $show = array_key_exists((string) $request->query('show'), self::VIEWS) ? (string) $request->query('show') : 'out';
        $filters = [
            'out' => fn (Builder $query) => $query->where('status', ExeatStatus::Out),
            'upcoming' => fn (Builder $query) => $query->where('status', ExeatStatus::Approved),
            'overdue' => fn (Builder $query) => $query->where('status', ExeatStatus::Out)->where('returns_by', '<', now()),
            'history' => fn (Builder $query) => $query->whereIn('status', [ExeatStatus::Returned, ExeatStatus::Cancelled]),
        ];

        return view('school.exeats.index', [
            'show' => $show,
            'views' => self::VIEWS,
            'counts' => collect($filters)->map(fn (Closure $filter) => Exeat::query()->tap($filter)->count())->all(),
            'exeats' => Exeat::query()->tap($filters[$show])->with(['student.currentEnrolment.classArm.level', 'approver'])
                ->orderBy($show === 'history' ? 'updated_at' : 'returns_by', $show === 'history' ? 'desc' : 'asc')
                ->paginate(30)->withQueryString(),
            'studentOptions' => StudentPicker::options($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('exeat', [
            'student' => ['required', 'string', 'size:26'],
            'reason' => ['required', 'string', 'max:160'],
            'destination' => ['nullable', 'string', 'max:160'],
            'collected_by' => ['required', 'string', 'max:120'],
            'collector_relationship' => ['nullable', 'string', 'max:40'],
            'collector_phone' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (User::normalisePhone((string) $value) === null) {
                    $fail('Enter a valid Nigerian phone number, e.g. 0803 123 4567.');
                }
            }],
            'leaves_at' => ['required', 'date'],
            'returns_by' => ['required', 'date', 'after:leaves_at'],
        ], [
            'returns_by.after' => 'The return time must be after they leave.',
        ]);

        $student = Student::query()->where('ulid', $data['student'])->firstOrFail();
        Gate::authorize('view', $student);
        $exeat = Exeat::query()->create([
            ...collect($data)->except('student')->all(),
            'student_id' => $student->id,
            'collector_phone' => filled($data['collector_phone'] ?? null) ? User::normalisePhone($data['collector_phone']) : null,
            'status' => ExeatStatus::Approved,
            'approved_by' => $request->user()->id,
        ]);

        activity('school-life')->performedOn($exeat)->log('gave '.$student->fullName().' an exeat: '.$exeat->reason);

        return redirect()->route('school.exeats.index', ['show' => 'upcoming'])
            ->with('status', $student->fullName().'’s exeat is approved. Print the gate pass for the person collecting them.');
    }

    public function pass(CurrentSchool $currentSchool, Exeat $exeat): View
    {
        $exeat->load(['student.currentEnrolment.classArm.level', 'approver']);

        return view('school.exeats.pass', ['school' => $currentSchool->getOrFail(), 'exeat' => $exeat]);
    }

    public function depart(Exeat $exeat): RedirectResponse
    {
        abort_unless($exeat->status === ExeatStatus::Approved, 409);
        $exeat->update(['status' => ExeatStatus::Out, 'departed_at' => now()]);
        activity('school-life')->performedOn($exeat)->log('signed '.$exeat->student->fullName().' out on exeat');

        return back()->with('status', $exeat->student->fullName().' is signed out. Due back '.$exeat->returns_by?->format('D j M, g:ia').'.');
    }

    public function return(Exeat $exeat): RedirectResponse
    {
        abort_unless($exeat->status === ExeatStatus::Out, 409);
        $exeat->update(['status' => ExeatStatus::Returned, 'returned_at' => now()]);
        activity('school-life')->performedOn($exeat)->log('signed '.$exeat->student->fullName().' back in from exeat');

        return back()->with('status', $exeat->student->fullName().' is back in school.');
    }

    public function cancel(Exeat $exeat): RedirectResponse
    {
        abort_unless($exeat->status === ExeatStatus::Approved, 409);
        $exeat->update(['status' => ExeatStatus::Cancelled, 'cancelled_at' => now()]);
        activity('school-life')->performedOn($exeat)->log('cancelled '.$exeat->student->fullName().'’s exeat');

        return back()->with('status', 'The exeat is cancelled.');
    }
}
