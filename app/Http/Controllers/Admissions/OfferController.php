<?php

namespace App\Http\Controllers\Admissions;

use App\Enums\ApplicantStatus;
use App\Http\Controllers\Controller;
use App\Models\Applicant;
use App\Support\Admissions\AdmissionLetter;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;

/**
 * The admission letter as the family sees it, from the signed link the school sent: read
 * it, print or save it, and accept the offer. No sign-in needed.
 */
class OfferController extends Controller
{
    public function show(CurrentSchool $currentSchool, string $applicant): View
    {
        $applicant = $this->applicant($applicant);
        $school = $currentSchool->getOrFail();

        return view('admissions.offer', [
            'school' => $school,
            'letter' => AdmissionLetter::for($applicant, $school),
            'acceptUrl' => $applicant->status === ApplicantStatus::Offered
                ? URL::temporarySignedRoute('offer.accept', now()->addDays(AdmissionLetter::LINK_DAYS), ['school' => $school->slug, 'applicant' => $applicant->ulid])
                : null,
        ]);
    }

    public function accept(string $applicant): RedirectResponse
    {
        $applicant = $this->applicant($applicant);

        if ($applicant->status === ApplicantStatus::Offered) {
            $applicant->update(['status' => ApplicantStatus::Accepted, 'accepted_at' => now()]);
            activity('admissions')->performedOn($applicant)->log("{$applicant->guardianName()} accepted the offer for {$applicant->fullName()} online");
        }

        return back()->with('status', "Thank you. The school has been told that you accept the offer for {$applicant->first_name}.");
    }

    private function applicant(string $ulid): Applicant
    {
        $applicant = Applicant::query()->with(['classLevel', 'academicSession'])->where('ulid', $ulid)->firstOrFail();
        abort_unless(AdmissionLetter::applies($applicant), 404);

        return $applicant;
    }
}
