@php
    $beds = $hostel->rooms->sum('beds');
    $taken = $hostel->rooms->sum(fn ($room) => $room->occupants->count());
@endphp

<x-layouts.app :title="$hostel->name">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.hostels.index') }}" class="hover:text-ink">Hostels</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $hostel->name }}</span>
    </div>

    <x-page-header :kicker="$hostel->gender->label().' hostel'" :title="$hostel->name" :description="collect([$taken.' of '.$beds.' beds taken', $hostel->warden?->fullName(), $hostel->fee ? \App\Support\Money::format($hostel->fee).' a term' : null])->filter()->join(' · ')">
        <x-slot:actions>
            <x-button data-native variant="secondary" icon="printer" :href="route('school.hostels.print', $hostel)">Room list</x-button>
            <x-button variant="secondary" icon="pencil" type="button" x-data x-on:click="$dispatch('open-drawer', 'edit-hostel')">Edit</x-button>
            @can('fees.manage')
                @if ($hostel->fee && $term && $taken > 0)
                    <form method="POST" action="{{ route('school.hostels.bill', $hostel) }}" data-confirm="{{ \App\Support\Money::format($hostel->fee) }} is added to each boarder’s {{ $term->name }} invoice (once)." data-confirm-title="Add the boarding fee to invoices?" data-confirm-action="Add fee" data-confirm-tone="brand">
                        @csrf
                        <x-button variant="secondary" icon="receipt-text">Bill boarders</x-button>
                    </form>
                @endif
            @endcan
            <x-button variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'add-room')">Add a room</x-button>
            <x-button variant="brand" icon="user-plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'allocate')">Put a student in a room</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($hostel->notes)
        <p class="m-0 rounded-2xl border border-line bg-white px-5 py-3 text-sm whitespace-pre-line text-muted">{{ $hostel->notes }}</p>
    @endif

    <x-tabs :tabs="['rooms' => ['label' => 'Rooms', 'count' => $hostel->rooms->count()], 'history' => 'Moved out']" label="Hostel">
        <x-tab name="rooms">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($hostel->rooms as $room)
                    @php $bag = 'room_'.$room->id; @endphp
                    <x-card :padding="false" x-data="{ editing: {{ $errors->{$bag}->isNotEmpty() ? 'true' : 'false' }} }">
                        <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
                            <div class="min-w-0">
                                <h2 class="m-0 text-base font-semibold">{{ $room->name }}</h2>
                                @if ($room->notes)<p class="m-0 truncate text-xs text-muted">{{ $room->notes }}</p>@endif
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="flex gap-0.5" aria-label="{{ $room->occupants->count() }} of {{ $room->beds }} beds taken">
                                    @foreach (range(1, $room->beds) as $bed)
                                        <span @class(['size-2 rounded-full', 'bg-brand-600' => $bed <= $room->occupants->count(), 'bg-line' => $bed > $room->occupants->count()])></span>
                                    @endforeach
                                </span>
                                <button type="button" class="ml-1 grid size-7 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" x-on:click="editing = ! editing" aria-label="Edit {{ $room->name }}"><x-lucide-pencil class="size-3.5" aria-hidden="true" /></button>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('school.hostels.rooms.update', [$hostel, $room]) }}" class="grid grid-cols-2 gap-3 border-b border-line bg-canvas p-4" x-show="editing" x-cloak>
                            @csrf
                            @method('PATCH')
                            <x-field label="Name" name="name" :bag="$bag" :id="'room-name-'.$room->id" :value="$room->name" required />
                            <x-field label="Beds" name="beds" type="number" min="1" max="40" :bag="$bag" :id="'room-beds-'.$room->id" :value="$room->beds" required />
                            <div class="col-span-2"><x-field label="Note" name="notes" :bag="$bag" :id="'room-notes-'.$room->id" :value="$room->notes" placeholder="e.g. Prefects’ room, ground floor" /></div>
                            <div class="col-span-2 flex flex-wrap gap-2">
                                <x-button size="sm" variant="brand" icon="check">Save</x-button>
                                @if ($room->occupants->isEmpty())
                                    <x-button size="sm" variant="ghost" icon="trash-2" type="submit" form="delete-room-{{ $room->id }}">Remove room</x-button>
                                @endif
                            </div>
                        </form>
                        <form id="delete-room-{{ $room->id }}" method="POST" action="{{ route('school.hostels.rooms.destroy', [$hostel, $room]) }}" class="hidden" data-confirm="{{ $room->name }} is removed from {{ $hostel->name }}." data-confirm-title="Remove this room?" data-confirm-action="Remove">@csrf @method('DELETE')</form>
                        @forelse ($room->occupants as $allocation)
                            <div class="flex items-center gap-2 border-b border-line px-4 py-2 text-sm last:border-b-0">
                                <span class="min-w-0 flex-1 truncate"><span class="font-semibold">{{ $allocation->student->registerName() }}</span> <span class="text-muted">· {{ $allocation->student->currentEnrolment?->classArm?->displayName() }}{{ $allocation->bed ? ' · bed '.$allocation->bed : '' }}</span></span>
                                <form method="POST" action="{{ route('school.hostels.vacate', [$hostel, $allocation]) }}" data-confirm="{{ $allocation->student->first_name }} moves out of {{ $room->name }}." data-confirm-title="Move out?" data-confirm-action="Move out">
                                    @csrf
                                    <button class="grid size-7 place-items-center rounded-lg text-muted hover:bg-danger-50 hover:text-danger" aria-label="Move {{ $allocation->student->first_name }} out"><x-lucide-door-open class="size-4" aria-hidden="true" /></button>
                                </form>
                            </div>
                        @empty
                            <p class="m-0 px-4 py-3 text-sm text-muted">Empty · {{ $room->beds }} {{ str('bed')->plural($room->beds) }}</p>
                        @endforelse
                    </x-card>
                @endforeach
            </div>
        </x-tab>

        <x-tab name="history">
            <x-card :padding="false">
                @forelse ($history as $allocation)
                    <div class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3 text-sm last:border-b-0">
                        <span class="min-w-0 flex-1"><span class="font-semibold">{{ $allocation->student->registerName() }}</span> <span class="text-muted">· {{ $allocation->room->name }}</span></span>
                        <span class="text-muted">{{ $allocation->allocated_on->format('j M Y') }} – {{ $allocation->vacated_on->format('j M Y') }}</span>
                    </div>
                @empty
                    <x-empty-state icon="door-open" title="Nobody has moved out yet" />
                @endforelse
            </x-card>
        </x-tab>
    </x-tabs>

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

    <x-drawer name="edit-hostel" title="Edit hostel" :show="$errors->hostel->isNotEmpty()">
        @include('school.hostels._form', ['action' => route('school.hostels.update', $hostel), 'formId' => 'edit-hostel-form'])
        <x-slot:footer>
            <x-button variant="brand" icon="check" form="edit-hostel-form">Save</x-button>
            @if ($taken === 0)
                <form method="POST" action="{{ route('school.hostels.destroy', $hostel) }}" data-confirm="{{ $hostel->name }}, its rooms and its history are removed." data-confirm-title="Remove this hostel?" data-confirm-action="Remove">
                    @csrf
                    @method('DELETE')
                    <x-button variant="ghost" icon="trash-2">Remove hostel</x-button>
                </form>
            @endif
        </x-slot:footer>
    </x-drawer>
</x-layouts.app>
