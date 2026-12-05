<x-layouts.app title="School bus">
    <x-page-header kicker="School life" title="School bus" description="Routes, stops and the students who ride each one.">
        <x-slot:actions>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'route-form')">Add a route</x-button>
        </x-slot:actions>
    </x-page-header>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Routes" :value="$stats['routes']" icon="bus" tone="gold" />
        <x-stat-card label="Riders" :value="number_format($stats['riders'])" icon="users" tone="sky" />
        <x-stat-card label="Seats" :value="$stats['seats'] ? number_format($stats['seats']) : '—'" :hint="$stats['seats'] ? max(0, $stats['seats'] - $stats['riders']).' free' : 'Set seats on each route'" icon="armchair" />
        <x-stat-card label="Stops" :value="number_format($stats['stops'])" icon="map-pin" tone="naija" />
    </section>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($routes as $route)
            <a href="{{ route('school.transport.show', $route) }}" class="flex flex-col gap-2 rounded-2xl border border-line bg-white p-5 transition hover:border-brand hover:shadow-card">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="m-0 text-lg font-semibold">{{ $route->name }}</h2>
                    <span class="grid size-10 flex-none place-items-center rounded-xl bg-gold-50 text-gold"><x-lucide-bus class="size-5" aria-hidden="true" /></span>
                </div>
                <p class="m-0 text-sm text-muted">{{ collect([$route->vehicle, $route->driver_name, $route->times()])->filter()->join(' · ') ?: 'No details yet' }}</p>
                @if ($route->capacity)
                    <x-report.meter :value="min(100, (int) round($route->riders_count / $route->capacity * 100))" tone="brand" />
                @endif
                <p class="m-0 text-sm">{{ count($route->stops ?? []) }} {{ str('stop')->plural(count($route->stops ?? [])) }} · <span class="font-semibold">{{ $route->riders_count }}</span>{{ $route->capacity ? ' of '.$route->capacity.' seats' : ' '.str('rider')->plural($route->riders_count) }}{{ $route->fee ? ' · '.\App\Support\Money::format($route->fee).' a term' : '' }}</p>
            </a>
        @empty
            <x-card class="md:col-span-2 xl:col-span-3"><x-empty-state icon="bus" title="No bus routes yet" body="Add each route with its stops in order, then add the students who ride it." /></x-card>
        @endforelse
    </div>

    <x-drawer name="route-form" title="Add a route" :show="$errors->route->isNotEmpty()">
        @include('school.transport._route-form', ['route' => null, 'action' => route('school.transport.store')])
        <x-slot:footer><x-button variant="brand" icon="check" form="route-form">Add route</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
