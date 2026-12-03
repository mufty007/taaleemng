@php
    use App\Enums\ClassworkStatus;
    $published = $quiz->status === ClassworkStatus::Published;
@endphp

<x-layouts.app :title="$quiz->title">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.classwork.index') }}" class="hover:text-ink">Classwork</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $quiz->title }}</span>
    </div>

    <div x-data="quizBuilder({ questions: @js($questions), url: @js(route('school.classwork.quizzes.questions', $quiz)), locked: @js($locked) })" x-on:question-bank-add.window="append($event.detail)" class="flex flex-col gap-5">
        <x-page-header :kicker="$quiz->classSubject->classArm->displayName().' · '.$quiz->classSubject->subject->name.' · '.$quiz->kind->label()" :title="$quiz->title">
            <x-slot:description><span x-text="questions.length"></span> questions · <span x-text="totalMarks"></span> marks{{ $quiz->duration_minutes ? ' · '.$quiz->duration_minutes.' minutes' : '' }}</x-slot:description>
            <x-slot:actions>
                <x-badge :tone="$published ? 'naija' : 'gold'">{{ $published ? 'Published' : 'Draft' }}</x-badge>
                <x-button variant="secondary" icon="settings-2" type="button" x-on:click="$dispatch('open-drawer', 'quiz-settings')">Settings</x-button>
                <x-button variant="secondary" icon="bar-chart-3" :href="route('school.classwork.quizzes.results', $quiz)">Results</x-button>
                @if ($quiz->questions->isNotEmpty())
                    <form method="POST" action="{{ route('school.classwork.quizzes.bank', $quiz) }}">
                        @csrf
                        <x-button variant="ghost" icon="library-big" title="Copy these questions into the school’s question bank">Save to question bank</x-button>
                    </form>
                @endif
                <form method="POST" action="{{ route('school.classwork.quizzes.publish', $quiz) }}">
                    @csrf
                    <x-button :variant="$published ? 'ghost' : 'brand'" :icon="$published ? 'eye-off' : 'send'">{{ $published ? 'Unpublish' : 'Publish to class' }}</x-button>
                </form>
            </x-slot:actions>
        </x-page-header>

        <x-question-builder :types="$types" bank />
    </div>

    <x-question-bank-picker :subject="$quiz->classSubject->subject_id" :level="$quiz->classSubject->classArm->class_level_id" />

    <x-drawer name="quiz-settings" title="Settings" :show="$errors->settings->isNotEmpty()">
        <form method="POST" action="{{ route('school.classwork.quizzes.update', $quiz) }}" class="flex flex-col gap-4" id="quiz-settings-form">
            @csrf
            @method('PATCH')
            <x-field label="Title" name="title" :value="$quiz->title" bag="settings" required />
            <x-select-field label="Type" name="kind" :options="$kinds" :value="$quiz->kind->value" bag="settings" />
            <div class="flex flex-col gap-1.5">
                <label for="quiz-instructions" class="text-sm font-semibold">Instructions</label>
                <textarea id="quiz-instructions" name="instructions" rows="3" class="field resize-y" placeholder="e.g. Answer all questions. Calculators are not allowed.">{{ old('instructions', $quiz->instructions) }}</textarea>
            </div>
            <x-field label="Time limit (minutes)" name="duration_minutes" type="number" min="1" max="300" :value="$quiz->duration_minutes" bag="settings" />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-field label="Opens" name="opens_at" type="datetime-local" :value="$quiz->opens_at?->format('Y-m-d\TH:i')" bag="settings" />
                <x-field label="Closes" name="closes_at" type="datetime-local" :value="$quiz->closes_at?->format('Y-m-d\TH:i')" bag="settings" />
            </div>
            @foreach (['shuffle_questions' => 'Shuffle the question order for each student', 'show_answers' => 'Show students the correct answers after it closes'] as $field => $label)
                <label class="flex items-center gap-3 text-[15px]">
                    <input type="hidden" name="{{ $field }}" value="0">
                    <input type="checkbox" name="{{ $field }}" value="1" class="size-4 accent-brand-600" @checked(old($field, $quiz->{$field}))> {{ $label }}
                </label>
            @endforeach
        </form>
        <x-slot:footer><x-button variant="brand" form="quiz-settings-form">Save settings</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
