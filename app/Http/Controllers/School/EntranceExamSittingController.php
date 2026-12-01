<?php

namespace App\Http\Controllers\School;

use App\Actions\Admissions\AssignEntranceExam;
use App\Http\Controllers\Controller;
use App\Models\Applicant;
use App\Models\EntranceExam;
use App\Models\EntranceExamSitting;
use App\Support\Admissions\ExamInvite;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\TenantRule;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * One applicant's place in an entrance exam, from the admissions side: assign it,
 * send or renew the code, take it off again, and read the answers afterwards.
 */
class EntranceExamSittingController extends Controller
{
    public function store(Request $request, Applicant $applicant, AssignEntranceExam $assign): RedirectResponse
    {
        $data = $request->validateWithBag('exam', [
            'entrance_exam_id' => ['required', TenantRule::exists('entrance_exams')],
            'exam_at' => ['nullable', 'date'],
        ], ['entrance_exam_id.required' => 'Choose the exam.']);

        $exam = EntranceExam::query()->findOrFail($data['entrance_exam_id']);
        $sitting = $assign->handle($exam, $applicant, isset($data['exam_at']) ? Carbon::parse($data['exam_at']) : null);

        activity('admissions')->performedOn($applicant)->log("booked {$applicant->fullName()} for the entrance exam “{$exam->title}”");

        return to_route('school.admissions.show', $applicant)->with('status', "{$applicant->first_name} is booked for {$exam->title}. Code: {$sitting->displayCode()}");
    }

    /**
     * The candidate's answers next to the correct ones.
     */
    public function show(EntranceExamSitting $sitting): View
    {
        $sitting->load(['exam.questions', 'applicant.classLevel']);

        return view('school.admissions.exams.sitting', ['sitting' => $sitting, 'exam' => $sitting->exam, 'applicant' => $sitting->applicant]);
    }

    /**
     * A new code, for one that was lost, shared too widely, or ran out.
     */
    public function renewCode(EntranceExamSitting $sitting): RedirectResponse
    {
        if ($sitting->isHandedIn()) {
            return back()->with('status', 'This candidate has handed in, so the code isn’t needed any more.');
        }

        $sitting->load('applicant');
        $sitting->issueCode($sitting->applicant->exam_at);
        activity('admissions')->performedOn($sitting->applicant)->log("gave {$sitting->applicant->fullName()} a new entrance exam code");

        return back()->with('status', "New code for {$sitting->applicant->first_name}: {$sitting->displayCode()}. The old one no longer works.");
    }

    public function email(EntranceExamSitting $sitting, CurrentSchool $currentSchool): RedirectResponse
    {
        $sitting->load(['applicant', 'exam']);

        if (! ExamInvite::email($currentSchool->getOrFail(), $sitting)) {
            return back()->with('status', "There is no email address for {$sitting->applicant->first_name}’s parent. Send the code by WhatsApp instead.");
        }

        activity('admissions')->performedOn($sitting->applicant)->log("emailed the entrance exam code for {$sitting->applicant->fullName()}");

        return back()->with('status', "Code emailed to {$sitting->applicant->guardian_email}.");
    }

    public function destroy(EntranceExamSitting $sitting): RedirectResponse
    {
        $sitting->load(['applicant', 'exam']);

        if ($sitting->hasStarted() || $sitting->hasResult()) {
            return back()->with('status', "{$sitting->applicant->first_name} has already sat this exam, so it stays on the record.");
        }

        $sitting->delete();
        activity('admissions')->performedOn($sitting->applicant)->log("took {$sitting->applicant->fullName()} off the entrance exam “{$sitting->exam->title}”");

        return back()->with('status', "{$sitting->applicant->first_name} is no longer booked for {$sitting->exam->title}.");
    }
}
