<x-layouts.app :title="'Week '.$note->week.' lesson note'">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.lesson-notes.index') }}" class="hover:text-ink">Lesson notes</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">Week {{ $note->week }}</span>
    </div>

    <x-page-header :kicker="$note->classSubject->classArm->displayName().' · '.$note->classSubject->subject->name.' · '.$note->term->name" :title="'Week '.$note->week.' lesson note'">
        <x-slot:actions>
            <x-badge :tone="$note->status->tone()">{{ $note->status->label() }}</x-badge>
            @if ($note->status === \App\Enums\LessonNoteStatus::Draft)
                <form method="POST" action="{{ route('school.lesson-notes.destroy', $note) }}" data-confirm="This draft will be deleted." data-confirm-title="Delete the draft?" data-confirm-action="Delete">
                    @csrf
                    @method('DELETE')
                    <x-button variant="ghost" icon="trash-2">Delete draft</x-button>
                </form>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($note->status === \App\Enums\LessonNoteStatus::Returned && $note->review_comment)
        <div class="rounded-2xl border border-danger/20 bg-danger-50 px-5 py-3 text-[15px]">
            <span class="font-semibold text-danger">Returned{{ $note->reviewed_at ? ' '.$note->reviewed_at->format('j M') : '' }}:</span> {{ $note->review_comment }}
        </div>
    @endif

    <form method="POST" action="{{ route('school.lesson-notes.update', $note) }}" class="flex flex-col gap-4">
        @csrf
        @method('PUT')
        <x-card class="grid grid-cols-1 gap-4 sm:grid-cols-6">
            <div class="sm:col-span-4"><x-field label="Topic" name="topic" :value="$note->topic" required /></div>
            <div class="sm:col-span-2"><x-field label="Lesson date" name="lesson_date" type="date" :value="$note->lesson_date?->toDateString()" /></div>
            <div class="sm:col-span-4"><x-field label="Sub-topic" name="sub_topic" :value="$note->sub_topic" /></div>
            <div class="sm:col-span-2"><x-field label="Duration (minutes)" name="duration_minutes" type="number" min="10" max="240" :value="$note->duration_minutes" /></div>
        </x-card>

        <x-card class="flex flex-col gap-4">
            @foreach (\App\Models\LessonNote::SECTIONS as $key => $label)
                <div class="flex flex-col gap-1.5">
                    <label for="{{ $key }}" class="text-sm font-semibold">{{ $label }}@if (in_array($key, ['objectives', 'presentation', 'evaluation'], true))<span class="font-normal text-muted"> · needed to submit</span>@endif</label>
                    <textarea id="{{ $key }}" name="{{ $key }}" rows="{{ $key === 'presentation' ? 8 : 3 }}" class="field resize-y" placeholder="{{ match ($key) {
                        'objectives' => 'By the end of the lesson, students should be able to…',
                        'presentation' => "Step 1: …\nStep 2: …\nStep 3: …",
                        'evaluation' => 'Questions to check what the class learnt…',
                        default => '',
                    } }}">{{ old($key, $note->{$key}) }}</textarea>
                    @error($key)<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </x-card>

        <div class="sticky bottom-[calc(0.75rem+var(--tabbar-h,0px))] z-10 flex flex-wrap gap-2 rounded-2xl border border-line bg-white/95 p-3 shadow-panel backdrop-blur sm:bottom-4">
            <x-button variant="secondary" icon="save" name="action" value="save">Save draft</x-button>
            <x-button variant="brand" icon="send" name="action" value="submit">Submit for review</x-button>
        </div>
    </form>
</x-layouts.app>
