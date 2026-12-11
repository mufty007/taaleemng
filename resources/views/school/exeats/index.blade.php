<x-layouts.app title="Exeats">
    <x-page-header kicker="School life" title="Exeats" description="Give a student permission to leave, print the gate pass, then sign them out at the gate and back in when they return.">
        <x-slot:actions>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-exeat')">Give an exeat</x-button>
        </x-slot:actions>
    </x-page-header>

    <nav class="flex gap-2 overflow-x-auto [scrollbar-width:none]" aria-label="Exeats">
        @foreach ($views as $key => $label)
            <a href="{{ route('school.exeats.index', ['show' => $key]) }}" @class(['shrink-0 rounded-full px-4 py-2 text-sm font-semibold whitespace-nowrap', 'bg-ink text-white' => $show === $key, 'bg-white text-muted ring-1 ring-line hover:text-ink' => $show !== $key, 'text-danger!' => $key === 'overdue' && $counts['overdue'] > 0 && $show !== $key]) @if ($show === $key) aria-current="page" @endif>
                {{ $label }} <span class="ml-1 font-mono">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <x-card :padding="false">
        @if ($exeats->isEmpty())
            <x-empty-state icon="door-open" :title="match ($show) { 'out' => 'Nobody is out on exeat', 'upcoming' => 'No exeats waiting', 'overdue' => 'Nobody is overdue', default => 'No past exeats yet' }" body="Exeats you give show here until the student is back." />
        @else
            <ul class="m-0 list-none divide-y divide-line p-0">
                @foreach ($exeats as $exeat)
                    <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold">{{ $exeat->student->registerName() }}</span>
                                <span class="text-sm text-muted">{{ $exeat->student->currentEnrolment?->classArm?->displayName() }}</span>
                                <x-badge :tone="$exeat->isOverdue() ? 'danger' : $exeat->status->tone()">{{ $exeat->isOverdue() ? 'Overdue' : $exeat->status->label() }}</x-badge>
                            </div>
                            <p class="m-0 mt-0.5 text-sm text-muted">{{ $exeat->reason }}{{ $exeat->destination ? ' · to '.$exeat->destination : '' }} · with {{ $exeat->collected_by }}{{ $exeat->collector_relationship ? ' ('.$exeat->collector_relationship.')' : '' }}</p>
                            <p class="m-0 text-sm">Leaves {{ $exeat->leaves_at?->format('D j M, g:ia') }} · back by <span @class(['font-semibold', 'text-danger' => $exeat->isOverdue()])>{{ $exeat->returns_by?->format('D j M, g:ia') }}</span>{{ $exeat->returned_at ? ' · returned '.$exeat->returned_at->format('D j M, g:ia') : '' }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <x-button variant="ghost" size="sm" icon="printer" :href="route('school.exeats.pass', $exeat)" target="_blank">Gate pass</x-button>
                            @if ($exeat->status === \App\Enums\ExeatStatus::Approved)
                                <form method="POST" action="{{ route('school.exeats.depart', $exeat) }}">@csrf<x-button variant="secondary" size="sm" icon="log-out">Sign out</x-button></form>
                                <form method="POST" action="{{ route('school.exeats.cancel', $exeat) }}" data-confirm="Cancel this exeat?">@csrf<x-button variant="ghost" size="sm" icon="x">Cancel</x-button></form>
                            @elseif ($exeat->status === \App\Enums\ExeatStatus::Out)
                                <form method="POST" action="{{ route('school.exeats.return', $exeat) }}">@csrf<x-button variant="brand" size="sm" icon="log-in">Signed back in</x-button></form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="px-5 py-3">{{ $exeats->links() }}</div>
        @endif
    </x-card>

    <x-drawer name="new-exeat" title="Give an exeat" description="The person collecting the student shows the gate pass at the gate." :show="$errors->exeat->isNotEmpty()" width="sm:max-w-md">
        <form method="POST" action="{{ route('school.exeats.store') }}" class="flex flex-col gap-4">
            @csrf
            <x-student-picker :options="$studentOptions" bag="exeat" />
            <x-field label="Reason" name="reason" bag="exeat" placeholder="e.g. Sister’s wedding, hospital appointment" required />
            <x-field label="Going to" name="destination" bag="exeat" placeholder="e.g. Home, Ikeja" />
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-field label="Collected by" name="collected_by" bag="exeat" placeholder="Full name" required />
                <x-field label="Relationship" name="collector_relationship" bag="exeat" placeholder="e.g. Father" />
            </div>
            <x-field label="Their phone number" name="collector_phone" bag="exeat" type="tel" placeholder="0803 123 4567" />
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-field label="Leaves" name="leaves_at" bag="exeat" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" required />
                <x-field label="Back by" name="returns_by" bag="exeat" type="datetime-local" :value="now()->addDays(2)->setTime(17, 0)->format('Y-m-d\TH:i')" required />
            </div>
            <x-button variant="brand" size="lg" icon="check">Approve the exeat</x-button>
        </form>
    </x-drawer>
</x-layouts.app>
