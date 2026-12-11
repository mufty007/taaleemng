@php
    $beds = $hostels->sum(fn ($hostel) => $hostel->rooms->sum('beds'));
    $taken = $hostels->sum(fn ($hostel) => $hostel->rooms->sum('occupants_count'));
@endphp

<x-layouts.app title="Hostels">
    <x-page-header kicker="School life" title="Hostels" description="Boarding houses, their rooms and who sleeps where this session.">
        <x-slot:actions>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-hostel')">Add a hostel</x-button>
        </x-slot:actions>
    </x-page-header>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Hostels" :value="$hostels->count()" icon="bed-double" />
        <x-stat-card label="Boarders" :value="number_format($boarders->count())" icon="users" tone="sky" />
        <x-stat-card label="Beds" :value="number_format($beds)" :hint="$beds ? round($taken / $beds * 100).'% full' : null" icon="bed-single" tone="gold" />
        <x-stat-card label="Free beds" :value="number_format($beds - $taken)" icon="door-open" tone="naija" />
    </section>

    <x-tabs :tabs="['houses' => ['label' => 'Hostels', 'count' => $hostels->count()], 'boarders' => ['label' => 'Boarders', 'count' => $boarders->count()]]" label="Hostels">
        <x-tab name="houses">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @forelse ($hostels as $hostel)
                    @php
                        $hostelBeds = $hostel->rooms->sum('beds');
                        $hostelTaken = $hostel->rooms->sum('occupants_count');
                    @endphp
                    <a href="{{ route('school.hostels.show', $hostel) }}" class="flex flex-col gap-3 rounded-2xl border border-line bg-white p-5 transition hover:border-brand hover:shadow-card">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="m-0 truncate text-lg font-semibold">{{ $hostel->name }}</h2>
                                <p class="m-0 text-sm text-muted">{{ $hostel->rooms->count() }} rooms{{ $hostel->warden ? ' · '.$hostel->warden->fullName() : '' }}</p>
                            </div>
                            <x-badge :tone="match ($hostel->gender->value) { 'male' => 'sky', 'female' => 'gold', default => 'neutral' }">{{ $hostel->gender->label() }}</x-badge>
                        </div>
                        <x-report.meter :value="$hostelBeds ? (int) round($hostelTaken / $hostelBeds * 100) : 0" tone="brand" />
                        <p class="m-0 flex flex-wrap justify-between gap-2 text-sm">
                            <span><span class="font-semibold">{{ $hostelTaken }}</span> <span class="text-muted">of {{ $hostelBeds }} beds · {{ $hostelBeds - $hostelTaken }} free</span></span>
                            @if ($hostel->fee)<span class="text-muted">{{ \App\Support\Money::format($hostel->fee) }} a term</span>@endif
                        </p>
                    </a>
                @empty
                    <x-card class="md:col-span-2 xl:col-span-3"><x-empty-state icon="bed-double" title="No hostels yet" body="Add each boarding house with its rooms and beds, then put boarders in rooms." /></x-card>
                @endforelse
            </div>
        </x-tab>

        <x-tab name="boarders">
            <x-card :padding="false" x-data="{ q: '' }">
                <div class="border-b border-line p-4">
                    <input type="search" x-model="q" class="field bg-white py-2" placeholder="Find a boarder, class or room…" aria-label="Find a boarder">
                </div>
                @forelse ($boarders as $allocation)
                    @php $haystack = strtolower($allocation->student->fullName().' '.$allocation->student->currentEnrolment?->classArm?->displayName().' '.$allocation->room->hostel->name.' '.$allocation->room->name); @endphp
                    <a href="{{ route('school.hostels.show', $allocation->room->hostel) }}" class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3 last:border-b-0 hover:bg-canvas" x-show="! q || @js($haystack).includes(q.toLowerCase())">
                        <span class="min-w-0 flex-1"><span class="font-semibold">{{ $allocation->student->registerName() }}</span> <span class="text-sm text-muted">· {{ $allocation->student->currentEnrolment?->classArm?->displayName() }}</span></span>
                        <span class="text-sm">{{ $allocation->room->hostel->name }} · {{ $allocation->room->name }}{{ $allocation->bed ? ', bed '.$allocation->bed : '' }}</span>
                        <span class="text-xs text-muted">since {{ $allocation->allocated_on->format('j M Y') }}</span>
                    </a>
                @empty
                    <x-empty-state icon="users" title="No boarders yet" body="Open a hostel to put students in rooms." />
                @endforelse
            </x-card>
        </x-tab>
    </x-tabs>

    <x-drawer name="new-hostel" title="Add a hostel" :show="$errors->hostel->isNotEmpty()">
        @include('school.hostels._form', ['hostel' => null, 'action' => route('school.hostels.store'), 'formId' => 'new-hostel-form'])
        <x-slot:footer><x-button variant="brand" icon="check" form="new-hostel-form">Add hostel</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
