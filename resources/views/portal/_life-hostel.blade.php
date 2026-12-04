<x-card>
    <div class="flex items-start gap-3">
        <span class="grid size-10 flex-none place-items-center rounded-xl bg-brand-50 text-brand-600"><x-lucide-bed-double class="size-5" aria-hidden="true" /></span>
        <div>
            <h2 class="m-0 text-base font-semibold">Boarding</h2>
            <p class="m-0 mt-1 text-[15px]">{{ $life['hostel']->room->hostel->name }}, {{ $life['hostel']->room->name }}{{ $life['hostel']->bed ? ', bed '.$life['hostel']->bed : '' }}</p>
            @if ($life['hostel']->room->hostel->warden)<p class="m-0 text-sm text-muted">House: {{ $life['hostel']->room->hostel->warden->fullName() }}</p>@endif
        </div>
    </div>
</x-card>
