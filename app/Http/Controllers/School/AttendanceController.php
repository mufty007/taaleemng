<?php

namespace App\Http\Controllers\School;

use App\Actions\Attendance\MarkRemainingPresent;
use App\Enums\AttendanceStatus;
use App\Enums\SchoolRole;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRegisterReopen;
use App\Models\ClassArm;
use App\Models\User;
use App\Support\Attendance\ClassRegister;
use App\Support\Messaging\ParentMessages;
use App\Support\Permissions\VicePrincipalRights;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The daily class register, taken by the form teacher, and the whole-school view for the office.
 */
class AttendanceController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $date = $this->date($request);

        if (! $user->can('attendance.view')) {
            $formClass = ClassArm::query()->where('form_teacher_id', $user->staffRecord()->id ?? 0)->first();

            return $formClass
                ? to_route('school.attendance.register', [$formClass, 'date' => $date->toDateString()])
                : view('school.attendance.not-form-teacher');
        }

        $session = AcademicSession::current();
        $arms = ClassArm::query()
            ->with(['level', 'formTeacher'])
            ->withCount(['enrolments' => fn ($query) => $query->where('academic_session_id', $session->id ?? 0)])
            ->get()
            ->filter(fn (ClassArm $arm) => $arm->enrolments_count > 0)
            ->sortBy(fn (ClassArm $arm) => sprintf('%03d-%s', $arm->level->position, $arm->name))
            ->values();

        $counts = AttendanceRecord::query()
            ->whereDate('date', $date)
            ->selectRaw('class_arm_id, status, count(*) as total')
            ->groupBy('class_arm_id', 'status')
            ->get()
            ->groupBy('class_arm_id')
            ->map(fn (Collection $rows) => $rows->mapWithKeys(fn (AttendanceRecord $row) => [$row->status->value => (int) $row->getAttribute('total')]));

        return view('school.attendance.index', [
            'date' => $date,
            'term' => ClassRegister::termFor($date),
            'arms' => $arms,
            'counts' => $counts,
        ]);
    }

    public function register(Request $request, ClassArm $classArm): View
    {
        $this->authorizeRegister($request->user(), $classArm);
        $classArm->load(['level', 'formTeacher']);
        $register = ClassRegister::for($classArm, $this->date($request));

        $monday = $register->date->copy()->startOfWeek(Carbon::MONDAY);
        $marked = AttendanceRecord::query()
            ->where('class_arm_id', $classArm->id)
            ->whereBetween('date', [$monday->toDateString(), $monday->copy()->addDays(4)->toDateString()])
            ->distinct()
            ->pluck('date')
            ->map(fn ($day) => Carbon::parse($day)->toDateString())
            ->flip();

        return view('school.attendance.register', [
            'arm' => $classArm,
            'register' => $register,
            'date' => $register->date,
            'term' => $register->term,
            'week' => collect(range(0, 4))->map(fn (int $offset) => $monday->copy()->addDays($offset)),
            'marked' => $marked,
        ]);
    }

    public function markRemaining(Request $request, MarkRemainingPresent $mark): RedirectResponse
    {
        abort_unless($request->user()->can('attendance.view'), 403);

        $date = ClassRegister::schoolDay((string) $request->input('date', $request->query('date')));
        $result = $mark->handle($date, $request->user(), includeStaff: true);

        activity('attendance')->log("marked remaining present for {$date->toDateString()}");

        $parts = [];
        if ($result['students'] > 0) {
            $parts[] = "{$result['students']} students across {$result['classes']} classes";
        }
        if ($result['staff'] > 0) {
            $parts[] = "{$result['staff']} staff";
        }

        return to_route('school.attendance.index', ['date' => $date->toDateString()])->with('status', $parts === []
            ? 'Everyone already marked for that day.'
            : 'Marked present: '.implode(' and ', $parts).'.');
    }

    /**
     * Save the register for one day (JSON, from the register page).
     */
    public function save(Request $request, ClassArm $classArm, ParentMessages $messages): JsonResponse
    {
        $user = $request->user();
        $this->authorizeRegister($user, $classArm);

        $date = Carbon::parse((string) $request->input('date'))->startOfDay();
        $term = ClassRegister::termFor($date);

        if ($term === null || $date->isWeekend() || $date->isFuture()) {
            throw ValidationException::withMessages(['date' => 'The register can only be taken on a school day within a term, up to today.']);
        }

        if ($term->isClosed()) {
            throw ValidationException::withMessages(['date' => "{$term->name} is closed. Ask an admin to reopen it to change the register."]);
        }

        if (ClassRegister::isLocked($classArm, $date, $term)) {
            throw ValidationException::withMessages(['date' => 'This term has ended. Ask a school admin to open the register again.']);
        }

        $enrolmentIds = ClassRegister::enrolments($classArm, $term)->pluck('id')->all();

        $data = $request->validate([
            'date' => ['required', 'date'],
            'records' => ['required', 'array', 'max:200'],
            'records.*.enrolment' => ['required', 'integer', Rule::in($enrolmentIds)],
            'records.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'records.*.note' => ['nullable', 'string', 'max:200'],
        ]);

        DB::transaction(function () use ($data, $date, $term, $classArm, $user): void {
            foreach ($data['records'] as $row) {
                AttendanceRecord::query()->updateOrCreate(
                    ['enrolment_id' => $row['enrolment'], 'date' => $date->toDateString()],
                    ['term_id' => $term->id, 'class_arm_id' => $classArm->id, 'status' => $row['status'], 'note' => $row['note'] ?? null, 'recorded_by' => $user->id],
                );
            }
        });

        // Today's register: tell the parents of children marked absent (after a short wait, in case it is corrected).
        if ($date->isToday()) {
            $absent = AttendanceRecord::query()
                ->with('enrolment.student')
                ->where('class_arm_id', $classArm->id)
                ->whereDate('date', $date)
                ->where('status', AttendanceStatus::Absent)
                ->get();

            foreach ($absent as $record) {
                if ($record->enrolment?->student !== null) {
                    $messages->absent($record, $record->enrolment->student, $user);
                }
            }
        }

        if (ClassRegister::termHasEnded($term)) {
            activity('attendance')->performedOn($classArm)->causedBy($user)
                ->log("changed {$classArm->displayName()} register for {$date->toDateString()} after term end");
        }

        return response()->json(['saved' => count($data['records'])]);
    }

    /**
     * A school admin opens a register that locked when the term ended.
     */
    public function reopen(Request $request, ClassArm $classArm): RedirectResponse
    {
        $user = $request->user();
        $allowed = $user->hasRole(SchoolRole::SchoolAdmin->value)
            || (VicePrincipalRights::isVicePrincipal($user) && VicePrincipalRights::allows($user, 'open_locked_register'));
        abort_unless($allowed, 403);

        $date = ClassRegister::schoolDay((string) $request->input('date', $request->query('date')));
        $term = ClassRegister::termFor($date);

        abort_unless($term !== null && ClassRegister::termHasEnded($term), 422, 'This register is not locked by the term end.');

        AttendanceRegisterReopen::query()->updateOrCreate(
            ['class_arm_id' => $classArm->id, 'date' => $date->toDateString()],
            ['reopened_by' => $request->user()->id, 'reopened_at' => now()],
        );

        activity('attendance')->performedOn($classArm)->causedBy($request->user())
            ->log("reopened {$classArm->displayName()} register for {$date->toDateString()}");

        return back()->with('status', "{$classArm->displayName()} register for {$date->format('j M Y')} is open again.");
    }

    public static function canTake(User $user, ClassArm $classArm): bool
    {
        return $user->can('attendance.view') && $user->can('attendance.take')
            || ($classArm->form_teacher_id !== null && $classArm->form_teacher_id === $user->staffRecord()?->id);
    }

    private function authorizeRegister(User $user, ClassArm $classArm): void
    {
        abort_unless(self::canTake($user, $classArm), 403);
    }

    private function date(Request $request): Carbon
    {
        return ClassRegister::schoolDay((string) $request->query('date'));
    }
}
