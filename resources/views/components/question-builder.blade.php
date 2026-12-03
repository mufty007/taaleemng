{{--
    The question list editor. Lives inside x-data="quizBuilder({ questions, url, locked })",
    which saves the whole list at once. Used for classwork quizzes, entrance exams, special
    exam papers and the question bank.
    `bank` adds a "From question bank" button (put <x-question-bank-picker> on the page);
    `single` edits one question only (no adding, moving or deleting).
--}}
@props(['types', 'lockedMessage' => 'Students have started this, so the questions are locked.', 'bank' => false, 'single' => false, 'saveLabel' => 'Save questions'])

<div x-show="locked" x-cloak class="rounded-2xl border border-gold-200 bg-gold-50 px-5 py-3 text-[15px] text-gold">{{ $lockedMessage }}</div>
<div x-show="error" x-cloak class="rounded-2xl bg-danger-50 px-5 py-3 text-[15px] font-medium text-danger" role="alert" x-text="error"></div>

<template x-for="(question, index) in questions" :key="index">
    <div class="rounded-2xl border border-line bg-white p-5" :data-question="index">
        <div class="flex flex-wrap items-center gap-2">
            <span class="grid size-8 place-items-center rounded-lg bg-brand-50 text-sm font-bold text-brand-600" x-text="index + 1"></span>
            <select class="field w-auto py-1.5 text-sm" x-model="question.type" x-on:change="changeType(question)" :disabled="locked" aria-label="Question type">
                @foreach ($types as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
            <label class="ml-auto flex items-center gap-2 text-sm">Marks <input type="number" min="1" max="20" class="field w-16 py-1.5" x-model.number="question.marks" :disabled="locked"></label>
            <div class="flex gap-1" x-show="! locked" @if ($single) hidden @endif>
                <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" x-on:click="move(index, -1)" aria-label="Move up"><x-lucide-arrow-up class="size-4" aria-hidden="true" /></button>
                <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" x-on:click="move(index, 1)" aria-label="Move down"><x-lucide-arrow-down class="size-4" aria-hidden="true" /></button>
                <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-danger-50 hover:text-danger" x-on:click="remove(index)" aria-label="Delete question"><x-lucide-trash-2 class="size-4" aria-hidden="true" /></button>
            </div>
        </div>
        <textarea rows="2" class="field mt-3 resize-y" placeholder="Type the question…" x-model="question.prompt" :disabled="locked" aria-label="Question"></textarea>

        <template x-if="question.type === 'single' || question.type === 'multiple'">
            <div class="mt-3 flex flex-col gap-2">
                <p class="m-0 text-xs text-muted" x-text="question.type === 'multiple' ? 'Tick every correct option.' : 'Tick the correct option.'"></p>
                <template x-for="(option, optionIndex) in question.options" :key="option.key">
                    <div class="flex items-center gap-2">
                        <button type="button" class="grid size-9 flex-none place-items-center rounded-lg border text-sm font-bold" :class="question.answer.includes(option.key) ? 'border-naija bg-naija text-white' : 'border-line text-muted hover:border-ink'" x-on:click="locked || toggleAnswer(question, option.key)" :aria-pressed="question.answer.includes(option.key)" x-text="option.key"></button>
                        <input type="text" class="field py-2" placeholder="Option" x-model="option.text" :disabled="locked" :aria-label="'Option ' + option.key">
                        <button type="button" class="grid size-8 flex-none place-items-center rounded-lg text-muted hover:text-danger" x-show="! locked && question.options.length > 2" x-on:click="removeOption(question, optionIndex)" aria-label="Remove option"><x-lucide-x class="size-4" aria-hidden="true" /></button>
                    </div>
                </template>
                <button type="button" class="self-start text-sm font-semibold text-brand-600 hover:text-ink" x-show="! locked && question.options.length < 8" x-on:click="addOption(question)">+ Add an option</button>
            </div>
        </template>
        <template x-if="question.type === 'true_false'">
            <div class="mt-3 flex gap-2">
                <template x-for="value in ['true', 'false']" :key="value">
                    <button type="button" class="rounded-lg border px-4 py-2 text-sm font-semibold" :class="question.answer.includes(value) ? 'border-naija bg-naija text-white' : 'border-line text-muted'" x-on:click="locked || toggleAnswer(question, value)" x-text="value === 'true' ? 'True' : 'False'"></button>
                </template>
            </div>
        </template>
        <template x-if="question.type === 'short'">
            <div class="mt-3">
                <input type="text" class="field" placeholder="Accepted answer(s), separated by |  e.g. Abuja | FCT" :value="question.answer[0] ?? ''" x-on:input="question.answer = [$event.target.value]" :disabled="locked" aria-label="Accepted answers">
                <p class="m-0 mt-1 text-xs text-muted">Marked correct if the answer matches any of these, ignoring capitals.</p>
            </div>
        </template>
    </div>
</template>

<div x-show="! questions.length" class="rounded-2xl border border-dashed border-line bg-white px-6 py-10 text-center text-muted">No questions yet. Add the first one below.</div>

<div class="sticky bottom-[calc(1rem+var(--tabbar-h,0px))] z-10 flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-white/95 p-3 shadow-card backdrop-blur" x-show="! locked">
    @unless ($single)
        <x-button variant="secondary" size="sm" icon="list-checks" type="button" x-on:click="add('single')">Multiple choice</x-button>
        <x-button variant="secondary" size="sm" icon="circle-help" type="button" x-on:click="add('true_false')">True / false</x-button>
        <x-button variant="secondary" size="sm" icon="pencil" type="button" x-on:click="add('short')">Short answer</x-button>
        @if ($bank)
            <x-button variant="soft" size="sm" icon="library-big" type="button" x-on:click="$dispatch('open-drawer', 'question-bank')">From question bank</x-button>
        @endif
    @endunless
    <span class="ml-auto text-sm text-muted" x-text="saving ? 'Saving…' : (savedAt ? 'Saved ' + savedAt : '')"></span>
    <x-button variant="brand" icon="check" type="button" x-on:click="save()" x-bind:disabled="saving">{{ $saveLabel }}</x-button>
</div>
