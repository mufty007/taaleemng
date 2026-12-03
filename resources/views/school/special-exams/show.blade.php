<x-layouts.app :title="$exam->title">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.special-exams.index') }}" class="hover:text-ink">Special exams</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $exam->title }}</span>
    </div>

    <x-page-header :kicker="$exam->kind->label()" :title="$exam->title" :description="$exam->held_on->format('l j F Y').' · '.$results->papers->count().' '.Str::plural('paper', $results->papers->count()).' out of '.$results->maxTotal.' in all · pass mark '.$exam->pass_mark.'%'">
        <x-slot:actions>
            <x-button variant="brand" icon="pencil-line" :href="route('school.special-exams.scores', $exam)">Enter marks</x-button>
            <form method="POST" action="{{ route('school.special-exams.publish', $exam) }}">
                @csrf
                <x-button variant="secondary" :icon="$exam->isPublished() ? 'eye-off' : 'eye'">{{ $exam->isPublished() ? 'Hide from portal' : 'Publish to portal' }}</x-button>
            </form>
            <x-button data-native variant="secondary" icon="printer" :href="route('school.special-exams.print', $exam)">Broadsheet</x-button>
            <x-button data-native variant="secondary" icon="scroll-text" :href="route('school.special-exams.slips', $exam)">Result slips</x-button>
        </x-slot:actions>
    </x-page-header>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-report.stat label="Sat the exam" :value="$summary['sat'].' of '.$summary['candidates']" :hint="$summary['candidates'] - $summary['sat'] > 0 ? ($summary['candidates'] - $summary['sat']).' with no marks yet' : 'Every candidate has marks'" />
        <x-report.stat label="Average" :value="$summary['average'] !== null ? $summary['average'].'%' : '—'" hint="Of the whole exam" tone="sky" />
        <x-report.stat label="Passed" :value="$summary['pass_rate'] !== null ? $summary['pass_rate'].'%' : '—'" :hint="$summary['passed'].' at or above '.$exam->pass_mark.'%'" tone="naija" />
        <x-report.stat label="Best total" :value="$summary['highest'] !== null ? $summary['highest'].' / '.$results->maxTotal : '—'" tone="gold" />
    </section>

    <x-card :padding="false">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3.5">
            <h2 class="m-0 text-base font-semibold">Papers</h2>
            <p class="m-0 text-sm text-muted">Open a paper to set it as a computer-based test.</p>
        </div>
        <div class="grid grid-cols-1 divide-y divide-line sm:grid-cols-2 sm:divide-y-0">
            @foreach ($results->papers as $paper)
                <a href="{{ route('school.special-exams.papers.show', [$exam, $paper]) }}" class="flex items-center gap-3 border-line px-5 py-3 hover:bg-canvas sm:border-b">
                    <span @class(['grid size-9 flex-none place-items-center rounded-xl', 'bg-brand-50 text-brand-600' => $paper->isOnline(), 'bg-chip text-muted' => ! $paper->isOnline()])>
                        <x-dynamic-component :component="$paper->isOnline() ? 'lucide-monitor-check' : 'lucide-file-pen-line'" class="size-[18px]" aria-hidden="true" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">{{ $paper->name }}</span>
                        <span class="block text-sm text-muted">Out of {{ $paper->max_score }} · {{ $paper->isOnline() ? 'CBT' : 'On paper' }}</span>
                    </span>
                    @if ($paper->isOnline())
                        @if ($paper->isOpen())
                            <x-badge tone="naija">Open</x-badge>
                        @elseif ($paper->hasClosed())
                            <x-badge>Closed</x-badge>
                        @elseif ($paper->opens_at)
                            <x-badge tone="sky">{{ $paper->opens_at->format('j M, g:ia') }}</x-badge>
                        @else
                            <x-badge tone="gold">Being set</x-badge>
                        @endif
                    @endif
                    <x-lucide-chevron-right class="size-4 text-muted" aria-hidden="true" />
                </a>
            @endforeach
        </div>
    </x-card>

    @include('school.special-exams._papers')

    <x-report.panel title="Ranking" description="Highest total first. Candidates with no marks yet are listed last." :padding="false" :keep="false">
        @include('school.special-exams._ranking')
    </x-report.panel>

    <div class="flex justify-end">
        <form method="POST" action="{{ route('school.special-exams.destroy', $exam) }}" data-confirm="This deletes {{ $exam->title }} and every mark entered for it. It can’t be undone." data-confirm-title="Delete this exam?" data-confirm-action="Delete exam">
            @csrf
            @method('DELETE')
            <x-button variant="ghost" icon="trash-2" class="text-danger hover:bg-danger-50 hover:text-danger">Delete exam</x-button>
        </form>
    </div>
</x-layouts.app>
