<x-layouts.app title="Hostels">
    <x-page-header kicker="School life" title="Hostels" :description="$boarders.' '.str('boarder')->plural($boarders).' this session. Open a hostel to put students in rooms.'">
        <x-slot:actions>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-hostel')">Add a hostel</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($hostels as $hostel)
            @php
                $beds = $hostel->rooms->sum('beds');
                $taken = $hostel->rooms->sum('occupants_count');
            @endphp
            <a href="{{ route('school.hostels.show', $hostel) }}" class="flex flex-col gap-3 rounded-2xl border border-line bg-white p-5 transition hover:border-brand hover:shadow-card">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="m-0 text-lg font-semibold">{{ $hostel->name }}</h2>
                        <p class="m-0 text-sm text-muted">{{ $hostel->gender->label() }} · {{ $hostel->rooms->count() }} rooms{{ $hostel->warden ? ' · '.$hostel->warden->fullName() : '' }}</p>
                    </div>
                    <span class="grid size-10 flex-none place-items-center rounded-xl bg-brand-50 text-brand-600"><x-lucide-bed-double class="size-5" aria-hidden="true" /></span>
                </div>
                <x-report.meter :value="$beds ? (int) round($taken / $beds * 100) : 0" tone="brand" />
                <p class="m-0 text-sm"><span class="font-semibold">{{ $taken }}</span> <span class="text-muted">of {{ $beds }} beds taken · {{ $beds - $taken }} free</span></p>
            </a>
        @empty
            <x-card class="md:col-span-2 xl:col-span-3"><x-empty-state icon="bed-double" title="No hostels yet" body="Add each boarding house with its rooms and beds, then put boarders in rooms." /></x-card>
        @endforelse
    </div>

    <x-drawer name="new-hostel" title="Add a hostel" :show="$errors->hostel->isNotEmpty()">
        <form method="POST" action="{{ route('school.hostels.store') }}" class="flex flex-col gap-4" id="new-hostel-form">
            @csrf
            <x-field label="Name" name="name" bag="hostel" placeholder="e.g. Aminu Kano House" required />
            <x-select-field label="For" name="gender" :options="$genders" bag="hostel" required />
            <x-select-field label="House master or mistress" name="warden_id" :options="$wardens" placeholder="None" bag="hostel" />
            <div class="grid grid-cols-2 gap-4">
                <x-field label="Rooms" name="rooms" type="number" min="1" max="200" value="10" bag="hostel" required />
                <x-field label="Beds per room" name="beds" type="number" min="1" max="40" value="4" bag="hostel" required />
            </div>
            <p class="m-0 text-sm text-muted">Rooms are named Room 1, Room 2… You can add more later, or rooms with a different number of beds.</p>
        </form>
        <x-slot:footer><x-button variant="brand" icon="check" form="new-hostel-form">Add hostel</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
