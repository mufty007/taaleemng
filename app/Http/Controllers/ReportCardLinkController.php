<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Term;
use App\Support\Results\ReportCard;
use Illuminate\Contracts\View\View;

/**
 * A report card opened from the signed link in a "results are out" message or a WhatsApp
 * share: the same page parents see in the portal, without signing in. Only while the
 * class's results are published.
 */
class ReportCardLinkController extends Controller
{
    public function show(string $student, int $term): View
    {
        $student = Student::query()->where('ulid', $student)->firstOrFail();
        $term = Term::query()->with('academicSession')->findOrFail($term);

        return view('school.results.report', ReportCard::data($student, $term, publishedOnly: true) ?? abort(404));
    }
}
