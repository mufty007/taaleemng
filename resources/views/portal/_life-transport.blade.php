@php($route = $life['transport']->route)
<x-card>
    <div class="flex items-start gap-3">
        <span class="grid size-10 flex-none place-items-center rounded-xl bg-gold-50 text-gold"><x-lucide-bus class="size-5" aria-hidden="true" /></span>
        <div>
            <h2 class="m-0 text-base font-semibold">School bus</h2>
            <p class="m-0 mt-1 text-[15px]">{{ $route->name }}{{ $life['transport']->stop ? ' · stop: '.$life['transport']->stop : '' }}</p>
            <p class="m-0 text-sm text-muted">{{ collect([$route->times(), $life['transport']->direction->label()])->filter()->join(' · ') }}</p>
            @if ($route->driver_name)<p class="m-0 text-sm text-muted">Driver: {{ $route->driver_name }}@if ($route->driver_phone) · <a href="tel:{{ $route->driver_phone }}" class="font-semibold text-brand-600">{{ \App\Models\User::displayPhone($route->driver_phone) ?? $route->driver_phone }}</a>@endif</p>@endif
        </div>
    </div>
</x-card>
