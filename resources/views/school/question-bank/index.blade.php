@php
    use App\Enums\QuestionType;
    use App\Support\Classwork\QuestionBank;
@endphp

<x-layouts.app title="Question bank">
    <x-page-header kicker="Teaching" title="Question bank" :description="number_format($total).' '.str('question')->plural($total).' kept by subject, class and topic. Pull them into quizzes, entrance exams and special exam papers instead of typing them again.'">
        <x-slot:actions>
            <x-button variant="secondary" icon="monitor-check" :href="route('school.classwork.index')">Classwork & CBT</x-button>
            <x-button variant="brand" icon="plus" :href="route('school.question-bank.create', array_filter(['subject' => $filters['subject'] ?? null, 'level' => $filters['level'] ?? null]))">Add questions</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($bySubject->isNotEmpty())
        <div class="flex flex-wrap gap-2" aria-label="Questions by subject">
            <a href="{{ route('school.question-bank.index') }}" @class(['rounded-full border px-3 py-1.5 text-sm font-semibold', 'border-brand-600 bg-brand-50 text-brand-600' => blank($filters['subject'] ?? null), 'border-line bg-white text-muted hover:text-ink' => filled($filters['subject'] ?? null)])>All <span class="font-normal">{{ $total }}</span></a>
            @foreach ($bySubject->sortDesc() as $subjectId => $count)
                <a href="{{ route('school.question-bank.index', ['subject' => $subjectId]) }}" @class(['rounded-full border px-3 py-1.5 text-sm font-semibold', 'border-brand-600 bg-brand-50 text-brand-600' => (string) ($filters['subject'] ?? '') === (string) $subjectId, 'border-line bg-white text-muted hover:text-ink' => (string) ($filters['subject'] ?? '') !== (string) $subjectId])>{{ $subjects[$subjectId] ?? 'Subject' }} <span class="font-normal">{{ $count }}</span></a>
            @endforeach
        </div>
    @endif

    <form method="GET" class="grid grid-cols-2 gap-2 rounded-2xl border border-line bg-white p-3 md:grid-cols-6" x-data>
        <select name="subject" class="field py-2" x-on:change="$el.form.requestSubmit()" aria-label="Subject">
            <option value="">All subjects</option>
            @foreach ($subjects as $id => $name)<option value="{{ $id }}" @selected((string) ($filters['subject'] ?? '') === (string) $id)>{{ $name }}</option>@endforeach
        </select>
        <select name="level" class="field py-2" x-on:change="$el.form.requestSubmit()" aria-label="Class">
            <option value="">All classes</option>
            @foreach ($levels as $id => $name)<option value="{{ $id }}" @selected((string) ($filters['level'] ?? '') === (string) $id)>{{ $name }}</option>@endforeach
        </select>
        <select name="topic" class="field py-2" x-on:change="$el.form.requestSubmit()" aria-label="Topic">
            <option value="">All topics</option>
            @foreach ($topics as $topic)<option value="{{ $topic }}" @selected(($filters['topic'] ?? '') === $topic)>{{ $topic }}</option>@endforeach
        </select>
        <select name="difficulty" class="field py-2" x-on:change="$el.form.requestSubmit()" aria-label="Difficulty">
            <option value="">Any difficulty</option>
            @foreach ($difficulties as $value => $label)<option value="{{ $value }}" @selected(($filters['difficulty'] ?? '') === $value)>{{ $label }}</option>@endforeach
        </select>
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="field col-span-2 py-2" placeholder="Search questions or topics…" aria-label="Search questions">
    </form>

    <x-card :padding="false">
        @forelse ($items as $item)
            <div class="flex flex-col gap-2 border-b border-line px-5 py-4 last:border-b-0 sm:flex-row sm:items-start sm:gap-4">
                <div class="min-w-0 flex-1">
                    <p class="m-0 text-[15px] font-medium whitespace-pre-line">{{ $item->prompt }}</p>
                    @if ($item->type === QuestionType::ShortAnswer)
                        <p class="m-0 mt-1.5 text-sm"><span class="text-muted">Accepted:</span> <span class="font-semibold text-naija-700">{{ implode(' / ', $item->answer) }}</span></p>
                    @elseif ($item->type === QuestionType::TrueFalse)
                        <p class="m-0 mt-1.5 text-sm"><span class="text-muted">Answer:</span> <span class="font-semibold text-naija-700">{{ $item->answer === ['true'] ? 'True' : 'False' }}</span></p>
                    @else
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($item->options ?? [] as $option)
                                <span @class(['rounded-lg px-2 py-0.5 text-xs', 'bg-naija-50 font-semibold text-naija-700' => in_array($option['key'], $item->answer, true), 'bg-chip text-muted' => ! in_array($option['key'], $item->answer, true)])>{{ $option['key'] }}. {{ $option['text'] }}</span>
                            @endforeach
                        </div>
                    @endif
                    <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
                        <span>{{ collect([$item->subject?->name, $item->classLevel?->name, $item->topic])->filter()->join(' · ') ?: 'Not filed under a subject' }}</span>
                        <span>{{ $item->marks }} {{ str('mark')->plural($item->marks) }}</span>
                        <span>{{ $item->type->label() }}</span>
                        @if ($item->creator)<span>by {{ $item->creator->name }}</span>@endif
                    </div>
                </div>
                <div class="flex flex-none items-center gap-2">
                    @if ($item->difficulty)<x-badge :tone="$item->difficulty->tone()">{{ $item->difficulty->label() }}</x-badge>@endif
                    @if (QuestionBank::canEdit(auth()->user(), $item))
                        <x-button variant="ghost" size="sm" icon="pencil" :href="route('school.question-bank.edit', $item)">Edit</x-button>
                        <form method="POST" action="{{ route('school.question-bank.destroy', $item) }}" data-confirm="Quizzes and exams that already use it keep their copy." data-confirm-title="Remove this question from the bank?" data-confirm-action="Remove">
                            @csrf
                            @method('DELETE')
                            <x-button variant="ghost" size="sm" icon="trash-2" aria-label="Remove from the bank" />
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <x-empty-state icon="library-big" title="{{ $total ? 'No questions match' : 'The question bank is empty' }}" body="{{ $total ? 'Try another subject, class or topic.' : 'Add questions here, or open a quiz you have written and choose “Save to question bank”.' }}">
                <x-button variant="brand" icon="plus" :href="route('school.question-bank.create')">Add questions</x-button>
            </x-empty-state>
        @endforelse
        @if ($items->hasPages())
            <div class="border-t border-line px-5 py-4">{{ $items->links() }}</div>
        @endif
    </x-card>
</x-layouts.app>
