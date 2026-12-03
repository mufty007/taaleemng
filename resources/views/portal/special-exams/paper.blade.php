@php
    $taking = $attempt && $attempt->submitted_at === null;
    $marks = $paper->questions->sum('marks');
@endphp

<x-layouts.app :title="$paper->name.' · '.$exam->title">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.portal.classwork') }}" class="hover:text-ink">My work</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $exam->title }}</span>
    </div>

    <x-page-header :kicker="$exam->kind->label()" :title="$paper->name" :description="$exam->title.' · '.$paper->questions->count().' questions · '.$marks.' marks'.($paper->duration_minutes ? ' · '.$paper->duration_minutes.' minutes' : '')" />

    @if (! $attempt)
        <x-card class="max-w-2xl">
            <ul class="m-0 flex flex-col gap-1 pl-5 text-[15px] text-muted">
                <li>You can only sit it once, so start when you are ready.</li>
                @if ($paper->duration_minutes)<li>You have {{ $paper->duration_minutes }} minutes once you start. It hands itself in when time is up.</li>@endif
                @if ($paper->closes_at)<li>It closes {{ $paper->closes_at->format('l j F, g:ia') }}.</li>@endif
                <li>Your answers save as you go, so a dropped connection won’t lose them.</li>
            </ul>
            @if ($paper->isOpen() && $paper->questions->isNotEmpty())
                <form method="POST" action="{{ route('school.portal.special-exams.start', $paper) }}" class="mt-5">
                    @csrf
                    <x-button variant="brand" size="lg" icon="play">Start {{ $paper->name }}</x-button>
                </form>
            @else
                <p class="m-0 mt-5 font-semibold">{{ $paper->hasClosed() ? 'This paper has closed.' : 'It opens '.$paper->opens_at?->format('l j F, g:ia').'.' }}</p>
            @endif
        </x-card>
    @elseif ($taking)
        <x-cbt-paper :questions="$questions" :answers="$attempt->answers ?? []" :answer-url="route('school.portal.special-exams.answer', $paper)" :submit-url="route('school.portal.special-exams.submit', $paper)" :deadline="$deadline" />
    @else
        <x-card class="max-w-2xl">
            <div class="flex items-start gap-3">
                <span class="grid size-11 flex-none place-items-center rounded-2xl bg-naija-50 text-naija-700"><x-lucide-check class="size-6" aria-hidden="true" /></span>
                <div>
                    <h2 class="m-0 text-lg font-semibold">Handed in</h2>
                    <p class="m-0 mt-1 text-[15px] text-muted">You handed in {{ $paper->name }} on {{ $attempt->submitted_at->format('l j F, g:ia') }}.</p>
                    @if ($exam->isPublished())
                        <p class="m-0 mt-3 text-[15px]">Your mark: <span class="font-bold text-brand-600">{{ $paper->scale((float) $attempt->score, $attempt->max_score) }} / {{ $paper->max_score }}</span></p>
                    @else
                        <p class="m-0 mt-3 text-[15px] text-muted">Your mark shows here once the school publishes the results of {{ $exam->title }}.</p>
                    @endif
                </div>
            </div>
        </x-card>
    @endif
</x-layouts.app>
