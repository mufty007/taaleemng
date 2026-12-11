{{-- The school's bank account for paying fees by transfer, with the student's admission number as the reference. --}}
@props(['details', 'reference' => null])

<dl {{ $attributes->class(['m-0 grid grid-cols-[auto_minmax(0,1fr)] gap-x-5 gap-y-1.5 rounded-2xl bg-canvas px-4 py-3 text-[15px]']) }}>
    <dt class="text-muted">Bank</dt>
    <dd class="m-0 font-semibold">{{ $details['bank'] }}</dd>
    <dt class="text-muted">Account no.</dt>
    <dd class="m-0 flex items-center gap-2" x-data="{ copied: false }">
        <span class="font-mono font-semibold tracking-wider">{{ $details['number'] }}</span>
        <button type="button" class="text-xs font-semibold text-brand-600 hover:text-ink" x-on:click="navigator.clipboard.writeText(@js($details['number'])); copied = true; setTimeout(() => copied = false, 2000)" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
    </dd>
    <dt class="text-muted">Account name</dt>
    <dd class="m-0 font-semibold">{{ $details['name'] }}</dd>
    @if ($reference)
        <dt class="text-muted">Reference</dt>
        <dd class="m-0 font-mono font-semibold">{{ $reference }}</dd>
    @endif
</dl>
