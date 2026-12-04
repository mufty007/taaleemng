<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\ClassLevel;
use App\Models\ClassSubject;
use App\Models\SchemeEntry;
use App\Models\Subject;
use App\Models\Term;
use App\Support\Tenancy\TenantRule;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Schemes of work: for each subject and class, the topic of every week of each term.
 * Academic staff set them; teachers read them, and a new lesson note starts from that
 * week's topic.
 */
class SchemeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $own = ClassSubject::query()->with('classArm')->where('teacher_id', $user->staffRecord()->id ?? 0)->first();

        $subjectId = $request->integer('subject') ?: ($own->subject_id ?? Subject::query()->orderBy('name')->value('id'));
        $levelId = $request->integer('level') ?: ($own?->classArm->class_level_id ?? ClassLevel::query()->orderBy('position')->value('id'));
        $termSequence = $request->integer('term') ?: (Term::current()->sequence ?? 1);

        $entries = SchemeEntry::query()
            ->where('subject_id', $subjectId)
            ->where('class_level_id', $levelId)
            ->where('term_sequence', $termSequence)
            ->get()
            ->keyBy('week');

        return view('school.schemes.index', [
            'subjects' => Subject::query()->orderBy('name')->pluck('name', 'id')->all(),
            'levels' => ClassLevel::query()->orderBy('position')->pluck('name', 'id')->all(),
            'subjectId' => $subjectId,
            'levelId' => $levelId,
            'termSequence' => min(3, max(1, $termSequence)),
            'entries' => $entries,
            'canEdit' => $user->can('lessons.review') || $user->can('academics.manage'),
            'coverage' => SchemeEntry::query()->selectRaw('subject_id, class_level_id, term_sequence, count(*) as weeks')->groupBy('subject_id', 'class_level_id', 'term_sequence')->get(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('lessons.review') || $request->user()->can('academics.manage'), 403);

        $data = $request->validate([
            'subject_id' => ['required', 'integer', TenantRule::exists('subjects')],
            'class_level_id' => ['required', 'integer', TenantRule::exists('class_levels')],
            'term_sequence' => ['required', 'integer', 'between:1,3'],
            'weeks' => ['required', 'array'],
            'weeks.*.topic' => ['nullable', 'string', 'max:200'],
            'weeks.*.objectives' => ['nullable', 'string', 'max:2000'],
        ]);

        $keys = ['subject_id' => $data['subject_id'], 'class_level_id' => $data['class_level_id'], 'term_sequence' => $data['term_sequence']];

        DB::transaction(function () use ($data, $keys): void {
            foreach (range(1, SchemeEntry::WEEKS) as $week) {
                $row = $data['weeks'][$week] ?? [];
                $topic = trim((string) ($row['topic'] ?? ''));

                if ($topic === '') {
                    SchemeEntry::query()->where($keys)->where('week', $week)->delete();

                    continue;
                }

                SchemeEntry::query()->updateOrCreate([...$keys, 'week' => $week], [
                    'topic' => $topic,
                    'objectives' => filled($row['objectives'] ?? null) ? trim((string) $row['objectives']) : null,
                ]);
            }
        });

        activity('academics')->log('updated a scheme of work');

        return back()->with('status', 'Scheme of work saved.');
    }
}
