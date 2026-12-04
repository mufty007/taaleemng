<form method="POST" action="{{ $action }}" class="flex flex-col gap-4" id="route-form">
    @csrf
    @if ($route) @method('PATCH') @endif
    <x-field label="Route name" name="name" bag="route" :value="$route?->name" placeholder="e.g. Route A: Wuse – Maitama" required />
    <div class="grid grid-cols-2 gap-4">
        <x-field label="Vehicle" name="vehicle" bag="route" :value="$route?->vehicle" placeholder="e.g. Toyota Hiace ABJ 123 XY" />
        <x-field label="Fee per term (₦)" name="fee" bag="route" :value="$route?->fee ? number_format($route->fee / 100) : null" inputmode="decimal" />
        <x-field label="Driver" name="driver_name" bag="route" :value="$route?->driver_name" />
        <x-field label="Driver’s phone" name="driver_phone" type="tel" bag="route" :value="$route?->driver_phone" />
        <x-field label="Morning pick-up" name="morning_time" type="time" bag="route" :value="$route?->morning_time ? substr($route->morning_time, 0, 5) : null" />
        <x-field label="Afternoon drop-off" name="afternoon_time" type="time" bag="route" :value="$route?->afternoon_time ? substr($route->afternoon_time, 0, 5) : null" />
    </div>
    <div class="flex flex-col gap-1.5">
        <label for="route-stops" class="text-sm font-semibold">Stops, in order</label>
        <textarea id="route-stops" name="stops" rows="5" class="field resize-y" placeholder="One per line">{{ old('stops', implode("\n", $route?->stops ?? [])) }}</textarea>
    </div>
</form>
