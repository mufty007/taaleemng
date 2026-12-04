<x-layouts.app title="Lesson notes">
    <x-page-header kicker="Teaching" title="Lesson notes" :description="$term ? $term->name.' · week '.$currentWeek.'. Write a note for each class every week; the topic comes from the scheme of work.' : 'Make a term current to start writing lesson notes.'">
        <x-slot:actions>
            <x-button variant="secondary" icon="list-ordered" :href="route('school.schemes.index')">Scheme of work</x-button>
            @if ($subjectOptions && $term)
                <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-note')">Write a note</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($reviewer)
        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <x-stat-card label="Waiting for review" :value="(string) $toReview->count()" icon="inbox" tone="gold" />
            <x-stat-card label="Approved this term" :value="(string) $reviewed->where('status', \App\Enums\LessonNoteStatus::Approved)->count()" icon="badge-check" tone="naija" />
        </section>
    @endif

    <x-tabs :tabs="array_filter([
        'mine' => $subjectOptions ? ['label' => 'My notes', 'count' => $mine->count()] : null,
        'review' => $reviewer ? ['label' => 'To review', 'count' => $toReview->count()] : null,
        'reviewed' => $reviewer ? 'Reviewed' : null,
    ])" :default="request('tab') === 'review' && $reviewer ? 'review' : null" label="Lesson notes">
        @if ($subjectOptions)
            <x-tab name="mine">
                <x-card :padding="false">
                    @forelse ($mine as $note)
                        @include('school.lesson-notes._row', ['note' => $note])
                    @empty
                        <x-empty-state icon="notebook-text" title="No lesson notes yet this term" body="Write one for each class you teach, every week. Your principal or head teacher reviews them here.">
                            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-note')">Write a note</x-button>
                        </x-empty-state>
                    @endforelse
                </x-card>
            </x-tab>
        @endif
        @if ($reviewer)
            <x-tab name="review">
                <x-card :padding="false">
                    @forelse ($toReview as $note)
                        @include('school.lesson-notes._row', ['note' => $note, 'showAuthor' => true])
                    @empty
                        <x-empty-state icon="inbox" title="Nothing to review" body="Notes teachers submit show here, oldest first." />
                    @endforelse
                </x-card>
            </x-tab>
            <x-tab name="reviewed">
                <x-card :padding="false">
                    @forelse ($reviewed as $note)
                        @include('school.lesson-notes._row', ['note' => $note, 'showAuthor' => true])
                    @empty
                        <x-empty-state icon="badge-check" title="None reviewed yet this term" />
                    @endforelse
                </x-card>
            </x-tab>
        @endif
    </x-tabs>

    @if ($subjectOptions && $term)
        <x-drawer name="new-note" title="Write a lesson note" description="One note per class and week. It starts from that week’s topic in the scheme of work." :show="$errors->note->isNotEmpty()">
            <form method="POST" action="{{ route('school.lesson-notes.store') }}" class="flex flex-col gap-4" id="new-note-form">
                @csrf
                <x-select-field label="Class and subject" name="class_subject_id" :options="$subjectOptions" placeholder="Choose" bag="note" required />
                <x-select-field label="Week" name="week" :options="collect(range(1, \App\Models\SchemeEntry::WEEKS))->mapWithKeys(fn ($week) => [$week => 'Week '.$week])->all()" :value="$currentWeek" bag="note" required />
                <x-field label="Lesson date" name="lesson_date" type="date" bag="note" :value="today()->toDateString()" />
            </form>
            <x-slot:footer><x-button variant="brand" icon="arrow-right" form="new-note-form">Start writing</x-button></x-slot:footer>
        </x-drawer>
    @endif
</x-layouts.app>
