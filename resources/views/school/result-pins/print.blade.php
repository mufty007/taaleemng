<x-layouts.print title="Result checker cards" document="Result checker cards" :school="$school" width="max-w-[900px]">
    <x-slot:meta>
        <div class="mt-1.5 text-lg font-bold">Batch {{ $batch }}</div>
        <div class="text-sm text-muted">{{ $pins->count() }} cards · cut along the dashed lines</div>
    </x-slot:meta>

    <div class="mt-4 grid grid-cols-2 gap-3 print:gap-2">
        @foreach ($pins as $pin)
            <div class="break-inside-avoid rounded-xl border border-dashed border-line p-4 text-sm">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="font-semibold">{{ $school->name }}</span>
                    <span class="font-mono text-xs text-muted">{{ $pin->serial }}</span>
                </div>
                <div class="mt-1 text-xs text-muted">Result checker · {{ $pin->term ? $pin->term->name.' · '.$pin->term->academicSession?->name : 'any term' }} · {{ $pin->max_uses }} checks</div>
                <div class="mt-3 text-xs text-muted">PIN</div>
                <div class="font-mono text-xl font-bold tracking-[0.12em]">{{ $pin->formattedPin() }}</div>
                <div class="mt-2 text-xs text-muted">Go to <span class="font-medium text-ink">{{ preg_replace('#^https?://#', '', $checkerUrl) }}</span>, enter the admission number and this PIN.</div>
            </div>
        @endforeach
    </div>
</x-layouts.print>
