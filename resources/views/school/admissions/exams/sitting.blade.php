@php
    $percent = $sitting->percent();
    $passed = $exam->passes($percent);
    $answers = $sitting->answers ?? [];
@endphp

<x-layouts.app :title="$applicant->fullName().' · '.$exam->title">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.admissions.exams.index') }}" class="hover:text-ink">Entrance exams</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <a href="{{ route('school.admissions.exams.show', $exam) }}" class="hover:text-ink">{{ $exam->title }}</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $applicant->first_name }}</span>
    </div>

    <x-page-header :kicker="$exam->title" :title="$applicant->fullName()" :description="$applicant->application_no.' · applying for '.$applicant->classLevel->name.($sitting->started_at ? ' · started '.$sitting->started_at->format('D j M, g:ia') : '').($sitting->submitted_at ? ', handed in '.$sitting->submitted_at->format('g:ia') : '')">
        <x-slot:actions>
            <x-button variant="secondary" icon="user-round" :href="route('school.admissions.show', $applicant)">Application</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card class="flex flex-wrap items-center gap-x-8 gap-y-3">
        <div>
            <div class="text-sm text-muted">Score</div>
            <div class="text-3xl font-bold tabular-nums">{{ rtrim(rtrim(number_format((float) $sitting->score, 1), '0'), '.') }} <span class="text-xl text-muted">/ {{ $sitting->max_score }}</span></div>
        </div>
        <div>
            <div class="text-sm text-muted">Percentage</div>
            <div class="text-3xl font-bold text-brand-600 tabular-nums">{{ $percent === null ? '—' : rtrim(rtrim(number_format($percent, 1), '0'), '.').'%' }}</div>
        </div>
        @if ($passed !== null)
            <x-badge :tone="$passed ? 'naija' : 'danger'" class="px-3 py-1.5 text-sm">{{ $passed ? 'Passed' : 'Below the pass mark' }} ({{ $exam->pass_mark }}%)</x-badge>
        @endif
        @if ($sitting->marked_by === \App\Models\EntranceExamSitting::MARKED_BY_STAFF)
            <p class="m-0 text-sm text-gold">The score was changed by staff after the computer marked it.</p>
        @endif
    </x-card>

    <div class="flex flex-col gap-3">
        @foreach ($exam->questions as $index => $question)
            @php
                $response = $answers[$question->id] ?? null;
                $correct = $question->type->isCorrect($question->answer, $response);
                $options = collect($question->options ?? [])->pluck('text', 'key');
                $show = fn ($keys) => collect((array) $keys)->map(fn ($key) => $options[$key] ?? $key)->join(', ');
            @endphp
            <div @class(['rounded-2xl border bg-white p-5', 'border-naija/40' => $correct, 'border-danger/40' => ! $correct])>
                <div class="flex items-start gap-3">
                    <span @class(['grid size-8 flex-none place-items-center rounded-lg text-sm font-bold', 'bg-naija-50 text-naija-700' => $correct, 'bg-danger-50 text-danger' => ! $correct])>{{ $index + 1 }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="m-0 font-medium whitespace-pre-line">{{ $question->prompt }}</p>
                        <p class="m-0 mt-2 text-sm"><span class="text-muted">Answered:</span> {{ $response === null || $response === [] ? 'No answer' : $show($response) }}</p>
                        @unless ($correct)
                            <p class="m-0 text-sm"><span class="text-muted">Correct:</span> {{ $question->type === \App\Enums\QuestionType::ShortAnswer ? implode(' / ', $question->answer) : $show($question->answer) }}</p>
                        @endunless
                    </div>
                    <span class="flex-none text-sm font-semibold tabular-nums {{ $correct ? 'text-naija-700' : 'text-muted' }}">{{ $correct ? $question->marks : 0 }}/{{ $question->marks }}</span>
                </div>
            </div>
        @endforeach
    </div>
</x-layouts.app>
