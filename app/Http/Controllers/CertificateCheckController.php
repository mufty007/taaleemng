<?php

namespace App\Http\Controllers;

use App\Models\LeavingCertificate;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;

/**
 * What the QR code on a leaving certificate opens: was this certificate really issued by
 * the school, and to whom?
 */
class CertificateCheckController extends Controller
{
    public function show(CurrentSchool $currentSchool, string $ulid): View
    {
        return view('school.students.certificate-check', [
            'school' => $currentSchool->getOrFail(),
            'certificate' => LeavingCertificate::query()->with('student')->where('ulid', $ulid)->first(),
        ]);
    }
}
