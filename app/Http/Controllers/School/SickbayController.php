<?php

namespace App\Http\Controllers\School;

use App\Enums\SickbayOutcome;
use App\Http\Controllers\Controller;
use App\Models\SickbayVisit;
use App\Models\Student;
use App\Support\People\StudentPicker;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The sickbay register: who came in, what was wrong, what they were given and what
 * happened next, with each student's blood group, genotype and health notes alongside.
 */
class SickbayController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));

        return view('school.sickbay.index', [
            'visits' => SickbayVisit::query()->with(['student.currentEnrolment.classArm.level', 'attendant'])
                ->when($search !== '', fn ($query) => $query->whereHas('student', fn ($query) => $query
                    ->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('admission_no', 'like', "%{$search}%")))
                ->latest('visited_at')->paginate(30)->withQueryString(),
            'search' => $search,
            'stats' => [
                'today' => SickbayVisit::query()->whereDate('visited_at', today())->count(),
                'week' => SickbayVisit::query()->where('visited_at', '>=', now()->startOfWeek())->count(),
                'sent_home' => SickbayVisit::query()->where('visited_at', '>=', now()->subDays(30))->whereIn('outcome', [SickbayOutcome::SentHome, SickbayOutcome::Referred])->count(),
                'fevers' => SickbayVisit::query()->where('visited_at', '>=', now()->startOfWeek())->where('temperature', '>=', 37.5)->count(),
            ],
            'outcomes' => SickbayOutcome::options(),
            'studentOptions' => StudentPicker::options($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('visit', [
            'student' => ['required', 'string', 'size:26'],
            'visited_at' => ['required', 'date', 'before_or_equal:now'],
            'complaint' => ['required', 'string', 'max:160'],
            'temperature' => ['nullable', 'numeric', 'between:30,45'],
            'treatment' => ['nullable', 'string', 'max:255'],
            'medication' => ['nullable', 'string', 'max:160'],
            'outcome' => ['required', Rule::enum(SickbayOutcome::class)],
            'parent_notified' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'temperature.between' => 'Enter the temperature in °C, e.g. 37.8.',
        ]);

        $student = Student::query()->where('ulid', $data['student'])->firstOrFail();
        Gate::authorize('view', $student);
        $visit = SickbayVisit::query()->create([
            ...collect($data)->except('student')->all(),
            'student_id' => $student->id,
            'parent_notified' => $request->boolean('parent_notified'),
            'attended_by' => $request->user()->id,
        ]);

        activity('school-life')->performedOn($visit)->log('recorded a sickbay visit for '.$student->fullName());

        return redirect()->route('school.sickbay.index')->with('status', $student->fullName().'’s visit is recorded.');
    }
}
