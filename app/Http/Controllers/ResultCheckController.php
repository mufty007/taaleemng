<?php

namespace App\Http\Controllers;

use App\Models\ResultPin;
use App\Models\Student;
use App\Models\Term;
use App\Support\Results\ReportCard;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * The public result checker: a family types the admission number and the PIN from a
 * result card, picks the term, and sees the report card if that class's results are
 * published. A PIN belongs to the first student it is used for.
 */
class ResultCheckController extends Controller
{
    public function show(CurrentSchool $currentSchool): View
    {
        return view('public.result-check', [
            'school' => $currentSchool->getOrFail(),
            'terms' => Term::query()->with('academicSession')->orderByDesc('id')->limit(9)->get()
                ->mapWithKeys(fn (Term $term) => [$term->id => $term->name.' · '.$term->academicSession?->name])->all(),
            'currentTerm' => Term::current(),
        ]);
    }

    public function check(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'admission_no' => ['required', 'string', 'max:40'],
            'pin' => ['required', 'string', 'max:20'],
            'term_id' => ['required', 'integer'],
        ], [
            'admission_no.required' => 'Enter the student’s admission number.',
            'pin.required' => 'Enter the PIN from the card.',
        ]);

        $term = Term::query()->with('academicSession')->find($data['term_id']) ?? throw ValidationException::withMessages(['term_id' => 'Choose a term.']);
        $student = Student::query()->where('admission_no', trim($data['admission_no']))->first();
        $pin = ResultPin::query()->where('pin_hash', ResultPin::hashOf($data['pin']))->first();

        if ($student === null || $pin === null || $pin->isVoid()) {
            throw ValidationException::withMessages(['pin' => 'That admission number and PIN don’t match our records. Check both and try again.']);
        }
        if ($pin->term_id !== null && $pin->term_id !== $term->id) {
            throw ValidationException::withMessages(['pin' => 'This PIN is for '.$pin->term->name.' · '.$pin->term->academicSession?->name.'.']);
        }
        if ($pin->student_id !== null && $pin->student_id !== $student->id) {
            throw ValidationException::withMessages(['pin' => 'This PIN has already been used for another student.']);
        }
        if ($pin->usesLeft() === 0) {
            throw ValidationException::withMessages(['pin' => 'This PIN has been used '.$pin->max_uses.' times, which is all it allows. Buy a new card from the school.']);
        }
        if (ReportCard::data($student, $term, publishedOnly: true) === null) {
            throw ValidationException::withMessages(['term_id' => 'Results for '.$term->name.' are not out yet for this student. Your PIN has not been used.']);
        }

        DB::transaction(function () use ($pin, $student): void {
            // Check again under a lock, so two quick submits can't both spend the last use or claim the PIN.
            $pin = ResultPin::query()->lockForUpdate()->findOrFail($pin->id);
            if ($pin->usesLeft() === 0 || ($pin->student_id !== null && $pin->student_id !== $student->id)) {
                throw ValidationException::withMessages(['pin' => 'This PIN has just been used. Check with the school.']);
            }

            $pin->forceFill([
                'student_id' => $student->id,
                'uses' => $pin->uses + 1,
                'first_used_at' => $pin->first_used_at ?? now(),
                'last_used_at' => now(),
            ])->save();
        });

        activity('results')->performedOn($pin)->withProperties(['student' => $student->admission_no, 'term' => $term->id, 'ip' => $request->ip()])
            ->log('checked results with PIN '.$pin->serial);

        // The PIN proves the family as well as the phone number would.
        ReportCard::unlockLink($student);

        return redirect()->to(URL::temporarySignedRoute('report-card.show', now()->addMinutes(30), ['student' => $student->ulid, 'term' => $term->id]));
    }
}
