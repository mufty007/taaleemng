@php
    $editing = $item !== null;
@endphp

<x-layouts.app :title="$editing ? 'Edit banked question' : 'Add to the question bank'">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.question-bank.index') }}" class="hover:text-ink">Question bank</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $editing ? 'Edit question' : 'Add questions' }}</span>
    </div>

    <div
        x-data="quizBuilder({
            questions: @js($questions),
            url: @js($editing ? route('school.question-bank.update', $item) : route('school.question-bank.store')),
            method: @js($editing ? 'PUT' : 'POST'),
            locked: false,
            meta: @js($meta),
        })"
        x-init="questions.length || add('single')"
        class="flex flex-col gap-5"
    >
        <x-page-header kicker="Question bank" :title="$editing ? 'Edit banked question' : 'Add questions'" :description="$editing ? 'Quizzes and exams that already used this question keep their own copy.' : 'File them under a subject, class and topic so teachers can find them later. Questions already in the bank are skipped.'" />

        <x-card class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="flex flex-col gap-1.5">
                <label for="bank-subject" class="text-sm font-semibold">Subject</label>
                <select id="bank-subject" class="field" x-model.number="meta.subject_id">
                    <option value="">No subject</option>
                    @foreach ($subjects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="bank-level" class="text-sm font-semibold">Class</label>
                <select id="bank-level" class="field" x-model.number="meta.class_level_id">
                    <option value="">Any class</option>
                    @foreach ($levels as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="bank-topic" class="text-sm font-semibold">Topic</label>
                <input id="bank-topic" type="text" class="field" maxlength="120" list="bank-topics" placeholder="e.g. Fractions" x-model="meta.topic">
                <datalist id="bank-topics">@foreach ($topics as $topic)<option value="{{ $topic }}"></option>@endforeach</datalist>
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="bank-difficulty" class="text-sm font-semibold">Difficulty</label>
                <select id="bank-difficulty" class="field" x-model="meta.difficulty">
                    <option value="">Not set</option>
                    @foreach ($difficulties as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                </select>
            </div>
        </x-card>

        <x-question-builder :types="$types" :single="$editing" :save-label="$editing ? 'Save question' : 'Add to the bank'" />
    </div>
</x-layouts.app>
