<?php

namespace App\Http\Controllers\School;

use App\Enums\ApplicantStatus;
use App\Enums\EntranceExamMode;
use App\Enums\EntranceExamStatus;
use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Models\EntranceExam;
use App\Models\EntranceExamSitting;
use App\Support\Admissions\ExamInvite;
use App\Support\Classwork\QuestionSet;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Entrance exams for applicants: set the questions (or a paper exam's total), open it to
 * candidates, send each family their code, type in paper scores, and rank the results.
 */
class EntranceExamController extends Controller
{
    public function index(): View
    {
        $exams = EntranceExam::query()
            ->withCount(['questions', 'sittings', 'sittings as handed_in_count' => fn (Builder $query) => $query->whereNotNull('score')])
            ->withSum('questions', 'marks')
            ->latest()
            ->get();

        $averages = EntranceExamSitting::query()
            ->whereNotNull('score')
            ->where('max_score', '>', 0)
            ->selectRaw('entrance_exam_id, avg(score / max_score) * 100 as average')
            ->groupBy('entrance_exam_id')
            ->pluck('average', 'entrance_exam_id');

        return view('school.admissions.exams.index', [
            'exams' => $exams,
            'averages' => $averages,
            'modes' => collect(EntranceExamMode::cases())->mapWithKeys(fn (EntranceExamMode $mode) => [$mode->value => $mode->label()])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('exam', [
            'title' => ['required', 'string', 'max:150'],
            'mode' => ['required', Rule::enum(EntranceExamMode::class)],
            'duration_minutes' => ['nullable', 'integer', 'between:5,300'],
            'paper_marks' => ['nullable', 'integer', 'between:1,1000'],
            'pass_mark' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $online = $data['mode'] === EntranceExamMode::Online->value;
        $exam = EntranceExam::query()->create([
            ...$data,
            'duration_minutes' => $online ? ($data['duration_minutes'] ?? null) : null,
            'paper_marks' => $online ? null : ($data['paper_marks'] ?? EntranceExam::DEFAULT_PAPER_MARKS),
            // A computer exam opens once its questions are in; a paper one only needs scores.
            'status' => $online ? EntranceExamStatus::Draft : EntranceExamStatus::Open,
            'created_by' => $request->user()->id,
        ]);

        activity('admissions')->performedOn($exam)->log("created the entrance exam “{$exam->title}”");

        return to_route('school.admissions.exams.show', $exam)
            ->with('status', $online ? 'Exam created. Add the questions, then open it to candidates.' : 'Exam created. Add candidates from Admissions, then type their scores here after the exam.');
    }

    public function show(EntranceExam $exam, CurrentSchool $currentSchool): View
    {
        $school = $currentSchool->getOrFail();
        $exam->load('questions')->loadSum('questions', 'marks')->loadCount('questions');

        $sittings = $exam->sittings()
            ->with('applicant.classLevel')
            ->get()
            ->sortBy([
                fn (EntranceExamSitting $a, EntranceExamSitting $b) => ($b->percent() ?? -1) <=> ($a->percent() ?? -1),
                fn (EntranceExamSitting $a, EntranceExamSitting $b) => $a->applicant->registerName() <=> $b->applicant->registerName(),
            ])
            ->values()
            ->each(fn (EntranceExamSitting $sitting) => $sitting->setRelation('exam', $exam));

        $marked = $sittings->filter->hasResult();

        return view('school.admissions.exams.show', [
            'exam' => $exam,
            'sittings' => $sittings,
            'stats' => [
                'candidates' => $sittings->count(),
                'handedIn' => $marked->count(),
                'average' => $marked->isEmpty() ? null : round($marked->avg(fn (EntranceExamSitting $sitting) => $sitting->percent()), 1),
                'passed' => $exam->pass_mark === null ? null : $marked->filter(fn (EntranceExamSitting $sitting) => $exam->passes($sitting->percent()))->count(),
            ],
            'roomLink' => ExamInvite::roomLink($school),
            'invites' => $sittings->mapWithKeys(fn (EntranceExamSitting $sitting) => [$sitting->id => ExamInvite::whatsAppUrl($school, $sitting)]),
            'locked' => $sittings->contains(fn (EntranceExamSitting $sitting) => $sitting->hasStarted()),
            'questions' => QuestionSet::forBuilder($exam->questions),
            'types' => collect(QuestionType::cases())->mapWithKeys(fn (QuestionType $type) => [$type->value => $type->label()])->all(),
            'offerable' => [ApplicantStatus::Submitted, ApplicantStatus::Screening, ApplicantStatus::ExamScheduled],
        ]);
    }

    public function update(Request $request, EntranceExam $exam): RedirectResponse
    {
        $data = $request->validateWithBag('settings', [
            'title' => ['required', 'string', 'max:150'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'duration_minutes' => ['nullable', 'integer', 'between:5,300'],
            'paper_marks' => ['nullable', 'integer', 'between:1,1000'],
            'pass_mark' => ['nullable', 'integer', 'between:1,100'],
            'shuffle_questions' => ['boolean'],
            'show_score' => ['boolean'],
        ]);

        $exam->update($exam->isOnline()
            ? Arr::except($data, ['paper_marks'])
            : [...Arr::except($data, ['duration_minutes', 'shuffle_questions', 'show_score']), 'paper_marks' => $data['paper_marks'] ?? EntranceExam::DEFAULT_PAPER_MARKS]);

        // Paper sittings are marked out of the paper's total.
        if (! $exam->isOnline()) {
            $exam->sittings()->whereNull('score')->update(['max_score' => $exam->totalMarks()]);
        }

        return back()->with('status', 'Settings saved.');
    }

    /**
     * Save every question at once (JSON, from the builder). Locked once a candidate has started.
     */
    public function saveQuestions(Request $request, EntranceExam $exam): JsonResponse
    {
        abort_unless($exam->isOnline(), 404);

        if ($exam->sittings()->whereNotNull('started_at')->exists()) {
            throw ValidationException::withMessages(['questions' => 'Candidates have started this exam, so its questions can no longer change.']);
        }

        $questions = QuestionSet::fromRequest($request);

        DB::transaction(function () use ($exam, $questions): void {
            $exam->questions()->delete();
            $exam->questions()->createMany($questions);
            $exam->sittings()->update(['max_score' => array_sum(array_column($questions, 'marks'))]);
        });

        return response()->json(['saved' => count($questions), 'total_marks' => array_sum(array_column($questions, 'marks'))]);
    }

    /**
     * Open the exam to candidates with a code, close it, or take it back to draft.
     */
    public function status(Request $request, EntranceExam $exam): RedirectResponse
    {
        $status = EntranceExamStatus::from($request->validate(['status' => ['required', Rule::enum(EntranceExamStatus::class)]])['status']);

        if ($status === EntranceExamStatus::Open && $exam->isOnline() && ! $exam->questions()->exists()) {
            return back()->with('status', 'Add at least one question before opening the exam.');
        }

        $exam->update(['status' => $status]);
        activity('admissions')->performedOn($exam)->log("set the entrance exam “{$exam->title}” to {$status->label()}");

        return back()->with('status', match ($status) {
            EntranceExamStatus::Open => "{$exam->title} is open. Candidates can start with their code.",
            EntranceExamStatus::Closed => "{$exam->title} is closed. Anyone already writing can still hand in.",
            EntranceExamStatus::Draft => "{$exam->title} is back to draft. Codes won’t open it until you open it again.",
        });
    }

    /**
     * Type in scores: a paper exam's results, or a correction to a computer mark.
     * A blank box leaves a computer mark alone and takes a typed score off.
     */
    public function scores(Request $request, EntranceExam $exam): RedirectResponse
    {
        $max = $exam->loadSum('questions', 'marks')->totalMarks();
        $data = $request->validateWithBag('scores', [
            'scores' => ['required', 'array'],
            'scores.*' => ['nullable', 'numeric', 'min:0', 'max:'.$max],
        ], ['scores.*.max' => "Scores can’t be more than {$max}.", 'scores.*.numeric' => 'Type each score as a number.']);

        $changed = 0;

        DB::transaction(function () use ($exam, $data, $max, $request, &$changed): void {
            foreach ($exam->sittings()->with('applicant')->whereIn('ulid', array_keys($data['scores']))->get() as $sitting) {
                $typed = $data['scores'][$sitting->ulid];

                if ($typed === null || $typed === '') {
                    if ($sitting->marked_by === EntranceExamSitting::MARKED_BY_STAFF && ! $sitting->hasStarted()) {
                        $sitting->clearResult();
                        $changed++;
                    }

                    continue;
                }

                if ($sitting->score !== null && abs($sitting->score - (float) $typed) < 0.001) {
                    continue;
                }

                $sitting->recordResult((float) $typed, $max, EntranceExamSitting::MARKED_BY_STAFF, $request->user());
                $changed++;
            }
        });

        if ($changed > 0) {
            activity('admissions')->performedOn($exam)->withProperties(['scores' => $changed])->log("entered {$changed} entrance exam ".str('score')->plural($changed)." for “{$exam->title}”");
        }

        return back()->with('status', $changed > 0 ? "{$changed} ".str('score')->plural($changed).' saved.' : 'No scores changed.');
    }

    /**
     * Email every family whose child hasn't started yet, if they gave an email address.
     */
    public function emailCodes(EntranceExam $exam, CurrentSchool $currentSchool): RedirectResponse
    {
        $school = $currentSchool->getOrFail();
        $sent = 0;
        $noEmail = 0;

        foreach ($exam->sittings()->with('applicant')->whereNull('started_at')->whereNull('score')->get() as $sitting) {
            $sitting->setRelation('exam', $exam);
            ExamInvite::email($school, $sitting) ? $sent++ : $noEmail++;
        }

        if ($sent > 0) {
            activity('admissions')->performedOn($exam)->log("emailed {$sent} entrance exam ".str('code')->plural($sent)." for “{$exam->title}”");
        }

        return back()->with('status', collect([
            $sent > 0 ? "Emailed {$sent} ".str('family')->plural($sent).'.' : 'No emails sent.',
            $noEmail > 0 ? "{$noEmail} ".str('family')->plural($noEmail).($noEmail === 1 ? ' has' : ' have').' no email address: send theirs by WhatsApp.' : null,
        ])->filter()->join(' '));
    }

    public function destroy(EntranceExam $exam): RedirectResponse
    {
        if ($exam->sittings()->where(fn (Builder $query) => $query->whereNotNull('started_at')->orWhereNotNull('score'))->exists()) {
            return back()->with('status', 'Candidates have sat this exam, so it can’t be deleted. Close it instead.');
        }

        activity('admissions')->log("deleted the entrance exam “{$exam->title}”");
        $exam->delete();

        return to_route('school.admissions.exams.index')->with('status', 'Exam deleted.');
    }
}
