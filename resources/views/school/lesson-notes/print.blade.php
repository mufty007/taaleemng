<x-layouts.print :title="'Lesson note · week '.$note->week" document="Lesson note" :school="$currentSchool">
    <x-slot:meta>
        <div class="mt-1.5 text-lg font-bold">{{ $note->term->name }}</div>
        <div class="text-sm text-muted">{{ $note->term->academicSession->name }} session</div>
    </x-slot:meta>

    <div class="py-4">@include('school.lesson-notes._body')</div>

    <div class="mt-4 grid grid-cols-2 gap-8 text-sm break-inside-avoid">
        <div class="border-t border-ink pt-1.5"><div class="font-semibold">{{ $note->author?->name }}</div><div class="text-muted">Teacher</div></div>
        <div class="border-t border-ink pt-1.5"><div class="font-semibold">{{ $note->reviewer?->name ?? ' ' }}</div><div class="text-muted">{{ $note->status->label() }}{{ $note->reviewed_at ? ', '.$note->reviewed_at->format('j M Y') : '' }}</div></div>
    </div>
</x-layouts.print>
