{{-- The note's details and sections, for the note page and its printout. --}}
<dl class="m-0 grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-4">
    <div><dt class="text-muted">Class</dt><dd class="m-0 font-semibold">{{ $note->classSubject->classArm->displayName() }}</dd></div>
    <div><dt class="text-muted">Subject</dt><dd class="m-0 font-semibold">{{ $note->classSubject->subject->name }}</dd></div>
    <div><dt class="text-muted">Week · date</dt><dd class="m-0 font-semibold">Week {{ $note->week }}{{ $note->lesson_date ? ' · '.$note->lesson_date->format('j M Y') : '' }}</dd></div>
    <div><dt class="text-muted">Duration</dt><dd class="m-0 font-semibold">{{ $note->duration_minutes ? $note->duration_minutes.' minutes' : '—' }}</dd></div>
    <div class="col-span-2"><dt class="text-muted">Topic</dt><dd class="m-0 font-semibold">{{ $note->topic }}</dd></div>
    <div class="col-span-2"><dt class="text-muted">Sub-topic</dt><dd class="m-0 font-semibold">{{ $note->sub_topic ?: '—' }}</dd></div>
</dl>

<div class="mt-5 flex flex-col gap-4">
    @foreach (\App\Models\LessonNote::SECTIONS as $key => $label)
        @if (filled($note->{$key}))
            <section class="break-inside-avoid">
                <h3 class="m-0 text-sm font-semibold tracking-[0.06em] text-brand-600 uppercase">{{ $label }}</h3>
                <p class="m-0 mt-1 text-[15px] leading-relaxed whitespace-pre-line">{{ $note->{$key} }}</p>
            </section>
        @endif
    @endforeach
</div>
