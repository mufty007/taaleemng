@php
    $place = trim(($school->lga ? $school->lga.', ' : '').($school->state ? ($school->state === 'FCT' ? 'FCT' : $school->state.' State') : ''), ', ');
    $phone = $school->phone ? \App\Models\User::displayPhone($school->phone) : null;
    $mapLink = $school->address ? 'https://www.google.com/maps/search/?api=1&query='.urlencode($school->address) : null;
@endphp

<x-layouts.school-public title="Welcome" :school="$school" width="max-w-5xl">
    <div class="flex flex-col gap-6 sm:gap-8">
        @if ($preview)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gold-200 bg-gold-50 px-5 py-3 text-[15px] text-gold">
                <span><strong>Preview.</strong> Only your school’s admins can see this page until you publish it.</span>
                <a href="{{ route('school.web-page.edit', $school) }}" class="font-semibold underline underline-offset-4">Edit the page</a>
            </div>
        @endif

        <section class="rounded-3xl bg-ink px-6 py-10 text-white sm:px-10 sm:py-14">
            @if ($place)
                <p class="m-0 inline-flex items-center gap-1.5 text-sm font-semibold text-white/70"><x-lucide-map-pin class="size-4" aria-hidden="true" /> {{ $place }}</p>
            @endif
            <h1 class="m-0 mt-3 max-w-3xl text-[32px] leading-[1.1] font-bold tracking-[-0.03em] text-balance sm:text-[44px]">{{ $site->tagline ?: 'Welcome to '.$school->name }}</h1>
            @if ($school->motto)
                <p class="m-0 mt-3 text-lg text-white/75">“{{ $school->motto }}”</p>
            @endif
            <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                @if ($admissionsOpen)
                    <x-button variant="brand" size="lg" icon="user-plus" :href="route('apply.show', $school)">Apply for admission</x-button>
                @endif
                @if ($site->showResults)
                    <x-button variant="secondary" size="lg" icon="file-text" :href="route('results.check', $school)">Check results</x-button>
                @endif
                <a href="{{ route('login') }}" class="inline-flex items-center justify-center gap-2 rounded-xl px-5 py-3.5 text-base font-semibold text-white ring-1 ring-white/25 transition hover:bg-white/10">
                    <x-lucide-log-in class="size-4" aria-hidden="true" /> Parent & staff login
                </a>
            </div>
        </section>

        @if ($site->paragraphs() !== [] || $site->highlights !== [])
            <div @class(['grid grid-cols-1 gap-6', 'lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]' => $site->paragraphs() !== [] && $site->highlights !== []])>
                @if ($site->paragraphs() !== [])
                    <section class="rounded-2xl border border-line bg-white px-6 py-7 shadow-card sm:px-8">
                        <h2 class="m-0 text-xl font-bold tracking-[-0.02em]">About the school</h2>
                        <div class="mt-3 flex flex-col gap-3 text-[16px] leading-relaxed text-ink-700">
                            @foreach ($site->paragraphs() as $paragraph)
                                <p class="m-0">{!! nl2br(e($paragraph)) !!}</p>
                            @endforeach
                        </div>
                    </section>
                @endif
                @if ($site->highlights !== [])
                    <section class="rounded-2xl border border-line bg-white px-6 py-7 shadow-card sm:px-8">
                        <h2 class="m-0 text-xl font-bold tracking-[-0.02em]">Why families choose us</h2>
                        <ul class="m-0 mt-4 flex list-none flex-col gap-3 p-0">
                            @foreach ($site->highlights as $highlight)
                                <li class="flex gap-3 text-[16px]">
                                    <span class="mt-0.5 grid size-6 flex-none place-items-center rounded-full bg-naija-50 text-naija"><x-lucide-check class="size-3.5" aria-hidden="true" /></span>
                                    {{ $highlight }}
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        @endif

        @if ($sections->isNotEmpty())
            <section>
                <h2 class="m-0 text-xl font-bold tracking-[-0.02em]">Classes</h2>
                <div @class(['mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2', match (min(4, $sections->count())) { 1 => 'sm:grid-cols-1', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4', default => '' }])>
                    @foreach ($sections as $section => $levels)
                        <div class="rounded-2xl border border-line bg-white px-5 py-4">
                            <div class="font-semibold">{{ $section }}</div>
                            <div class="mt-1 text-sm text-muted">{{ count($levels) > 2 ? $levels[0].' to '.$levels[count($levels) - 1] : implode(' and ', $levels) }}</div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="grid grid-cols-1 gap-6 rounded-2xl border border-line bg-white px-6 py-7 shadow-card sm:px-8 md:grid-cols-2">
            <div>
                <h2 class="m-0 text-xl font-bold tracking-[-0.02em]">Visit or get in touch</h2>
                <p class="m-0 mt-2 text-[15px] text-muted">{{ $admissionsOpen ? 'Admissions are open. Call or visit to see the school, or apply online.' : 'Call, message or visit us. We’re happy to answer your questions.' }}</p>
            </div>
            <dl class="m-0 flex flex-col gap-3 text-[15px]">
                @if ($school->address)
                    <div class="flex gap-3"><dt><x-lucide-map-pin class="mt-0.5 size-4 text-muted" aria-label="Address" /></dt><dd class="m-0">{{ $school->address }} @if ($mapLink)<a href="{{ $mapLink }}" target="_blank" rel="noopener" class="ml-1 font-semibold text-brand-600 hover:text-ink">Map</a>@endif</dd></div>
                @endif
                @if ($phone)
                    <div class="flex gap-3"><dt><x-lucide-phone class="mt-0.5 size-4 text-muted" aria-label="Phone" /></dt><dd class="m-0"><a href="tel:{{ $school->phone }}" class="font-semibold hover:text-brand-600">{{ $phone }}</a></dd></div>
                @endif
                @if ($site->whatsappLink())
                    <div class="flex gap-3"><dt><x-lucide-message-circle class="mt-0.5 size-4 text-muted" aria-label="WhatsApp" /></dt><dd class="m-0"><a href="{{ $site->whatsappLink() }}" target="_blank" rel="noopener" class="font-semibold hover:text-brand-600">WhatsApp {{ \App\Models\User::displayPhone($site->whatsapp) }}</a></dd></div>
                @endif
                @if ($school->email)
                    <div class="flex gap-3"><dt><x-lucide-mail class="mt-0.5 size-4 text-muted" aria-label="Email" /></dt><dd class="m-0"><a href="mailto:{{ $school->email }}" class="font-semibold hover:text-brand-600">{{ $school->email }}</a></dd></div>
                @endif
                @if ($site->hours)
                    <div class="flex gap-3"><dt><x-lucide-clock class="mt-0.5 size-4 text-muted" aria-label="Opening hours" /></dt><dd class="m-0">{{ $site->hours }}</dd></div>
                @endif
            </dl>
        </section>
    </div>
</x-layouts.school-public>
