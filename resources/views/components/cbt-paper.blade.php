{{--
    The exam-taking form for a computer-based test: answers autosave, a countdown hands it in
    when time is up. Used for classwork quizzes and computer-based special exam papers.
--}}
@props(['questions', 'answers' => [], 'answerUrl', 'submitUrl', 'deadline' => null])

<form method="POST" action="{{ $submitUrl }}" x-ref="form" class="flex flex-col gap-4"
    x-data="quizTaker({ answers: @js((object) $answers), url: @js($answerUrl), deadline: @js($deadline?->toIso8601String()) })"
    data-confirm="You can’t change your answers afterwards."
    data-confirm-title="Hand in now?"
    data-confirm-action="Hand in"
    data-confirm-tone="brand">
    @csrf
    <div class="sticky top-[72px] z-10 flex flex-wrap items-center gap-3 rounded-2xl border border-line bg-white/95 px-5 py-3 shadow-card backdrop-blur">
        <span class="text-sm text-muted"><span x-text="answered"></span> of {{ $questions->count() }} answered</span>
        <span class="text-xs text-muted" x-text="status"></span>
        <span x-show="remaining !== null" class="ml-auto flex items-center gap-1.5 font-mono text-lg font-bold" :class="remaining < 120 ? 'text-danger' : ''"><x-lucide-timer class="size-5" aria-hidden="true" /><span x-text="clock"></span></span>
    </div>

    @foreach ($questions as $index => $question)
        <fieldset class="m-0 rounded-2xl border border-line bg-white p-5">
            <legend class="sr-only">Question {{ $index + 1 }}</legend>
            <div class="flex gap-3">
                <span class="grid size-8 flex-none place-items-center rounded-lg bg-brand-50 text-sm font-bold text-brand-600">{{ $index + 1 }}</span>
                <div class="min-w-0 flex-1">
                    <p class="m-0 text-[16px] font-medium whitespace-pre-line">{{ $question->prompt }}</p>
                    <span class="text-xs text-muted">{{ $question->marks }} {{ str('mark')->plural($question->marks) }}</span>
                    <div class="mt-3 flex flex-col gap-2">
                        @if ($question->type === \App\Enums\QuestionType::ShortAnswer)
                            <input type="text" name="answers[{{ $question->id }}]" class="field" placeholder="Your answer" x-model="answers[{{ $question->id }}]" x-on:input="changed()" autocomplete="off">
                        @else
                            @foreach ($question->options ?? [] as $option)
                                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-line px-4 py-3 text-[15px] has-checked:border-brand-600 has-checked:bg-brand-50">
                                    @if ($question->type === \App\Enums\QuestionType::MultipleChoice)
                                        <input type="checkbox" name="answers[{{ $question->id }}][]" value="{{ $option['key'] }}" class="size-4 accent-brand-600" x-model="answers[{{ $question->id }}]" x-init="answers[{{ $question->id }}] ??= []" x-on:change="changed()">
                                    @else
                                        <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option['key'] }}" class="size-4 accent-brand-600" x-model="answers[{{ $question->id }}]" x-on:change="changed()">
                                    @endif
                                    <span class="font-semibold text-muted">{{ $question->type === \App\Enums\QuestionType::TrueFalse ? '' : $option['key'].'.' }}</span> {{ $option['text'] }}
                                </label>
                            @endforeach
                        @endif
                    </div>
                </div>
            </div>
        </fieldset>
    @endforeach

    <x-button variant="brand" size="lg" icon="send" class="self-start">Hand in</x-button>
</form>
