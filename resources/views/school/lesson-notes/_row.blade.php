{{-- One lesson note in a list. --}}
<a href="{{ route($note->status->isEditable() && $note->created_by === auth()->id() ? 'school.lesson-notes.edit' : 'school.lesson-notes.show', $note) }}" class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3.5 last:border-b-0 hover:bg-canvas">
    <span class="grid size-10 flex-none place-items-center rounded-xl bg-brand-50 text-sm font-bold text-brand-600" title="Week {{ $note->week }}">W{{ $note->week }}</span>
    <div class="min-w-0 flex-1">
        <div class="truncate font-semibold">{{ $note->topic }}</div>
        <div class="truncate text-sm text-muted">{{ $note->classSubject->classArm->displayName() }} · {{ $note->classSubject->subject->name }}@if ($showAuthor ?? false) · {{ $note->author?->name }}@endif{{ $note->lesson_date ? ' · '.$note->lesson_date->format('D j M') : '' }}</div>
    </div>
    <x-badge :tone="$note->status->tone()">{{ $note->status->label() }}</x-badge>
</a>
