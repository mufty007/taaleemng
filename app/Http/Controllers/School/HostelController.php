<?php

namespace App\Http\Controllers\School;

use App\Actions\Fees\AddChargeToInvoices;
use App\Enums\HostelGender;
use App\Enums\StaffStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Hostel;
use App\Models\HostelAllocation;
use App\Models\HostelRoom;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Support\Money;
use App\Support\People\StudentPicker;
use App\Support\Tenancy\TenantRule;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Boarding: hostels and their rooms, who sleeps in which room this session, spare beds,
 * and adding the boarding fee to boarders' invoices for the term.
 */
class HostelController extends Controller
{
    public function index(): View
    {
        $hostels = Hostel::query()
            ->with(['warden', 'rooms' => fn ($query) => $query->withCount('occupants')])
            ->orderBy('name')
            ->get();

        return view('school.hostels.index', [
            'hostels' => $hostels,
            'genders' => HostelGender::options(),
            'wardens' => $this->wardens(),
            'boarders' => HostelAllocation::query()->whereNull('vacated_on')
                ->with(['student.currentEnrolment.classArm.level', 'room.hostel'])
                ->get()
                ->sortBy(fn (HostelAllocation $allocation) => $allocation->student->fullName())
                ->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('hostel', [
            'name' => ['required', 'string', 'max:80'],
            'gender' => ['required', Rule::enum(HostelGender::class)],
            'warden_id' => ['nullable', 'integer', TenantRule::exists('staff')],
            'rooms' => ['required', 'integer', 'between:1,200'],
            'beds' => ['required', 'integer', 'between:1,40'],
            'fee' => ['nullable', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'],
        ], ['fee.regex' => 'Enter an amount like 120,000.']);

        $hostel = DB::transaction(function () use ($data): Hostel {
            $hostel = Hostel::query()->create([
                'name' => $data['name'], 'gender' => $data['gender'], 'warden_id' => $data['warden_id'] ?? null,
                'fee' => filled($data['fee'] ?? null) ? Money::toKobo((string) $data['fee']) : null,
            ]);

            foreach (range(1, (int) $data['rooms']) as $number) {
                $hostel->rooms()->create(['name' => 'Room '.$number, 'beds' => $data['beds']]);
            }

            return $hostel;
        });

        activity('people')->log("added the hostel {$hostel->name}");

        return to_route('school.hostels.show', $hostel)->with('status', "{$hostel->name} added with {$data['rooms']} rooms.");
    }

    public function show(Hostel $hostel): View
    {
        $hostel->load(['warden', 'rooms.occupants.student.currentEnrolment.classArm.level']);

        return view('school.hostels.show', [
            'hostel' => $hostel,
            'studentOptions' => StudentPicker::options(auth()->user(), fn (Builder $query) => $query
                ->when($hostel->gender !== HostelGender::Mixed, fn (Builder $query) => $query->where('gender', $hostel->gender->value))
                ->whereDoesntHave('hostelAllocations', fn (Builder $query) => $query->whereNull('vacated_on'))),
            'rooms' => $hostel->rooms->filter(fn (HostelRoom $room) => $room->occupants->count() < $room->beds)->mapWithKeys(fn (HostelRoom $room) => [$room->id => $room->name.' ('.($room->beds - $room->occupants->count()).' free)'])->all(),
            'genders' => HostelGender::options(),
            'wardens' => $this->wardens(),
            'term' => Term::current(),
            'history' => HostelAllocation::query()->whereNotNull('vacated_on')->whereIn('hostel_room_id', $hostel->rooms->pluck('id'))
                ->with(['student', 'room'])->latest('vacated_on')->latest('id')->limit(30)->get(),
        ]);
    }

    public function update(Request $request, Hostel $hostel): RedirectResponse
    {
        $data = $request->validateWithBag('hostel', [
            'name' => ['required', 'string', 'max:80'],
            'gender' => ['required', Rule::enum(HostelGender::class)],
            'warden_id' => ['nullable', 'integer', TenantRule::exists('staff')],
            'fee' => ['nullable', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['fee.regex' => 'Enter an amount like 120,000.']);

        $gender = HostelGender::from($data['gender']);
        $misfits = $hostel->rooms()->with('occupants.student')->get()->flatMap->occupants
            ->reject(fn (HostelAllocation $allocation) => $gender->admits($allocation->student->gender))->count();

        if ($misfits > 0) {
            throw ValidationException::withMessages(['gender' => "{$misfits} ".str('boarder')->plural($misfits)." in {$hostel->name} would not fit a {$gender->label()} hostel. Move them first."])->errorBag('hostel');
        }

        $hostel->update([...$data, 'fee' => filled($data['fee'] ?? null) ? Money::toKobo((string) $data['fee']) : null]);
        activity('people')->log("updated the hostel {$hostel->name}");

        return back()->with('status', "{$hostel->name} saved.");
    }

    /**
     * Remove a hostel with nobody in it. Its past boarders' history goes with it.
     */
    public function destroy(Hostel $hostel): RedirectResponse
    {
        if (HostelAllocation::query()->whereNull('vacated_on')->whereIn('hostel_room_id', $hostel->rooms()->pluck('id'))->exists()) {
            return back()->with('status', "Students still sleep in {$hostel->name}. Move them out first.");
        }

        $hostel->delete();
        activity('people')->log("removed the hostel {$hostel->name}");

        return to_route('school.hostels.index')->with('status', "{$hostel->name} removed.");
    }

    public function addRoom(Request $request, Hostel $hostel): RedirectResponse
    {
        $data = $request->validateWithBag('room', [
            'name' => ['required', 'string', 'max:40', Rule::unique('hostel_rooms')->where('hostel_id', $hostel->id)],
            'beds' => ['required', 'integer', 'between:1,40'],
        ]);

        $hostel->rooms()->create($data);

        return back()->with('status', "{$data['name']} added.");
    }

    public function updateRoom(Request $request, Hostel $hostel, HostelRoom $room): RedirectResponse
    {
        abort_unless($room->hostel_id === $hostel->id, 404);
        $occupied = $room->occupants()->count();

        $data = $request->validateWithBag('room_'.$room->id, [
            'name' => ['required', 'string', 'max:40', Rule::unique('hostel_rooms')->where('hostel_id', $hostel->id)->ignore($room->id)],
            'beds' => ['required', 'integer', 'between:'.max(1, $occupied).',40'],
            'notes' => ['nullable', 'string', 'max:120'],
        ], ['beds.between' => $occupied > 1 ? "{$occupied} students sleep here, so keep at least {$occupied} beds." : 'Between 1 and 40 beds.']);

        $room->update($data);

        return back()->with('status', "{$room->name} saved.");
    }

    public function destroyRoom(Hostel $hostel, HostelRoom $room): RedirectResponse
    {
        abort_unless($room->hostel_id === $hostel->id, 404);

        if ($room->occupants()->exists()) {
            return back()->with('status', "Students still sleep in {$room->name}. Move them out first.");
        }

        $room->delete();

        return back()->with('status', "{$room->name} removed.");
    }

    /**
     * Add the hostel's boarding fee to each boarder's invoice for this term (once per invoice).
     */
    public function bill(Request $request, Hostel $hostel, AddChargeToInvoices $addCharge): RedirectResponse
    {
        abort_unless($request->user()->can('fees.manage'), 403);
        $term = Term::current();

        if (! $hostel->fee || $term === null) {
            return back()->with('status', $hostel->fee ? 'Make a term current first.' : 'Set the hostel’s fee per term first.');
        }

        $boarders = HostelAllocation::query()->whereNull('vacated_on')->whereIn('hostel_room_id', $hostel->rooms()->pluck('id'))->pluck('student_id');
        ['billed' => $billed, 'noInvoice' => $noInvoice] = $addCharge->handle($boarders, $term, "Boarding: {$hostel->name}", $hostel->fee);

        if ($billed > 0) {
            activity('fees')->log("added the {$hostel->name} boarding fee (".Money::format($hostel->fee).") to {$billed} ".str('invoice')->plural($billed));
        }

        return back()->with('status', collect([
            "Boarding fee added to {$billed} ".str('invoice')->plural($billed).'.',
            $noInvoice > 0 ? "{$noInvoice} ".str('boarder')->plural($noInvoice).' have no invoice this term yet.' : null,
        ])->filter()->join(' '));
    }

    /**
     * Put a student in a room for this session.
     */
    public function allocate(Request $request, Hostel $hostel): RedirectResponse
    {
        $data = $request->validateWithBag('allocate', [
            'student' => ['required', 'string'],
            'hostel_room_id' => ['required', 'integer', Rule::exists('hostel_rooms', 'id')->where('hostel_id', $hostel->id)],
            'bed' => ['nullable', 'string', 'max:10'],
        ], ['student.required' => 'Choose a student.', 'hostel_room_id.required' => 'Choose a room.']);

        $student = Student::query()->where('ulid', $data['student'])->firstOrFail();
        $room = HostelRoom::query()->withCount('occupants')->findOrFail($data['hostel_room_id']);
        $session = AcademicSession::current() ?? throw ValidationException::withMessages(['student' => 'Set up the current session first.'])->errorBag('allocate');

        if (! $hostel->gender->admits($student->gender)) {
            throw ValidationException::withMessages(['student' => "{$hostel->name} is a {$hostel->gender->label()} hostel."])->errorBag('allocate');
        }

        if ($room->occupants_count >= $room->beds) {
            throw ValidationException::withMessages(['hostel_room_id' => "{$room->name} is full."])->errorBag('allocate');
        }

        DB::transaction(function () use ($student, $room, $session, $data, $request): void {
            // Moving rooms: the old bed is freed.
            HostelAllocation::query()->where('student_id', $student->id)->whereNull('vacated_on')->update(['vacated_on' => today()]);
            HostelAllocation::query()->create([
                'hostel_room_id' => $room->id,
                'student_id' => $student->id,
                'academic_session_id' => $session->id,
                'bed' => $data['bed'] ?? null,
                'allocated_on' => today(),
                'allocated_by' => $request->user()->id,
            ]);
        });

        return back()->with('status', "{$student->fullName()} is in {$room->name}.");
    }

    public function vacate(Hostel $hostel, HostelAllocation $allocation): RedirectResponse
    {
        abort_unless($allocation->room->hostel_id === $hostel->id && $allocation->vacated_on === null, 404);

        $allocation->update(['vacated_on' => today()]);

        return back()->with('status', "{$allocation->student->fullName()} has moved out of {$allocation->room->name}.");
    }

    public function print(Hostel $hostel): View
    {
        return view('school.hostels.print', ['hostel' => $hostel->load(['warden', 'rooms.occupants.student.currentEnrolment.classArm.level'])]);
    }

    /**
     * @return array<int, string>
     */
    private function wardens(): array
    {
        return Staff::query()->where('status', StaffStatus::Active)->orderBy('last_name')->get()->mapWithKeys(fn (Staff $staff) => [$staff->id => $staff->fullName()])->all();
    }
}
