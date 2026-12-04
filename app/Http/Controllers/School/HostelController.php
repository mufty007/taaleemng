<?php

namespace App\Http\Controllers\School;

use App\Enums\HostelGender;
use App\Enums\StaffStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Hostel;
use App\Models\HostelAllocation;
use App\Models\HostelRoom;
use App\Models\Staff;
use App\Models\Student;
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
 * Boarding: hostels and their rooms, who sleeps in which room this session, and spare beds.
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
            'wardens' => Staff::query()->where('status', StaffStatus::Active)->orderBy('last_name')->get()->mapWithKeys(fn (Staff $staff) => [$staff->id => $staff->fullName()])->all(),
            'boarders' => HostelAllocation::query()->whereNull('vacated_on')->count(),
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
        ]);

        $hostel = DB::transaction(function () use ($data): Hostel {
            $hostel = Hostel::query()->create(['name' => $data['name'], 'gender' => $data['gender'], 'warden_id' => $data['warden_id'] ?? null]);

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
        ]);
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
}
