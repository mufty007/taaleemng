<x-layouts.print :title="$hostel->name.' room list'" document="Room list" :school="$currentSchool">
    <x-slot:meta>
        <div class="mt-1.5 text-lg font-bold">{{ $hostel->name }}</div>
        <div class="text-sm text-muted">{{ $hostel->gender->label() }}{{ $hostel->warden ? ' · '.$hostel->warden->fullName() : '' }}</div>
    </x-slot:meta>

    <div class="mt-4 grid grid-cols-2 gap-4">
        @foreach ($hostel->rooms as $room)
            <section class="rounded-xl border border-line p-3 break-inside-avoid">
                <h2 class="m-0 text-sm font-bold">{{ $room->name }} <span class="font-normal text-muted">· {{ $room->occupants->count() }}/{{ $room->beds }}</span></h2>
                <ol class="m-0 mt-1 pl-5 text-sm">
                    @forelse ($room->occupants as $allocation)
                        <li>{{ $allocation->student->registerName() }} <span class="text-muted">· {{ $allocation->student->currentEnrolment?->classArm?->displayName() }}</span></li>
                    @empty
                        <li class="list-none text-muted">Empty</li>
                    @endforelse
                </ol>
            </section>
        @endforeach
    </div>
</x-layouts.print>
