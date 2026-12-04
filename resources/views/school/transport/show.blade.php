<x-layouts.app :title="$route->name">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.transport.index') }}" class="hover:text-ink">School bus</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $route->name }}</span>
    </div>

    <x-page-header kicker="Bus route" :title="$route->name" :description="collect([$route->vehicle, $route->driver_name ? $route->driver_name.($route->driver_phone ? ' ('.$route->driver_phone.')' : '') : null, $route->times(), $route->fee ? \App\Support\Money::format($route->fee).' a term' : null])->filter()->join(' · ')">
        <x-slot:actions>
            <x-button data-native variant="secondary" icon="printer" :href="route('school.transport.print', $route)">Manifest</x-button>
            <x-button variant="secondary" icon="settings-2" type="button" x-data x-on:click="$dispatch('open-drawer', 'route-form')">Edit route</x-button>
            @can('fees.manage')
                @if ($route->fee && $term)
                    <form method="POST" action="{{ route('school.transport.bill', $route) }}" data-confirm="{{ \App\Support\Money::format($route->fee) }} is added to each rider’s {{ $term->name }} invoice (once)." data-confirm-title="Add the bus fee to invoices?" data-confirm-action="Add fee" data-confirm-tone="brand">
                        @csrf
                        <x-button variant="secondary" icon="receipt">Bill riders</x-button>
                    </form>
                @endif
            @endcan
            <x-button variant="brand" icon="user-plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'add-rider')">Add a rider</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card :padding="false">
        @forelse ($riders->groupBy(fn ($rider) => $rider->stop ?: 'No stop set') as $stop => $group)
            <div class="flex items-center gap-2 border-b border-line bg-canvas px-5 py-2 text-sm font-semibold"><x-lucide-map-pin class="size-4 text-gold" aria-hidden="true" /> {{ $stop }} <span class="font-normal text-muted">· {{ $group->count() }}</span></div>
            @foreach ($group as $rider)
                <div class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-2.5 last:border-b-0">
                    <span class="min-w-0 flex-1"><span class="font-semibold">{{ $rider->student->fullName() }}</span> <span class="text-sm text-muted">· {{ $rider->student->currentEnrolment?->classArm?->displayName() }}</span></span>
                    <span class="text-sm text-muted">{{ $rider->direction->label() }}</span>
                    <form method="POST" action="{{ route('school.transport.riders.destroy', [$route, $rider]) }}" data-confirm="{{ $rider->student->first_name }} stops riding {{ $route->name }}." data-confirm-title="Remove rider?" data-confirm-action="Remove">
                        @csrf
                        @method('DELETE')
                        <button class="grid size-8 place-items-center rounded-lg text-muted hover:bg-danger-50 hover:text-danger" aria-label="Remove {{ $rider->student->first_name }}"><x-lucide-x class="size-4" aria-hidden="true" /></button>
                    </form>
                </div>
            @endforeach
        @empty
            <x-empty-state icon="users" title="No riders yet" body="Add the students who take this bus, with their stop." />
        @endforelse
    </x-card>

    <x-drawer name="add-rider" title="Add a rider" description="A student on another route is moved to this one." :show="$errors->rider->isNotEmpty()">
        <form method="POST" action="{{ route('school.transport.riders.store', $route) }}" class="flex flex-col gap-4" id="add-rider-form">
            @csrf
            <div class="flex flex-col gap-1.5">
                <label for="rider-student" class="text-sm font-semibold">Student</label>
                <select id="rider-student" name="student" class="field" required>
                    <option value="">Choose a student</option>
                    @foreach ($studentOptions as $class => $students)
                        <optgroup label="{{ $class }}">@foreach ($students as $ulid => $name)<option value="{{ $ulid }}">{{ $name }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
                @error('student', 'rider')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
            </div>
            <x-select-field label="Stop" name="stop" :options="array_combine($route->stops ?? [], $route->stops ?? [])" placeholder="Choose a stop" bag="rider" />
            <x-select-field label="Rides" name="direction" :options="$directions" bag="rider" required />
        </form>
        <x-slot:footer><x-button variant="brand" icon="check" form="add-rider-form">Add rider</x-button></x-slot:footer>
    </x-drawer>

    <x-drawer name="route-form" title="Edit route" :show="$errors->route->isNotEmpty()">
        @include('school.transport._route-form', ['route' => $route, 'action' => route('school.transport.update', $route)])
        <x-slot:footer><x-button variant="brand" icon="check" form="route-form">Save route</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
