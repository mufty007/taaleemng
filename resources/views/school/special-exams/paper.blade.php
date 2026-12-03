@php
    use App\Enums\PaperMode;

    $status = match (true) {
        ! $paper->isOnline() => ['On paper', 'neutral'],
        $paper->isOpen() => ['Open now', 'naija'],
        $paper->hasClosed() => ['Closed', 'neutral'],
        $paper->opens_at !== null => ['Opens '.$paper->opens_at->format('D j M, g:ia'), 'sky'],
        default => ['Being set', 'gold'],
    };
@endphp

<x-layouts.app :title="$paper->name.' · '.$exam->title">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.special-exams.index') }}" class="hover:text-ink">Special exams</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <a href="{{ route('school.special-exams.show', $exam) }}" class="hover:text-ink">{{ $exam->title }}</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $paper->name }}</span>
    </div>

    <x-page-header :kicker="$exam->title" :title="$paper->name" :description="$paper->isOnline()
        ? 'Candidates sit this paper on a computer, tablet or phone from their portal. It marks itself and the mark, scaled to '.$paper->max_score.', goes into the mark sheet.'
        : 'Marked out of '.$paper->max_score.'. Type the marks on the mark sheet, or switch the paper to the computer below.'">
        <x-slot:actions>
            <x-badge :tone="$status[1]">{{ $status[0] }}</x-badge>
            @if ($paper->isOnline() && $paper->questions->isNotEmpty() && auth()->user()->can('cbt.manage'))
                <form method="POST" action="{{ route('school.special-exams.papers.bank', [$exam, $paper]) }}">
                    @csrf
                    <x-button variant="ghost" icon="library-big">Save to question bank</x-button>
                </form>
            @endif
            <x-button variant="secondary" icon="pencil-line" :href="route('school.special-exams.scores', $exam)">Mark sheet</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($paper->isOnline())
        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <x-report.stat label="Candidates" :value="(string) $stats['candidates']" />
            <x-report.stat label="Started" :value="(string) $stats['started']" tone="sky" />
            <x-report.stat label="Handed in" :value="(string) $stats['handedIn']" tone="naija" />
            <x-report.stat label="Average" :value="$stats['average'] !== null ? $stats['average'].'%' : '—'" tone="gold" />
        </section>
    @endif

    <x-tabs :tabs="array_filter([
        'questions' => $paper->isOnline() ? ['label' => 'Questions', 'count' => $paper->questions->count()] : null,
        'candidates' => $paper->isOnline() ? ['label' => 'Candidates', 'count' => $stats['candidates']] : null,
        'settings' => 'Settings',
    ])" label="Paper">
        @if ($paper->isOnline())
            <x-tab name="questions">
                <div x-data="quizBuilder({ questions: @js($questions), url: @js(route('school.special-exams.papers.questions', [$exam, $paper])), locked: @js($locked) })" @can('cbt.manage') x-on:question-bank-add.window="append($event.detail)" @endcan class="flex flex-col gap-4">
                    <p class="m-0 text-sm text-muted"><span x-text="questions.length"></span> questions · <span x-text="totalMarks"></span> marks, scaled to {{ $paper->max_score }} on the mark sheet.</p>
                    <x-question-builder :types="$types" :bank="auth()->user()->can('cbt.manage')" locked-message="Candidates have started this paper, so the questions are locked." />
                </div>
            </x-tab>

            <x-tab name="candidates">
                <x-card :padding="false">
                    @forelse ($candidates as $candidate)
                        @php($attempt = $attempts->get($candidate->id))
                        <div class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3 last:border-b-0">
                            <x-avatar :person="$candidate->student" class="size-9 rounded-xl text-sm" />
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $candidate->student->registerName() }}</div>
                                <div class="text-sm text-muted">{{ $candidate->classArm?->displayName() ?? '—' }}</div>
                            </div>
                            @if ($attempt?->submitted_at)
                                <span class="text-sm text-muted tabular-nums">{{ rtrim(rtrim(number_format((float) $attempt->score, 1), '0'), '.') }}/{{ $attempt->max_score }}</span>
                                <x-badge tone="naija">{{ $paper->scale((float) $attempt->score, $attempt->max_score) }} / {{ $paper->max_score }}</x-badge>
                            @elseif ($attempt)
                                <x-badge tone="gold">Writing since {{ $attempt->started_at->format('g:ia') }}</x-badge>
                            @else
                                <x-badge>Not started</x-badge>
                            @endif
                            @if ($attempt)
                                <form method="POST" action="{{ route('school.special-exams.papers.reset', [$exam, $paper, $candidate]) }}" data-confirm="{{ $candidate->student->first_name }}’s answers and mark for this paper will be removed, and they can start again." data-confirm-title="Let {{ $candidate->student->first_name }} restart?" data-confirm-action="Let them restart">
                                    @csrf
                                    @method('DELETE')
                                    <x-button variant="ghost" size="sm" icon="rotate-ccw">Restart</x-button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <x-empty-state icon="users" title="No candidates" body="Candidates are the students on roll in the classes chosen when the exam was set." />
                    @endforelse
                </x-card>
            </x-tab>
        @endif

        <x-tab name="settings">
            <x-card class="max-w-2xl">
                <form method="POST" action="{{ route('school.special-exams.papers.update', [$exam, $paper]) }}" class="flex flex-col gap-4" x-data="{ mode: @js(old('mode', $paper->mode->value)) }">
                    @csrf
                    @method('PATCH')
                    <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
                        <legend class="mb-1.5 text-sm font-semibold">How candidates sit it</legend>
                        @foreach ($modes as $value => $label)
                            <label class="flex items-start gap-3 rounded-xl border border-line bg-canvas px-4 py-3 has-checked:border-brand-600 has-checked:bg-brand-50">
                                <input type="radio" name="mode" value="{{ $value }}" class="mt-1 size-4 accent-brand-600" x-model="mode" @disabled($locked && $value === PaperMode::Paper->value)>
                                <span>
                                    <span class="block text-sm font-semibold">{{ $label }}</span>
                                    <span class="block text-sm text-muted">{{ $value === PaperMode::Online->value ? 'Set the questions here. Candidates start it from their portal while it is open, and it marks itself.' : 'Print the paper yourself and type the marks on the mark sheet.' }}</span>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                    <x-field label="Marked out of" name="max_score" type="number" min="10" max="400" :value="$paper->max_score" bag="paper" required hint="The mark that goes on the mark sheet and result slips." />
                    <div class="flex flex-col gap-4" x-show="mode === 'online'" x-cloak>
                        <x-field label="Time limit (minutes)" name="duration_minutes" type="number" min="5" max="300" :value="$paper->duration_minutes" bag="paper" hint="Leave blank for no time limit." />
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-field label="Opens" name="opens_at" type="datetime-local" :value="$paper->opens_at?->format('Y-m-d\TH:i')" bag="paper" hint="Candidates can’t start before this." />
                            <x-field label="Closes" name="closes_at" type="datetime-local" :value="$paper->closes_at?->format('Y-m-d\TH:i')" bag="paper" />
                        </div>
                        <label class="flex items-center gap-3 text-[15px]">
                            <input type="hidden" name="shuffle_questions" value="0">
                            <input type="checkbox" name="shuffle_questions" value="1" class="size-4 accent-brand-600" @checked(old('shuffle_questions', $paper->shuffle_questions))> Shuffle the question order for each candidate
                        </label>
                    </div>
                    <div><x-button variant="brand" icon="check">Save settings</x-button></div>
                </form>
            </x-card>
        </x-tab>
    </x-tabs>

    @if ($paper->isOnline() && auth()->user()->can('cbt.manage'))
        <x-question-bank-picker :subject="$paper->subject_id" />
    @endif
</x-layouts.app>
