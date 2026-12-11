<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\Results\ReportCard;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A report card opened from the signed link in a "results are out" message or a WhatsApp
 * share, only while the class's results are published. The link alone is not enough: the
 * visitor first gives the phone number the school has for the parents (or is signed in as
 * the parent, or came through the result checker), so a forwarded link shows nothing.
 */
class ReportCardLinkController extends Controller
{
    public function show(Request $request, CurrentSchool $currentSchool, string $student, int $term): View
    {
        [$student, $term] = $this->resolve($student, $term);
        $data = ReportCard::data($student, $term, publishedOnly: true) ?? abort(404);

        if (! ReportCard::linkUnlocked($student, $request->user())) {
            return view('school.results.report-unlock', [
                'school' => $currentSchool->getOrFail(),
                'student' => $student,
                'term' => $term,
                'hasPhone' => ReportCard::familyPhones($student) !== [],
            ]);
        }

        return view('school.results.report', $data);
    }

    public function unlock(Request $request, string $student, int $term): RedirectResponse
    {
        [$student, $term] = $this->resolve($student, $term);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']], ['phone.required' => 'Enter your phone number.']);

        if (! in_array(User::normalisePhone($data['phone']), ReportCard::familyPhones($student), true)) {
            throw ValidationException::withMessages(['phone' => 'That number doesn’t match the one the school has for '.$student->first_name.'’s parents. Use the number you gave the school, or ask the school to check it.']);
        }

        ReportCard::unlockLink($student);
        activity('results')->performedOn($student)->withProperties(['term' => $term->id, 'ip' => $request->ip()])->log('opened a shared report card link');

        return redirect()->to($request->fullUrl());
    }

    /**
     * @return array{Student, Term}
     */
    private function resolve(string $student, int $term): array
    {
        return [
            Student::query()->where('ulid', $student)->firstOrFail(),
            Term::query()->with('academicSession')->findOrFail($term),
        ];
    }
}
