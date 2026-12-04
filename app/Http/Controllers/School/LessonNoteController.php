<?php

namespace App\Http\Controllers\School;

use App\Enums\LessonNoteStatus;
use App\Http\Controllers\Controller;
use App\Models\ClassSubject;
use App\Models\LessonNote;
use App\Models\SchemeEntry;
use App\Models\Term;
use App\Models\User;
use App\Support\Classwork\ClassworkAccess;
use App\Support\Tenancy\TenantRule;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Weekly lesson notes: teachers write one per class subject per week (the topic comes from
 * the scheme of work), submit it, and the principal or head teacher approves it or returns
 * it with a comment.
 */
class LessonNoteController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $term = Term::current();
        $reviewer = $user->can('lessons.review');
        $writable = $this->writable($user);

        $notes = fn (): Builder => LessonNote::query()
            ->with(['classSubject.subject', 'classSubject.classArm.level', 'author'])
            ->where('term_id', $term->id ?? 0);

        return view('school.lesson-notes.index', [
            'term' => $term,
            'currentWeek' => $term ? self::weekOf($term) : 1,
            'reviewer' => $reviewer,
            'subjectOptions' => $writable->mapWithKeys(fn (ClassSubject $classSubject) => [$classSubject->id => $classSubject->classArm->displayName().' · '.$classSubject->subject->name])->all(),
            'mine' => $notes()->where('created_by', $user->id)->orderByDesc('week')->latest('id')->get(),
            'toReview' => $reviewer ? $notes()->where('status', LessonNoteStatus::Submitted)->oldest('submitted_at')->get() : collect(),
            'reviewed' => $reviewer ? $notes()->whereIn('status', [LessonNoteStatus::Approved, LessonNoteStatus::Returned])->latest('reviewed_at')->limit(40)->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $term = Term::current() ?? throw ValidationException::withMessages(['class_subject_id' => 'Make a term current before writing lesson notes.'])->errorBag('note');
        $data = $request->validateWithBag('note', [
            'class_subject_id' => ['required', 'integer', TenantRule::exists('class_subjects')],
            'week' => ['required', 'integer', 'between:1,'.SchemeEntry::WEEKS],
            'lesson_date' => ['nullable', 'date'],
        ]);

        $classSubject = ClassSubject::query()->with(['subject', 'classArm'])->findOrFail($data['class_subject_id']);
        abort_unless($this->canWrite($request->user(), $classSubject), 403);

        $existing = LessonNote::query()->where('class_subject_id', $classSubject->id)->where('term_id', $term->id)->where('week', $data['week'])->first();

        if ($existing) {
            return to_route('school.lesson-notes.edit', $existing)->with('status', 'There is already a note for that week. Here it is.');
        }

        $scheme = SchemeEntry::query()
            ->where('subject_id', $classSubject->subject_id)
            ->where('class_level_id', $classSubject->classArm->class_level_id)
            ->where('term_sequence', $term->sequence)
            ->where('week', $data['week'])
            ->first();

        $note = LessonNote::query()->create([
            'class_subject_id' => $classSubject->id,
            'term_id' => $term->id,
            'week' => $data['week'],
            'lesson_date' => $data['lesson_date'] ?? null,
            'topic' => $scheme->topic ?? 'Week '.$data['week'],
            'objectives' => $scheme?->objectives,
            'duration_minutes' => 40,
            'status' => LessonNoteStatus::Draft,
            'created_by' => $request->user()->id,
        ]);

        return to_route('school.lesson-notes.edit', $note)->with('status', $scheme ? 'The topic and objectives come from the scheme of work. Fill in the rest.' : 'Write the note, then submit it for review.');
    }

    public function show(Request $request, LessonNote $note): View
    {
        $this->authorizeView($request->user(), $note);
        $note->load(['classSubject.subject', 'classSubject.classArm.level', 'term.academicSession', 'author', 'reviewer']);

        return view('school.lesson-notes.show', ['note' => $note, 'canReview' => $request->user()->can('lessons.review') && $note->status === LessonNoteStatus::Submitted]);
    }

    public function print(Request $request, LessonNote $note): View
    {
        $this->authorizeView($request->user(), $note);
        $note->load(['classSubject.subject', 'classSubject.classArm.level', 'term.academicSession', 'author', 'reviewer']);

        return view('school.lesson-notes.print', ['note' => $note]);
    }

    public function edit(Request $request, LessonNote $note): View|RedirectResponse
    {
        $this->authorizeAuthor($request->user(), $note);

        if (! $note->status->isEditable()) {
            return to_route('school.lesson-notes.show', $note);
        }

        $note->load(['classSubject.subject', 'classSubject.classArm.level', 'term']);

        return view('school.lesson-notes.edit', ['note' => $note]);
    }

    public function update(Request $request, LessonNote $note): RedirectResponse
    {
        $this->authorizeAuthor($request->user(), $note);
        abort_unless($note->status->isEditable(), 409, 'This note is waiting for review or approved, so it can’t change.');

        $submitting = $request->input('action') === 'submit';
        $data = $request->validate([
            'topic' => ['required', 'string', 'max:200'],
            'sub_topic' => ['nullable', 'string', 'max:200'],
            'lesson_date' => ['nullable', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'between:10,240'],
            ...collect(LessonNote::SECTIONS)->mapWithKeys(fn (string $label, string $key) => [$key => [
                $submitting && in_array($key, ['objectives', 'presentation', 'evaluation'], true) ? 'required' : 'nullable', 'string', 'max:10000',
            ]])->all(),
        ], [
            'objectives.required' => 'Write the objectives before submitting.',
            'presentation.required' => 'Write the presentation (the lesson steps) before submitting.',
            'evaluation.required' => 'Write how you will check what the class learnt before submitting.',
        ]);

        $note->update([...$data, ...($submitting ? ['status' => LessonNoteStatus::Submitted, 'submitted_at' => now()] : [])]);

        if ($submitting) {
            activity('academics')->performedOn($note)->log("submitted the week {$note->week} lesson note “{$note->topic}”");

            return to_route('school.lesson-notes.index')->with('status', "Week {$note->week} note submitted for review.");
        }

        return back()->with('status', 'Draft saved.');
    }

    public function review(Request $request, LessonNote $note): RedirectResponse
    {
        abort_unless($note->status === LessonNoteStatus::Submitted, 409, 'Only notes waiting for review can be reviewed.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'return'])],
            'review_comment' => ['nullable', 'string', 'max:2000', 'required_if:decision,return'],
        ], ['review_comment.required_if' => 'Say what needs to change, so the teacher can fix it.']);

        $approved = $data['decision'] === 'approve';
        $note->update([
            'status' => $approved ? LessonNoteStatus::Approved : LessonNoteStatus::Returned,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_comment' => $data['review_comment'] ?? null,
        ]);

        activity('academics')->performedOn($note)->log(($approved ? 'approved' : 'returned')." the week {$note->week} lesson note “{$note->topic}”");

        return to_route('school.lesson-notes.index', ['tab' => 'review'])->with('status', $approved ? 'Lesson note approved.' : 'Lesson note returned to the teacher with your comment.');
    }

    public function destroy(Request $request, LessonNote $note): RedirectResponse
    {
        $this->authorizeAuthor($request->user(), $note);
        abort_unless($note->status === LessonNoteStatus::Draft, 409, 'Only drafts can be deleted.');

        $note->delete();

        return to_route('school.lesson-notes.index')->with('status', 'Draft deleted.');
    }

    /**
     * Which week of the term today falls in (1 to 13).
     */
    public static function weekOf(Term $term): int
    {
        return max(1, min(SchemeEntry::WEEKS, intdiv((int) $term->starts_on->diffInDays(today(), false), 7) + 1));
    }

    /**
     * The class subjects the user writes notes for: their own, or every one for academic staff.
     *
     * @return Collection<int, ClassSubject>
     */
    private function writable(User $user): Collection
    {
        if (! $user->can('lessons.write')) {
            return collect();
        }

        $own = ClassSubject::query()->with(['subject', 'classArm.level'])->where('teacher_id', $user->staffRecord()->id ?? 0)->get();

        return ($own->isNotEmpty() ? $own : ClassworkAccess::manageable($user))
            ->sortBy(fn (ClassSubject $classSubject) => sprintf('%03d-%s-%s', $classSubject->classArm->level->position, $classSubject->classArm->name, $classSubject->subject->name))
            ->values();
    }

    private function canWrite(User $user, ClassSubject $classSubject): bool
    {
        return $user->can('lessons.write') && ClassworkAccess::canManage($user, $classSubject);
    }

    private function authorizeAuthor(User $user, LessonNote $note): void
    {
        abort_unless($note->created_by === $user->id || ($user->can('academics.manage') && $user->can('lessons.write')), 403);
    }

    private function authorizeView(User $user, LessonNote $note): void
    {
        abort_unless($note->created_by === $user->id || $user->can('lessons.review'), 403);
    }
}
