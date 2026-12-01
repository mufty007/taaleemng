@php
    use App\Enums\EntranceExamMode;
@endphp

<x-layouts.app title="Entrance exams · Admissions">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.admissions.index') }}" class="hover:text-ink">Admissions</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">Entrance exams</span>
    </div>

    <x-page-header kicker="Admissions" title="Entrance exams" description="Set an exam on the computer or on paper. Each applicant you book gets a code to open it at home or on the school’s computers.">
        <x-slot:actions>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-exam')">New exam</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($exams->isEmpty())
        <x-card>
            <x-empty-state icon="clipboard-check" title="No entrance exams yet" body="Write the questions once and Ta’aleem marks every candidate. Or keep it on paper and type the scores in afterwards.">
                <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-exam')">New exam</x-button>
            </x-empty-state>
        </x-card>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($exams as $exam)
                @php($average = $averages[$exam->id] ?? null)
                <a href="{{ route('school.admissions.exams.show', $exam) }}" class="group flex flex-col rounded-2xl border border-line bg-white p-5 transition hover:border-brand-200 hover:shadow-card">
                    <div class="flex items-start justify-between gap-3">
                        <span @class(['grid size-11 flex-none place-items-center rounded-xl', 'bg-brand-50 text-brand-600' => $exam->isOnline(), 'bg-gold-50 text-gold' => ! $exam->isOnline()])>
                            <x-dynamic-component :component="'lucide-'.$exam->mode->icon()" class="size-5" aria-hidden="true" />
                        </span>
                        <x-badge :tone="$exam->status->tone()">{{ $exam->status->label() }}</x-badge>
                    </div>
                    <h2 class="m-0 mt-4 text-lg leading-snug font-semibold tracking-[-0.01em] group-hover:text-brand-600">{{ $exam->title }}</h2>
                    <p class="m-0 mt-1 text-sm text-muted">{{ $exam->summary() }}</p>

                    <dl class="m-0 mt-5 grid grid-cols-3 gap-2 border-t border-line pt-4 text-center">
                        <div>
                            <dt class="text-xs text-muted">Candidates</dt>
                            <dd class="m-0 mt-0.5 text-lg font-bold tabular-nums">{{ $exam->sittings_count }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">{{ $exam->isOnline() ? 'Handed in' : 'Marked' }}</dt>
                            <dd class="m-0 mt-0.5 text-lg font-bold tabular-nums">{{ $exam->handed_in_count }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted">Average</dt>
                            <dd class="m-0 mt-0.5 text-lg font-bold tabular-nums">{{ $average === null ? '—' : round($average).'%' }}</dd>
                        </div>
                    </dl>
                </a>
            @endforeach
        </div>
    @endif

    <x-drawer name="new-exam" title="New entrance exam" description="You can change everything except how it is sat later." :show="$errors->exam->isNotEmpty()">
        <form method="POST" action="{{ route('school.admissions.exams.store') }}" class="flex flex-col gap-5" id="new-exam-form" x-data="{ mode: @js(old('mode', EntranceExamMode::Online->value)) }">
            @csrf
            <x-field label="Title" name="title" bag="exam" placeholder="e.g. JSS 1 Common Entrance 2027" required />

            <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
                <legend class="mb-1.5 text-sm font-semibold">How it is sat</legend>
                @foreach ([
                    EntranceExamMode::Online->value => ['On the computer (CBT)', 'Candidates type their code and answer on a computer or phone. Marked as they hand in.'],
                    EntranceExamMode::Paper->value => ['On paper', 'Written at the school. You type each candidate’s score afterwards.'],
                ] as $value => [$label, $hint])
                    <label class="flex cursor-pointer gap-3 rounded-xl border border-line p-4 has-checked:border-brand-600 has-checked:bg-brand-50">
                        <input type="radio" name="mode" value="{{ $value }}" x-model="mode" class="mt-1 size-4 flex-none accent-brand-600">
                        <span>
                            <span class="block text-[15px] font-semibold">{{ $label }}</span>
                            <span class="block text-sm text-muted">{{ $hint }}</span>
                        </span>
                    </label>
                @endforeach
            </fieldset>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div x-show="mode === @js(EntranceExamMode::Online->value)">
                    <x-field label="Time limit (minutes)" name="duration_minutes" type="number" min="5" max="300" bag="exam" placeholder="e.g. 45" hint="Blank for no limit." />
                </div>
                <div x-show="mode === @js(EntranceExamMode::Paper->value)" x-cloak>
                    <x-field label="Marked out of" name="paper_marks" type="number" min="1" max="1000" bag="exam" :value="100" />
                </div>
                <x-field label="Pass mark (%)" name="pass_mark" type="number" min="1" max="100" bag="exam" placeholder="e.g. 50" hint="Optional. Shows who passed." />
            </div>
        </form>
        <x-slot:footer><x-button variant="brand" icon="check" form="new-exam-form">Create exam</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
