@php
    use App\Enums\QuestionType;
    $taking = $sitting->hasStarted() && ! $sitting->isHandedIn();
    $total = $questions->count();
@endphp

<x-layouts.school-public :title="$exam->title" :school="$school" :width="$taking ? 'max-w-6xl' : 'max-w-3xl'">
    @if (session('status'))
        <div class="mx-auto mb-5 max-w-xl rounded-2xl bg-gold-50 px-5 py-3 text-[15px] font-medium text-gold" role="status">{{ session('status') }}</div>
    @endif

    @if (! $sitting->hasStarted())
        {{-- Check it is the right child before the clock starts. --}}
        <div class="mx-auto flex max-w-xl flex-col gap-5 pt-2 sm:pt-6">
            <div class="flex flex-col gap-6 rounded-3xl border border-line bg-white p-6 shadow-card sm:p-8">
                <div class="flex flex-col items-center gap-2 text-center">
                    <div class="kicker">Is this you?</div>
                    <h1 class="m-0 text-[30px] leading-tight font-bold tracking-[-0.03em]">{{ $applicant->fullName() }}</h1>
                    <p class="m-0 text-[15px] text-muted">Applying for {{ $applicant->classLevel->name }} · <span class="font-mono">{{ $applicant->application_no }}</span></p>
                </div>

                <div class="rounded-2xl bg-canvas p-5">
                    <div class="text-sm text-muted">Your exam</div>
                    <div class="mt-0.5 text-lg font-semibold">{{ $exam->title }}</div>
                    <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-xl bg-white px-2 py-3">
                            <div class="text-xl font-bold tabular-nums">{{ $total }}</div>
                            <div class="text-xs text-muted">{{ str('question')->plural($total) }}</div>
                        </div>
                        <div class="rounded-xl bg-white px-2 py-3">
                            <div class="text-xl font-bold tabular-nums">{{ $exam->totalMarks() }}</div>
                            <div class="text-xs text-muted">marks</div>
                        </div>
                        <div class="rounded-xl bg-white px-2 py-3">
                            <div class="text-xl font-bold tabular-nums">{{ $exam->duration_minutes ?: '—' }}</div>
                            <div class="text-xs text-muted">{{ $exam->duration_minutes ? 'minutes' : 'no time limit' }}</div>
                        </div>
                    </div>
                </div>

                @if ($exam->instructions)
                    <p class="m-0 text-[15px] whitespace-pre-line">{{ $exam->instructions }}</p>
                @endif

                <ul class="m-0 flex list-none flex-col gap-2.5 p-0 text-[15px] text-muted">
                    <li class="flex gap-2.5"><x-lucide-circle-check class="mt-0.5 size-5 flex-none text-naija" aria-hidden="true" /> Answer every question. You can change an answer until you hand in.</li>
                    <li class="flex gap-2.5"><x-lucide-cloud-upload class="mt-0.5 size-5 flex-none text-brand-600" aria-hidden="true" /> Answers save as you go, so a dropped connection won’t lose them.</li>
                    @if ($exam->duration_minutes)
                        <li class="flex gap-2.5"><x-lucide-timer class="mt-0.5 size-5 flex-none text-gold" aria-hidden="true" /> The clock starts when you press Start. When time is up, it hands itself in.</li>
                    @endif
                    <li class="flex gap-2.5"><x-lucide-lock class="mt-0.5 size-5 flex-none text-muted" aria-hidden="true" /> You can sit it once. After you hand in, it is final.</li>
                </ul>

                @if ($exam->acceptsCandidates())
                    <form method="POST" action="{{ route('exam.start') }}">
                        @csrf
                        <x-button variant="brand" size="lg" icon="play" class="w-full">Start the exam</x-button>
                    </form>
                @else
                    <p class="m-0 rounded-2xl bg-gold-50 px-5 py-3 text-center text-[15px] font-medium text-gold">This exam isn’t open right now. Please ask the school.</p>
                @endif
            </div>

            <form method="POST" action="{{ route('exam.leave') }}" class="text-center">
                @csrf
                <button type="submit" class="text-sm font-semibold text-brand-600 hover:text-ink">Not {{ $applicant->first_name }}? Use a different code</button>
            </form>
        </div>
    @elseif ($taking)
        <form method="POST" action="{{ route('exam.submit') }}" x-ref="form"
            x-data="quizTaker({ answers: @js((object) ($sitting->answers ?? [])), url: @js(route('exam.answer')), deadline: @js($deadline?->toIso8601String()) })"
            data-confirm="You can’t change your answers after this."
            data-confirm-title="Hand in your exam?"
            data-confirm-action="Hand in"
            data-confirm-tone="brand"
            class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
            @csrf

            <div class="flex min-w-0 flex-col gap-4">
                {{-- Phones and tablets: the clock and progress stay in view; the question map opens from here. --}}
                <div class="sticky top-2 z-20 rounded-2xl border border-line bg-white/95 px-4 py-3 shadow-card backdrop-blur lg:hidden" x-data="{ map: false }">
                    <div class="flex items-center gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold">{{ $applicant->fullName() }}</div>
                            <div class="text-xs text-muted"><span x-text="answered"></span> of {{ $total }} answered · <span x-text="status || 'Saves as you go'"></span></div>
                        </div>
                        <span x-show="remaining !== null" class="flex items-center gap-1.5 rounded-xl px-2.5 py-1.5 font-mono text-lg font-bold tabular-nums" :class="remaining < 300 ? 'bg-danger-50 text-danger' : 'bg-canvas'"><x-lucide-timer class="size-5" aria-hidden="true" /><span x-text="clock"></span></span>
                        <button type="button" class="grid size-10 place-items-center rounded-xl border border-line text-muted" x-on:click="map = ! map" :aria-expanded="map.toString()" aria-label="Question map"><x-lucide-layout-grid class="size-5" aria-hidden="true" /></button>
                    </div>
                    <div class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-chip"><div class="h-full rounded-full bg-brand-600 transition-all" :style="{ width: (answered / {{ max($total, 1) }} * 100) + '%' }"></div></div>
                    <div x-show="map" x-collapse x-cloak class="pt-3">
                        <div class="grid grid-cols-8 gap-1.5 sm:grid-cols-10">
                            @foreach ($questions as $index => $question)
                                <a href="#q-{{ $index + 1 }}" x-on:click="map = false" class="grid h-9 place-items-center rounded-lg border text-sm font-semibold tabular-nums" :class="isAnswered({{ $question->id }}) ? 'border-brand-600 bg-brand-600 text-white' : 'border-line text-muted'">{{ $index + 1 }}</a>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="hidden flex-col gap-1 lg:flex">
                    <div class="kicker">{{ $exam->title }}</div>
                    <h1 class="m-0 text-[26px] leading-tight font-bold tracking-[-0.03em]">{{ $applicant->fullName() }}</h1>
                </div>

                @foreach ($questions as $index => $question)
                    <fieldset id="q-{{ $index + 1 }}" class="m-0 scroll-mt-32 rounded-2xl border border-line bg-white p-5 sm:p-6 lg:scroll-mt-6">
                        <legend class="sr-only">Question {{ $index + 1 }}</legend>
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-sm font-semibold text-muted">Question {{ $index + 1 }} of {{ $total }}</span>
                            <span class="flex-none rounded-full bg-chip px-2.5 py-1 text-xs font-semibold text-muted">{{ $question->marks }} {{ str('mark')->plural($question->marks) }}</span>
                        </div>
                        <p class="m-0 mt-2 text-[17px] leading-relaxed font-medium whitespace-pre-line">{{ $question->prompt }}</p>
                        <div class="mt-4 flex flex-col gap-2">
                            @if ($question->type === QuestionType::ShortAnswer)
                                <input type="text" name="answers[{{ $question->id }}]" class="field text-[16px]" placeholder="Type your answer" x-model="answers[{{ $question->id }}]" x-on:input="changed()" autocomplete="off" aria-label="Your answer to question {{ $index + 1 }}">
                            @else
                                @if ($question->type === QuestionType::MultipleChoice)
                                    <p class="m-0 text-xs font-semibold text-muted">Tick every correct answer.</p>
                                @endif
                                @foreach ($question->options ?? [] as $option)
                                    <label class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border border-line px-4 py-3 text-[16px] transition hover:border-brand-200 has-checked:border-brand-600 has-checked:bg-brand-50">
                                        @if ($question->type === QuestionType::MultipleChoice)
                                            <input type="checkbox" name="answers[{{ $question->id }}][]" value="{{ $option['key'] }}" class="size-5 flex-none accent-brand-600" x-model="answers[{{ $question->id }}]" x-init="answers[{{ $question->id }}] ??= []" x-on:change="changed()">
                                        @else
                                            <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option['key'] }}" class="size-5 flex-none accent-brand-600" x-model="answers[{{ $question->id }}]" x-on:change="changed()">
                                        @endif
                                        @unless ($question->type === QuestionType::TrueFalse)
                                            <span class="font-semibold text-muted">{{ $option['key'] }}.</span>
                                        @endunless
                                        <span>{{ $option['text'] }}</span>
                                    </label>
                                @endforeach
                            @endif
                        </div>
                    </fieldset>
                @endforeach

                <div class="flex flex-col items-center gap-2 rounded-2xl border border-dashed border-line bg-white px-5 py-6 text-center lg:hidden">
                    <p class="m-0 text-[15px] text-muted">You have answered <span class="font-semibold text-ink" x-text="answered"></span> of {{ $total }}.</p>
                    <x-button variant="brand" size="lg" icon="send" class="w-full">Hand in</x-button>
                </div>
            </div>

            {{-- Desktop: the clock, progress and a map of every question, beside the paper. --}}
            <aside class="sticky top-6 hidden flex-col gap-4 rounded-2xl border border-line bg-white p-5 shadow-card lg:flex" aria-label="Exam progress">
                <div class="flex flex-col items-center gap-1 rounded-xl py-3" :class="remaining !== null && remaining < 300 ? 'bg-danger-50 text-danger' : 'bg-canvas'">
                    <template x-if="remaining !== null">
                        <div class="flex flex-col items-center">
                            <span class="text-xs font-semibold tracking-[0.12em] uppercase opacity-70">Time left</span>
                            <span class="font-mono text-4xl font-bold tabular-nums" x-text="clock"></span>
                        </div>
                    </template>
                    <template x-if="remaining === null">
                        <span class="py-2 text-sm font-semibold text-muted">No time limit</span>
                    </template>
                </div>

                <div>
                    <div class="flex items-baseline justify-between text-sm">
                        <span class="font-semibold">Answered</span>
                        <span class="text-muted"><span class="font-semibold text-ink" x-text="answered"></span> / {{ $total }}</span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-chip"><div class="h-full rounded-full bg-brand-600 transition-all" :style="{ width: (answered / {{ max($total, 1) }} * 100) + '%' }"></div></div>
                </div>

                <div class="grid grid-cols-5 gap-1.5" aria-label="Questions">
                    @foreach ($questions as $index => $question)
                        <a href="#q-{{ $index + 1 }}" class="grid h-9 place-items-center rounded-lg border text-sm font-semibold tabular-nums transition" :class="isAnswered({{ $question->id }}) ? 'border-brand-600 bg-brand-600 text-white' : 'border-line text-muted hover:border-ink hover:text-ink'" :aria-label="'Question {{ $index + 1 }}' + (isAnswered({{ $question->id }}) ? ', answered' : ', not answered')">{{ $index + 1 }}</a>
                    @endforeach
                </div>

                <x-button variant="brand" size="lg" icon="send" class="w-full">Hand in</x-button>
                <p class="m-0 text-center text-xs text-muted" x-text="status || 'Answers save as you go'"></p>
            </aside>
        </form>
        <x-confirm-dialog />
    @else
        {{-- Handed in. On the school's computers, the next candidate starts from here. --}}
        <div class="mx-auto flex max-w-xl flex-col items-center gap-6 rounded-3xl border border-line bg-white px-6 py-10 text-center shadow-card sm:px-10">
            <span class="grid size-16 place-items-center rounded-full bg-naija-50 text-naija-700"><x-lucide-circle-check-big class="size-8" aria-hidden="true" /></span>
            <div class="flex flex-col gap-2">
                <h1 class="m-0 text-[28px] leading-tight font-bold tracking-[-0.03em]">Handed in. Well done, {{ $applicant->first_name }}!</h1>
                <p class="m-0 text-[15px] text-muted">{{ $exam->title }} · {{ $sitting->submitted_at->format('l j F, g:ia') }}</p>
            </div>

            @if ($exam->show_score && $sitting->hasResult())
                <div class="rounded-2xl bg-canvas px-8 py-4">
                    <div class="text-xs font-semibold tracking-[0.12em] text-muted uppercase">Your score</div>
                    <div class="mt-1 text-4xl font-bold text-brand-600 tabular-nums">{{ rtrim(rtrim(number_format((float) $sitting->percent(), 1), '0'), '.') }}%</div>
                    <div class="text-sm text-muted">{{ rtrim(rtrim(number_format((float) $sitting->score, 1), '0'), '.') }} of {{ $sitting->max_score }} marks</div>
                </div>
            @endif

            <p class="m-0 max-w-md text-[15px] text-muted">{{ $school->name }} will contact {{ $applicant->guardianName() }} about the result and the next steps.</p>

            <form method="POST" action="{{ route('exam.leave') }}" class="w-full max-w-xs">
                @csrf
                <x-button variant="secondary" size="lg" icon="user-round-plus" class="w-full">Next candidate</x-button>
            </form>
        </div>
    @endif
</x-layouts.school-public>
