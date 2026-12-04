<?php

namespace App\Http\Controllers\School;

use App\Enums\LeavingReason;
use App\Http\Controllers\Controller;
use App\Models\LeavingCertificate;
use App\Models\Student;
use App\Support\Numbering\SequenceGenerator;
use App\Support\Results\Transcript;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Documents for a student who is moving on: a transcript of every term's results, and a
 * numbered leaving certificate (testimonial) with a QR code anyone can check.
 */
class StudentRecordController extends Controller
{
    public function transcript(Request $request, Student $student): View
    {
        Gate::authorize('view', $student);

        return view('school.students.transcript', [
            'transcript' => Transcript::for($student->load('currentEnrolment.classArm.level'), publishedOnly: ! $request->user()->isStaffInCurrentSchool()),
        ]);
    }

    public function storeCertificate(Request $request, Student $student, SequenceGenerator $sequences): RedirectResponse
    {
        $data = $request->validateWithBag('certificate', [
            'reason' => ['required', Rule::enum(LeavingReason::class)],
            'left_on' => ['required', 'date', 'before_or_equal:today'],
            'conduct' => ['required', Rule::in(LeavingCertificate::CONDUCT)],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'update_status' => ['boolean'],
        ]);

        $student->load('currentEnrolment.classArm.level', 'enrolments.classArm.level');
        $lastClass = $student->currentEnrolment?->classArm->displayName() ?? $student->enrolments->sortByDesc('academic_session_id')->first()?->classArm?->displayName() ?? '—';
        $reason = LeavingReason::from($data['reason']);

        $certificate = DB::transaction(function () use ($student, $data, $reason, $lastClass, $sequences, $request): LeavingCertificate {
            $certificate = LeavingCertificate::query()->create([
                'student_id' => $student->id,
                'serial_no' => $sequences->next('certificate_no', Carbon::parse($data['left_on'])),
                'reason' => $reason,
                'admitted_on' => $student->admitted_on,
                'left_on' => $data['left_on'],
                'last_class' => $lastClass,
                'conduct' => $data['conduct'],
                'remarks' => filled($data['remarks'] ?? null) ? trim((string) $data['remarks']) : null,
                'issued_by' => $request->user()->id,
            ]);

            if ($request->boolean('update_status')) {
                $student->update(['status' => $reason->status()]);
            }

            return $certificate;
        });

        activity('people')->performedOn($student)->log("issued leaving certificate {$certificate->serial_no} to {$student->fullName()}");

        return to_route('school.certificates.show', $certificate)->with('status', 'Certificate issued.');
    }

    public function showCertificate(LeavingCertificate $certificate): View
    {
        Gate::authorize('view', $certificate->student);

        return view('school.students.certificate', ['certificate' => $certificate->load(['student', 'issuer'])]);
    }
}
