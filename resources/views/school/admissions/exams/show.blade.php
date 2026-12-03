@php
    use App\Enums\EntranceExamStatus;
    $max = $exam->totalMarks();
    $tabs = ['candidates' => ['label' => 'Candidates', 'count' => $stats['candidates']], 'questions' => ['label' => 'Questions', 'count' => $exam->questions_count]];
@endphp

<x-layouts.app :title="$exam->title.' · Entrance exams'">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.admissions.index') }}" class="hover:text-ink">Admissions</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <a href="{{ route('school.admissions.exams.index') }}" class="hover:text-ink">Entrance exams</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="truncate text-ink">{{ $exam->title }}</span>
    </div>

    <x-page-header :kicker="'Entrance exam · '.$exam->mode->shortLabel()" :title="$exam->title" :description="$exam->summary()">
        <x-slot:actions>
            <x-badge :tone="$exam->status->tone()" class="px-3 py-1.5 text-sm" :title="$exam->status->hint()">{{ $exam->status->label() }}</x-badge>
            <x-button variant="secondary" icon="settings-2" type="button" x-data x-on:click="$dispatch('open-drawer', 'exam-settings')">Settings</x-button>
            <form method="POST" action="{{ route('school.admissions.exams.status', $exam) }}">
                @csrf
                @if ($exam->status === EntranceExamStatus::Open)
                    <input type="hidden" name="status" value="{{ EntranceExamStatus::Closed->value }}">
                    <x-button variant="secondary" icon="lock">Close exam</x-button>
                @else
                    <input type="hidden" name="status" value="{{ EntranceExamStatus::Open->value }}">
                    <x-button variant="brand" icon="lock-open">{{ $exam->status === EntranceExamStatus::Closed ? 'Reopen' : 'Open to candidates' }}</x-button>
                @endif
            </form>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <x-stat-card label="Candidates" :value="number_format($stats['candidates'])" hint="Booked with a code" icon="users" />
        <x-stat-card :label="$exam->isOnline() ? 'Handed in' : 'Marked'" :value="number_format($stats['handedIn'])" :hint="($stats['candidates'] - $stats['handedIn']).' still to go'" icon="clipboard-check" tone="sky" />
        <x-stat-card label="Average" :value="$stats['average'] === null ? '—' : $stats['average'].'%'" :hint="'Out of '.$max.' marks'" icon="chart-no-axes-column" tone="gold" />
        <x-stat-card label="Passed" :value="$stats['passed'] === null ? '—' : number_format($stats['passed'])" :hint="$exam->pass_mark ? 'Pass mark '.$exam->pass_mark.'%' : 'No pass mark set'" icon="award" tone="naija" />
    </div>

    @if ($exam->isOnline())
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-2xl border border-line bg-white px-5 py-3.5 text-[15px]" x-data="{ copied: false }">
            <span class="grid size-9 flex-none place-items-center rounded-xl bg-brand-50 text-brand-600"><x-lucide-door-open class="size-5" aria-hidden="true" /></span>
            <div class="min-w-0 flex-1">
                <div class="text-sm text-muted">Exam room. Candidates open this and type their code, at home or on the school’s computers.</div>
                <a href="{{ $roomLink }}" target="_blank" rel="noopener" class="block truncate font-mono text-sm font-semibold text-ink hover:text-brand-600">{{ $roomLink }}</a>
            </div>
            <button type="button" class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-sm font-semibold text-brand-600 hover:bg-brand-50" x-on:click="navigator.clipboard.writeText(@js($roomLink)); copied = true; setTimeout(() => copied = false, 2000)">
                <x-lucide-copy class="size-4" aria-hidden="true" /> <span x-text="copied ? 'Copied' : 'Copy link'">Copy link</span>
            </button>
        </div>
    @endif

    @if ($exam->isOnline())
        <x-tabs :tabs="$tabs" :default="$exam->questions_count === 0 ? 'questions' : 'candidates'" label="Exam">
            <x-tab name="candidates">
                @include('school.admissions.exams._candidates')
            </x-tab>
            <x-tab name="questions">
                <div x-data="quizBuilder({ questions: @js($questions), url: @js(route('school.admissions.exams.questions', $exam)), locked: @js($locked) })" @can('cbt.manage') x-on:question-bank-add.window="append($event.detail)" @endcan class="flex flex-col gap-5">
                    <div class="flex flex-wrap items-center gap-2 text-sm text-muted">
                        <span><span class="font-semibold text-ink" x-text="questions.length"></span> questions</span> ·
                        <span><span class="font-semibold text-ink" x-text="totalMarks"></span> marks</span>
                        @if ($exam->status === EntranceExamStatus::Draft)
                            <span class="ml-auto">Save the questions, then <span class="font-semibold text-ink">Open to candidates</span>.</span>
                        @endif
                    </div>
                    <x-question-builder :types="$types" :bank="auth()->user()->can('cbt.manage')" locked-message="Candidates have started this exam, so the questions are locked." />
                </div>
            </x-tab>
        </x-tabs>
    @else
        <div class="flex flex-col gap-5">
            @include('school.admissions.exams._candidates')
        </div>
    @endif

    <x-drawer name="exam-settings" title="Settings" :show="$errors->settings->isNotEmpty()">
        <form method="POST" action="{{ route('school.admissions.exams.update', $exam) }}" class="flex flex-col gap-4" id="exam-settings-form">
            @csrf
            @method('PATCH')
            <x-field label="Title" name="title" :value="$exam->title" bag="settings" required />
            <div class="flex flex-col gap-1.5">
                <label for="exam-instructions" class="text-sm font-semibold">Instructions for candidates</label>
                <textarea id="exam-instructions" name="instructions" rows="3" class="field resize-y" placeholder="e.g. Answer every question. You may use rough paper but not a calculator.">{{ old('instructions', $exam->instructions) }}</textarea>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @if ($exam->isOnline())
                    <x-field label="Time limit (minutes)" name="duration_minutes" type="number" min="5" max="300" :value="$exam->duration_minutes" bag="settings" hint="Blank for no limit." />
                @else
                    <x-field label="Marked out of" name="paper_marks" type="number" min="1" max="1000" :value="$exam->paper_marks" bag="settings" />
                @endif
                <x-field label="Pass mark (%)" name="pass_mark" type="number" min="1" max="100" :value="$exam->pass_mark" bag="settings" />
            </div>
            @if ($exam->isOnline())
                @foreach (['shuffle_questions' => 'Shuffle the question order for each candidate', 'show_score' => 'Show candidates their score when they hand in'] as $field => $label)
                    <label class="flex items-center gap-3 text-[15px]">
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input type="checkbox" name="{{ $field }}" value="1" class="size-4 accent-brand-600" @checked(old($field, $exam->{$field}))> {{ $label }}
                    </label>
                @endforeach
            @endif
        </form>
        <div class="mt-8 border-t border-line pt-5">
            <h3 class="m-0 text-sm font-semibold">Delete this exam</h3>
            <p class="m-0 mt-1 text-sm text-muted">Only while no one has sat it. Booked candidates’ codes stop working.</p>
            <form method="POST" action="{{ route('school.admissions.exams.destroy', $exam) }}" class="mt-3" data-confirm="{{ $exam->title }} and its questions are deleted." data-confirm-title="Delete this exam?" data-confirm-action="Delete">
                @csrf
                @method('DELETE')
                <x-button size="sm" variant="danger" icon="trash-2">Delete exam</x-button>
            </form>
        </div>
        <x-slot:footer><x-button variant="brand" form="exam-settings-form">Save settings</x-button></x-slot:footer>
    </x-drawer>
    @if ($exam->isOnline() && auth()->user()->can('cbt.manage'))
        <x-question-bank-picker />
    @endif
</x-layouts.app>
