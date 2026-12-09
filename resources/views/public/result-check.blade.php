<x-layouts.school-public title="Check results" :school="$school" width="max-w-lg">
    <div class="flex flex-col gap-5 rounded-2xl border border-line bg-white px-6 py-8 shadow-card">
        <div>
            <h1 class="m-0 text-[26px] leading-tight font-bold tracking-[-0.03em]">Check results</h1>
            <p class="m-0 mt-1.5 text-[15px] text-muted">Type the student’s admission number and the PIN from your result card. A card works for one student only.</p>
        </div>
        <form method="POST" action="{{ route('results.check.submit') }}" class="flex flex-col gap-4">
            @csrf
            <x-field label="Admission number" name="admission_no" placeholder="e.g. GFA/2024/015" autocomplete="off" required />
            <x-field label="PIN" name="pin" inputmode="numeric" placeholder="12 digits" autocomplete="off" required />
            <x-select-field label="Term" name="term_id" :options="$terms" :value="$currentTerm?->id" required />
            <x-button variant="brand" size="lg" icon="search">See the report card</x-button>
        </form>
        <p class="m-0 text-sm text-muted">No card? Buy one from the school’s bursary. Parents with a portal login can see results there without a PIN.</p>
    </div>
</x-layouts.school-public>
