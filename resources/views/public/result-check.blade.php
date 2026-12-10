<x-layouts.school-public title="Check results" :school="$school" width="max-w-5xl">
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] lg:items-stretch">
        <section class="relative overflow-hidden rounded-3xl bg-ink px-6 py-8 text-white sm:px-9 sm:py-10">
            <div class="pointer-events-none absolute -top-20 -right-20 size-64 rounded-full bg-brand-600/30 blur-2xl" aria-hidden="true"></div>
            <p class="relative m-0 text-sm font-semibold tracking-wide text-white/60 uppercase">Result checker</p>
            <h1 class="relative m-0 mt-2 text-[30px] leading-tight font-bold tracking-[-0.03em] sm:text-[36px]">Check your child’s results</h1>
            <p class="relative m-0 mt-3 max-w-md text-[16px] leading-relaxed text-white/75">You need the result card from the school’s bursary. Scratch it to see the PIN.</p>

            <div class="relative mt-8 max-w-sm -rotate-2 rounded-2xl bg-white p-5 text-ink shadow-2xl" aria-hidden="true" data-float>
                <div class="flex items-baseline justify-between gap-2">
                    <span class="truncate text-sm font-semibold">{{ $school->name }}</span>
                    <span class="font-mono text-xs text-muted">{{ $school->short_code ?: 'SCH' }}-000123</span>
                </div>
                <div class="mt-0.5 text-xs text-muted">Result checker card</div>
                <div class="mt-4 text-xs text-muted">PIN</div>
                <div class="font-mono text-2xl font-bold tracking-[0.14em]">1234 5678 9012</div>
            </div>

            <ul class="relative m-0 mt-8 flex list-none flex-col gap-3 p-0 text-[15px] text-white/80">
                <li class="flex gap-3"><x-lucide-circle-check class="mt-0.5 size-5 flex-none text-naija-50" aria-hidden="true" /> A card works for one child, a few times.</li>
                <li class="flex gap-3"><x-lucide-circle-check class="mt-0.5 size-5 flex-none text-naija-50" aria-hidden="true" /> If results aren’t out yet, your PIN isn’t used up.</li>
                <li class="flex gap-3"><x-lucide-circle-check class="mt-0.5 size-5 flex-none text-naija-50" aria-hidden="true" /> Parents with a portal login can see results there without a card.</li>
            </ul>
        </section>

        <section class="flex flex-col rounded-3xl border border-line bg-white px-6 py-8 shadow-card sm:px-9 sm:py-10">
            <h2 class="m-0 text-xl font-bold tracking-[-0.02em]">Enter the details</h2>
            <p class="m-0 mt-1 text-[15px] text-muted">The admission number is on your child’s report card or ID card.</p>
            <form method="POST" action="{{ route('results.check.submit') }}" class="mt-6 flex flex-col gap-4">
                @csrf
                <x-field label="Admission number" name="admission_no" placeholder="e.g. {{ $school->short_code ?: 'GFA' }}/2024/015" autocomplete="off" autocapitalize="characters" required />
                <x-field label="PIN" name="pin" inputmode="numeric" placeholder="12 digits from the card" autocomplete="off" class="font-mono tracking-[0.08em]" required />
                <x-select-field label="Term" name="term_id" :options="$terms" :value="$currentTerm?->id" required />
                <x-button variant="brand" size="lg" icon="search" class="mt-2">See the report card</x-button>
            </form>
            <div class="mt-auto pt-6">
                <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-brand-600 hover:text-ink"><x-lucide-log-in class="size-4" aria-hidden="true" /> Parent login</a>
            </div>
        </section>
    </div>
</x-layouts.school-public>
