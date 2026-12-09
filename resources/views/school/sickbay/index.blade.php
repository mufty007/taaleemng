<x-layouts.app title="Sickbay">
    <x-page-header kicker="School life" title="Sickbay" description="Record each visit to the sickbay: what was wrong, what was given and whether the student went back to class.">
        <x-slot:actions>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-visit')">Record a visit</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
        <x-stat-card label="Today" :value="(string) $stats['today']" icon="stethoscope" tone="brand" />
        <x-stat-card label="This week" :value="(string) $stats['week']" icon="calendar-days" tone="brand" />
        <x-stat-card label="Fevers this week" :value="(string) $stats['fevers']" icon="thermometer" tone="gold" hint="37.5°C and above" />
        <x-stat-card label="Sent home or referred" :value="(string) $stats['sent_home']" icon="house" tone="gold" hint="Last 30 days" />
    </div>

    <x-card :padding="false">
        <form method="GET" class="flex gap-2 border-b border-line px-5 py-3">
            <label for="search" class="sr-only">Search by student</label>
            <input id="search" name="search" value="{{ $search }}" class="field flex-1 bg-white py-2" placeholder="Search by name or admission number">
            <x-button variant="secondary" icon="search">Search</x-button>
        </form>
        @if ($visits->isEmpty())
            <x-empty-state icon="stethoscope" title="No visits recorded" body="Each visit you record shows here, newest first." />
        @else
            <ul class="m-0 list-none divide-y divide-line p-0">
                @foreach ($visits as $visit)
                    @php($health = array_filter([$visit->student->blood_group ? 'Blood group '.$visit->student->blood_group : null, $visit->student->genotype ? 'Genotype '.$visit->student->genotype : null, $visit->student->medical_notes]))
                    <li class="flex flex-col gap-1 px-5 py-3.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('school.students.show', $visit->student) }}" class="font-semibold hover:text-brand-700">{{ $visit->student->fullName() }}</a>
                            <span class="text-sm text-muted">{{ $visit->student->currentEnrolment?->classArm?->displayName() }}</span>
                            <x-badge :tone="$visit->outcome->tone()">{{ $visit->outcome->label() }}</x-badge>
                            @if ($visit->hasFever())
                                <x-badge tone="danger">{{ number_format($visit->temperature, 1) }}°C</x-badge>
                            @elseif ($visit->temperature)
                                <span class="text-sm text-muted">{{ number_format($visit->temperature, 1) }}°C</span>
                            @endif
                        </div>
                        <p class="m-0 text-[15px]">{{ $visit->complaint }}{{ $visit->treatment ? ' · '.$visit->treatment : '' }}{{ $visit->medication ? ' · given '.$visit->medication : '' }}</p>
                        <p class="m-0 text-sm text-muted">{{ $visit->visited_at?->format('D j M, g:ia') }} · seen by {{ $visit->attendant?->name ?? '—' }} · {{ $visit->parent_notified ? 'parent told' : 'parent not told yet' }}{{ $visit->notes ? ' · '.$visit->notes : '' }}</p>
                        @if ($health !== [])
                            <p class="m-0 text-sm text-danger">{{ implode(' · ', $health) }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="px-5 py-3">{{ $visits->links() }}</div>
        @endif
    </x-card>

    <x-drawer name="new-visit" title="Record a sickbay visit" :show="$errors->visit->isNotEmpty()" width="sm:max-w-md">
        <form method="POST" action="{{ route('school.sickbay.store') }}" class="flex flex-col gap-4">
            @csrf
            <x-student-picker :options="$studentOptions" bag="visit" />
            <x-field label="Time" name="visited_at" bag="visit" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" required />
            <x-field label="What was wrong" name="complaint" bag="visit" placeholder="e.g. Headache and fever" required />
            <x-field label="Temperature (°C)" name="temperature" bag="visit" inputmode="decimal" placeholder="37.8" />
            <x-field label="Treatment" name="treatment" bag="visit" placeholder="e.g. Rested, cold compress" />
            <x-field label="Medicine given" name="medication" bag="visit" placeholder="e.g. Paracetamol 500mg" />
            <x-select-field label="What happened next" name="outcome" bag="visit" :options="$outcomes" value="back_to_class" required />
            <label class="flex items-center gap-3 text-sm font-semibold">
                <input type="checkbox" name="parent_notified" value="1" class="size-4 rounded border-line accent-brand-600" @checked(old('parent_notified'))>
                A parent has been told
            </label>
            <x-field label="Notes" name="notes" bag="visit" />
            <x-button variant="brand" size="lg" icon="check">Save the visit</x-button>
        </form>
    </x-drawer>
</x-layouts.app>
