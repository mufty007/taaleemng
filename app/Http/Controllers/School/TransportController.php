<?php

namespace App\Http\Controllers\School;

use App\Actions\Fees\AddChargeToInvoices;
use App\Enums\RideDirection;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Models\Term;
use App\Models\TransportRider;
use App\Models\TransportRoute;
use App\Support\Money;
use App\Support\People\StudentPicker;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The school bus: routes with their stops, driver and times, which students ride each route
 * this session, a printable manifest for the driver, and adding the bus fee to riders'
 * invoices for the term.
 */
class TransportController extends Controller
{
    public function index(): View
    {
        $routes = TransportRoute::query()->withCount('riders')->orderBy('name')->get();

        return view('school.transport.index', [
            'routes' => $routes,
            'stats' => [
                'routes' => $routes->count(),
                'riders' => $routes->sum('riders_count'),
                'seats' => $routes->sum('capacity'),
                'stops' => $routes->sum(fn (TransportRoute $route) => count($route->stops ?? [])),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $route = TransportRoute::query()->create($this->validateRoute($request));

        return to_route('school.transport.show', $route)->with('status', "{$route->name} added. Now add the riders.");
    }

    public function show(TransportRoute $route): View
    {
        $riders = $route->riders()->with('student.currentEnrolment.classArm.level')->get()
            ->sortBy(fn (TransportRider $rider) => array_search($rider->stop, $route->stops ?? [], true) === false ? 999 : array_search($rider->stop, $route->stops ?? [], true))
            ->values();

        return view('school.transport.show', [
            'route' => $route,
            'riders' => $riders,
            'studentOptions' => StudentPicker::options(auth()->user(), fn ($query) => $query->whereDoesntHave('transportRides', fn ($query) => $query->whereNull('ended_on'))),
            'directions' => RideDirection::options(),
            'term' => Term::current(),
        ]);
    }

    public function update(Request $request, TransportRoute $route): RedirectResponse
    {
        $route->update($this->validateRoute($request));

        return back()->with('status', 'Route saved.');
    }

    public function addRider(Request $request, TransportRoute $route): RedirectResponse
    {
        $data = $request->validateWithBag('rider', [
            'student' => ['required', 'string'],
            'stop' => ['nullable', 'string', 'max:80'],
            'direction' => ['required', Rule::enum(RideDirection::class)],
        ], ['student.required' => 'Choose a student.']);

        $student = Student::query()->where('ulid', $data['student'])->firstOrFail();
        $session = AcademicSession::current() ?? throw ValidationException::withMessages(['student' => 'Set up the current session first.'])->errorBag('rider');

        if ($route->capacity && $route->riders()->count() >= $route->capacity) {
            throw ValidationException::withMessages(['student' => "{$route->name} is full ({$route->capacity} seats)."])->errorBag('rider');
        }

        DB::transaction(function () use ($student, $route, $session, $data): void {
            TransportRider::query()->where('student_id', $student->id)->whereNull('ended_on')->update(['ended_on' => today()]);
            TransportRider::query()->create([
                'transport_route_id' => $route->id,
                'student_id' => $student->id,
                'academic_session_id' => $session->id,
                'stop' => $data['stop'] ?? null,
                'direction' => $data['direction'],
                'started_on' => today(),
            ]);
        });

        return back()->with('status', "{$student->fullName()} rides {$route->name}.");
    }

    public function removeRider(TransportRoute $route, TransportRider $rider): RedirectResponse
    {
        abort_unless($rider->transport_route_id === $route->id && $rider->ended_on === null, 404);

        $rider->update(['ended_on' => today()]);

        return back()->with('status', "{$rider->student->fullName()} no longer rides {$route->name}.");
    }

    /**
     * Add the route's fee to each rider's invoice for this term (once per invoice).
     */
    public function bill(Request $request, TransportRoute $route, AddChargeToInvoices $addCharge): RedirectResponse
    {
        abort_unless($request->user()->can('fees.manage'), 403);
        $term = Term::current();

        if (! $route->fee || $term === null) {
            return back()->with('status', $route->fee ? 'Make a term current first.' : 'Set the route’s fee per term first.');
        }

        ['billed' => $billed, 'noInvoice' => $noInvoice] = $addCharge->handle($route->riders()->pluck('student_id'), $term, "School bus: {$route->name}", $route->fee);

        if ($billed > 0) {
            activity('fees')->log("added the {$route->name} bus fee (".Money::format($route->fee).") to {$billed} ".str('invoice')->plural($billed));
        }

        return back()->with('status', collect([
            "Bus fee added to {$billed} ".str('invoice')->plural($billed).'.',
            $noInvoice > 0 ? "{$noInvoice} ".str('rider')->plural($noInvoice).' have no invoice this term yet.' : null,
        ])->filter()->join(' '));
    }

    /**
     * Change a rider's stop or which way they ride.
     */
    public function updateRider(Request $request, TransportRoute $route, TransportRider $rider): RedirectResponse
    {
        abort_unless($rider->transport_route_id === $route->id && $rider->ended_on === null, 404);

        $rider->update($request->validateWithBag('rider_'.$rider->id, [
            'stop' => ['nullable', 'string', 'max:80'],
            'direction' => ['required', Rule::enum(RideDirection::class)],
        ]));

        return back()->with('status', "{$rider->student->fullName()} saved.");
    }

    /**
     * Remove a route nobody rides any more. Past riders' history goes with it.
     */
    public function destroy(TransportRoute $route): RedirectResponse
    {
        if ($route->riders()->exists()) {
            return back()->with('status', "Students still ride {$route->name}. Remove them or move them to another route first.");
        }

        $route->delete();
        activity('people')->log("removed the bus route {$route->name}");

        return to_route('school.transport.index')->with('status', "{$route->name} removed.");
    }

    public function print(TransportRoute $route): View
    {
        return view('school.transport.print', [
            'route' => $route,
            'riders' => $route->riders()->with(['student.currentEnrolment.classArm.level', 'student.guardians'])->get()
                ->sortBy(fn (TransportRider $rider) => array_search($rider->stop, $route->stops ?? [], true) === false ? 999 : array_search($rider->stop, $route->stops ?? [], true))
                ->values(),
        ]);
    }

    /**
     * @return array{name: string, vehicle: ?string, capacity: ?int, notes: ?string, driver_name: ?string, driver_phone: ?string, morning_time: ?string, afternoon_time: ?string, fee: ?int, stops: list<string>}
     */
    private function validateRoute(Request $request): array
    {
        $data = $request->validateWithBag('route', [
            'name' => ['required', 'string', 'max:80'],
            'vehicle' => ['nullable', 'string', 'max:60'],
            'capacity' => ['nullable', 'integer', 'between:1,200'],
            'notes' => ['nullable', 'string', 'max:255'],
            'driver_name' => ['nullable', 'string', 'max:80'],
            'driver_phone' => ['nullable', 'string', 'max:20'],
            'morning_time' => ['nullable', 'date_format:H:i'],
            'afternoon_time' => ['nullable', 'date_format:H:i'],
            'fee' => ['nullable', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'],
            'stops' => ['nullable', 'string', 'max:2000'],
        ], ['fee.regex' => 'Enter an amount like 45,000.']);

        return [
            ...$data,
            'fee' => filled($data['fee'] ?? null) ? Money::toKobo((string) $data['fee']) : null,
            'stops' => array_values(array_filter(array_map('trim', preg_split('/\R|,/', (string) ($data['stops'] ?? '')) ?: []))),
        ];
    }
}
