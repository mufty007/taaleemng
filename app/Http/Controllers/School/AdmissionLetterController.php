<?php

namespace App\Http\Controllers\School;

use App\Enums\ApplicantStatus;
use App\Http\Controllers\Controller;
use App\Models\Applicant;
use App\Support\Admissions\AdmissionLetter;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admission letters for applicants offered a place: print one or a whole batch, or email
 * the family a link to read and accept it.
 */
class AdmissionLetterController extends Controller
{
    public function show(Applicant $applicant, CurrentSchool $currentSchool): View
    {
        abort_unless(AdmissionLetter::applies($applicant), 404);
        $school = $currentSchool->getOrFail();

        return view('school.admissions.letters', [
            'school' => $school,
            'letters' => collect([AdmissionLetter::for($applicant, $school)]),
            'title' => 'Admission letter · '.$applicant->fullName(),
        ]);
    }

    /**
     * Every letter for applicants offered a place (or who have accepted), one per page.
     */
    public function batch(Request $request, CurrentSchool $currentSchool): View
    {
        $school = $currentSchool->getOrFail();
        $status = $request->validate(['status' => ['nullable', Rule::in([ApplicantStatus::Offered->value, ApplicantStatus::Accepted->value])]])['status'] ?? null;

        $applicants = Applicant::query()
            ->with(['classLevel', 'academicSession'])
            ->whereIn('status', $status ? [$status] : [ApplicantStatus::Offered, ApplicantStatus::Accepted])
            ->orderBy('last_name')->orderBy('first_name')
            ->get();

        abort_if($applicants->isEmpty(), 404);

        return view('school.admissions.letters', [
            'school' => $school,
            'letters' => $applicants->map(fn (Applicant $applicant) => AdmissionLetter::for($applicant, $school)),
            'title' => 'Admission letters',
        ]);
    }

    public function email(Applicant $applicant, CurrentSchool $currentSchool): RedirectResponse
    {
        abort_unless(AdmissionLetter::applies($applicant), 404);

        if (! AdmissionLetter::email($currentSchool->getOrFail(), $applicant)) {
            return back()->with('status', "There is no email address on {$applicant->first_name}’s application. Send the letter by WhatsApp instead.");
        }

        activity('admissions')->performedOn($applicant)->log("emailed the admission letter for {$applicant->fullName()}");

        return back()->with('status', "Admission letter emailed to {$applicant->guardianName()}.");
    }
}
