{{--
    "Add from question bank" drawer. Open with $dispatch('open-drawer', 'question-bank').
    Ticked questions go to the question builder on the page through a `question-bank-add` event,
    so put x-on:question-bank-add.window="append($event.detail)" on the builder.
--}}
@props(['subject' => null, 'level' => null])

@php
    $subjects = \App\Models\Subject::query()->orderBy('name')->pluck('name', 'id');
    $levels = \App\Models\ClassLevel::query()->orderBy('position')->pluck('name', 'id');
    $types = collect(\App\Enums\QuestionType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()]);
@endphp

<x-drawer name="question-bank" title="Add from question bank" description="Tick the questions you want. They are copied into this paper, so editing them here won’t change the bank." width="sm:max-w-2xl">
    <div x-data="questionBankPicker({ url: @js(route('school.question-bank.search')), subject: @js($subject), level: @js($level) })" x-on:question-bank-confirm.window="add()" class="flex flex-col gap-4">
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <select class="field py-2" x-model="filters.subject" x-on:change="changed('subject')" aria-label="Subject">
                <option value="">All subjects</option>
                @foreach ($subjects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <select class="field py-2" x-model="filters.level" x-on:change="changed('level')" aria-label="Class">
                <option value="">All classes</option>
                @foreach ($levels as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <select class="field py-2" x-model="filters.topic" x-on:change="changed('topic')" aria-label="Topic">
                <option value="">All topics</option>
                <template x-for="topic in topics" :key="topic"><option :value="topic" x-text="topic"></option></template>
            </select>
            <select class="field py-2" x-model="filters.type" x-on:change="changed('type')" aria-label="Question type">
                <option value="">All question types</option>
                @foreach ($types as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
            <input type="search" class="field py-2 sm:col-span-2" placeholder="Search the question text…" x-model="filters.q" x-on:input="changed('q')" aria-label="Search questions">
        </div>

        <div x-show="error" x-cloak class="rounded-2xl bg-danger-50 px-4 py-3 text-sm font-medium text-danger" role="alert" x-text="error"></div>

        <div class="flex items-center justify-between gap-3 text-sm text-muted">
            <label class="flex items-center gap-2" x-show="items.length">
                <input type="checkbox" class="size-4 accent-brand-600" :checked="allPicked" x-on:change="toggleAll()"> Tick all <span x-text="items.length"></span>
            </label>
            <span x-show="loading">Loading…</span>
        </div>

        <div class="flex flex-col gap-2">
            <template x-for="item in items" :key="item.id">
                <label class="flex cursor-pointer gap-3 rounded-2xl border border-line bg-white p-4 has-checked:border-brand-600 has-checked:bg-brand-50">
                    <input type="checkbox" class="mt-1 size-4 flex-none accent-brand-600" :checked="picked.includes(item.id)" x-on:change="toggle(item.id)">
                    <span class="min-w-0 flex-1">
                        <span class="block text-[15px] font-medium whitespace-pre-line" x-text="item.question.prompt"></span>
                        <span class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted">
                            <span x-text="item.label || 'Not filed'"></span>
                            <span x-text="item.question.marks + (item.question.marks === 1 ? ' mark' : ' marks')"></span>
                            <span x-show="item.difficulty" x-text="item.difficulty"></span>
                        </span>
                        <template x-if="item.question.options.length && item.question.type !== 'true_false'">
                            <span class="mt-2 flex flex-wrap gap-1.5">
                                <template x-for="option in item.question.options" :key="option.key">
                                    <span class="rounded-lg px-2 py-0.5 text-xs" :class="item.question.answer.includes(option.key) ? 'bg-naija-50 font-semibold text-naija-700' : 'bg-chip text-muted'" x-text="option.key + '. ' + option.text"></span>
                                </template>
                            </span>
                        </template>
                    </span>
                </label>
            </template>
            <div x-show="loaded && ! loading && ! items.length" class="rounded-2xl border border-dashed border-line px-6 py-10 text-center text-sm text-muted">
                No banked questions match. Bank questions from <a href="{{ route('school.question-bank.index') }}" class="font-semibold text-brand-600 hover:text-ink">the question bank</a>, or with “Save to question bank” on a quiz.
            </div>
        </div>
    </div>

    <x-slot:footer>
        <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('question-bank-confirm')">Add ticked questions</x-button>
    </x-slot:footer>
</x-drawer>
