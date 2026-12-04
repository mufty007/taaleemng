<x-layouts.app :title="$hostel->name">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.hostels.index') }}" class="hover:text-ink">Hostels</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $hostel->name }}</span>
    </div>

    <x-page-header :kicker="$hostel->gender->label().' hostel'" :title="$hostel->name" :description="$hostel->rooms->sum(fn ($room) => $room->occupants->count()).' of '.$hostel->rooms->sum('beds').' beds taken'.($hostel->warden ? ' · '.$hostel->warden->fullName() : '')">
        <x-slot:actions>
            <x-button data-native variant="secondary" icon="printer" :href="route('school.hostels.print', $hostel)">Room list</x-button>
            <x-button variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'add-room')">Add a room</x-button>
            <x-button variant="brand" icon="user-plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'allocate')">Put a student in a room</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($hostel->rooms as $room)
            <x-card :padding="false">
                <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
                    <h2 class="m-0 text-base font-semibold">{{ $room->name }}</h2>
                    <x-badge :tone="$room->occupants->count() >= $room->beds ? 'neutral' : 'naija'">{{ $room->occupants->count() }}/{{ $room->beds }}</x-badge>
                </div>
                @forelse ($room->occupants as $allocation)
                    <div class="flex items-center gap-2 border-b border-line px-4 py-2 text-sm last:border-b-0">
                        <span class="min-w-0 flex-1 truncate"><span class="font-semibold">{{ $allocation->student->fullName() }}</span> <span class="text-muted">· {{ $allocation->student->currentEnrolment?->classArm?->displayName() }}{{ $allocation->bed ? ' · bed '.$allocation->bed : '' }}</span></span>
                        <form method="POST" action="{{ route('school.hostels.vacate', [$hostel, $allocation]) }}" data-confirm="{{ $allocation->student->first_name }} moves out of {{ $room->name }}." data-confirm-title="Move out?" data-confirm-action="Move out">
                            @csrf
                            <button class="grid size-7 place-items-center rounded-lg text-muted hover:bg-danger-50 hover:text-danger" aria-label="Move {{ $allocation->student->first_name }} out"><x-lucide-door-open class="size-4" aria-hidden="true" /></button>
                        </form>
                    </div>
                @empty
                    <p class="m-0 px-4 py-3 text-sm text-muted">Empty</p>
                @endforelse
            </x-card>
        @endforeach
    </div>

    <x-drawer name="allocate" title="Put a student in a room" description="A student already in a room is moved." :show="$errors->allocate->isNotEmpty()">
        <form method="POST" action="{{ route('school.hostels.allocate', $hostel) }}" class="flex flex-col gap-4" id="allocate-form">
            @csrf
            <div class="flex flex-col gap-1.5">
                <label for="allocate-student" class="text-sm font-semibold">Student</label>
                <select id="allocate-student" name="student" class="field" required>
                    <option value="">Choose a student</option>
                    @foreach ($studentOptions as $class => $students)
                        <optgroup label="{{ $class }}">@foreach ($students as $ulid => $name)<option value="{{ $ulid }}">{{ $name }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
                @error('student', 'allocate')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
            </div>
            <x-select-field label="Room" name="hostel_room_id" :options="$rooms" placeholder="Choose a room with a free bed" bag="allocate" required />
            <x-field label="Bed (optional)" name="bed" bag="allocate" placeholder="e.g. 2 or Upper" />
        </form>
        <x-slot:footer><x-button variant="brand" icon="check" form="allocate-form">Save</x-button></x-slot:footer>
    </x-drawer>

    <x-drawer name="add-room" title="Add a room" :show="$errors->room->isNotEmpty()">
        <form method="POST" action="{{ route('school.hostels.rooms.store', $hostel) }}" class="flex flex-col gap-4" id="add-room-form">
            @csrf
            <x-field label="Name" name="name" bag="room" :value="'Room '.($hostel->rooms->count() + 1)" required />
            <x-field label="Beds" name="beds" type="number" min="1" max="40" value="4" bag="room" required />
        </form>
        <x-slot:footer><x-button variant="brand" icon="check" form="add-room-form">Add room</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
