@php
    $place = trim(($school->lga ? $school->lga.', ' : '').($school->state ? ($school->state === 'FCT' ? 'FCT' : $school->state.' State') : ''), ', ');
    $phone = $school->phone ? \App\Models\User::displayPhone($school->phone) : null;
    $mapLink = $school->address ? 'https://www.google.com/maps/search/?api=1&query='.urlencode($school->address.($place ? ', '.$place : '')) : null;
    $applyUrl = $admissionsSession ? route('apply.show', $school) : null;
    $resultsUrl = $site->showResults ? route('results.check', $school) : null;
    $hasAbout = $site->paragraphs() !== [] || $site->welcomeParagraphs() !== [];
    $photos = $site->photoUrls();
    $nav = array_filter([
        'About' => $hasAbout ? '#about' : null,
        'Classes' => $sections->isNotEmpty() ? '#classes' : null,
        'Admissions' => '#admissions',
        'Photos' => $photos !== [] ? '#photos' : null,
        'Contact' => '#contact',
    ]);
    $actions = array_filter([
        'Call' => $school->phone ? ['tel:'.$school->phone, 'phone'] : null,
        'WhatsApp' => $site->whatsappLink() ? [$site->whatsappLink(), 'message-circle'] : null,
        'Apply' => $applyUrl ? [$applyUrl, 'user-plus'] : null,
        'Log in' => ! $applyUrl ? [route('login'), 'log-in'] : null,
    ]);
    $summary = $site->tagline ?: ($site->paragraphs()[0] ?? $school->name.', '.$place);
@endphp

<x-layouts.base :title="$school->name" :description="\Illuminate\Support\Str::limit($summary, 155)">
    <x-slot:head>
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $school->name }}">
        <meta property="og:description" content="{{ \Illuminate\Support\Str::limit($summary, 155) }}">
        <meta property="og:url" content="{{ url()->current() }}">
        @if ($site->coverUrl() ?? $school->logoUrl())
            <meta property="og:image" content="{{ $site->coverUrl() ?? url($school->logoUrl()) }}">
        @endif
        <meta name="twitter:card" content="{{ $site->coverUrl() ? 'summary_large_image' : 'summary' }}">
    </x-slot:head>

    <div style="{{ $site->themeStyle() }}" class="min-h-screen bg-white pb-20 lg:pb-0">
        @if ($preview)
            <div class="bg-gold-50 px-4 py-2.5 text-center text-sm text-gold">
                <strong>Preview.</strong> Only your school’s admins can see this page until you publish it.
                <a href="{{ route('school.web-page.edit', $school) }}" class="ml-1 font-semibold underline underline-offset-4">Edit the page</a>
            </div>
        @endif

        <header class="sticky top-0 z-40 border-b border-line/70 bg-white/90 backdrop-blur-md">
            <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3 sm:px-6">
                <a href="#top" class="flex min-w-0 items-center gap-3">
                    <x-school-crest :school="$school" class="size-10 flex-none rounded-xl text-sm" />
                    <span class="min-w-0">
                        <span class="block truncate font-bold tracking-[-0.02em]">{{ $school->name }}</span>
                        @if ($place)<span class="block truncate text-xs text-muted">{{ $place }}</span>@endif
                    </span>
                </a>
                <nav class="ml-auto hidden items-center gap-1 lg:flex" aria-label="On this page">
                    @foreach ($nav as $label => $href)
                        <a href="{{ $href }}" class="rounded-lg px-3 py-2 text-sm font-semibold text-muted transition hover:bg-(--school-soft) hover:text-(--school-deep)">{{ $label }}</a>
                    @endforeach
                </nav>
                <div class="ml-auto flex flex-none items-center gap-2 lg:ml-3">
                    <a href="{{ route('login') }}" class="hidden rounded-xl px-3.5 py-2.5 text-sm font-semibold text-ink ring-1 ring-line transition hover:ring-(--school) sm:inline-flex">Log in</a>
                    @if ($applyUrl)
                        <a href="{{ $applyUrl }}" class="inline-flex rounded-xl bg-(--school) px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-(--school-deep)">Apply now</a>
                    @endif
                </div>
            </div>
        </header>

        <main>
            {{-- Hero --}}
            <section id="top" class="relative overflow-hidden bg-(--school-soft)">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true"
                    style="background-image: radial-gradient(color-mix(in oklch, var(--school) 22%, transparent) 1.2px, transparent 1.2px); background-size: 22px 22px; mask-image: linear-gradient(to bottom, black 20%, transparent 85%);"></div>
                <div class="relative mx-auto grid max-w-6xl grid-cols-1 items-center gap-10 px-4 pt-10 pb-20 sm:px-6 sm:pt-14 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] lg:gap-14 lg:pt-20 lg:pb-28" data-enter>
                    <div>
                        @if ($admissionsSession)
                            <a href="#admissions" class="inline-flex items-center gap-2 rounded-full bg-white px-3.5 py-1.5 text-sm font-semibold text-(--school-deep) shadow-sm ring-1 ring-(--school)/15 transition hover:ring-(--school)/40">
                                <span class="relative flex size-2"><span class="absolute inline-flex size-full animate-ping rounded-full bg-(--school) opacity-50"></span><span class="relative inline-flex size-2 rounded-full bg-(--school)"></span></span>
                                Admissions open for {{ $admissionsSession->name }}
                                <x-lucide-arrow-right class="size-3.5" aria-hidden="true" />
                            </a>
                        @endif
                        <h1 class="m-0 mt-5 text-[38px] leading-[1.04] font-bold tracking-[-0.035em] text-balance sm:text-[52px] lg:text-[58px]">{{ $site->tagline ?: 'Welcome to '.$school->name }}</h1>
                        @if ($school->motto)
                            <p class="m-0 mt-5 flex items-center gap-3 text-lg text-ink-700">
                                <span class="h-px w-8 bg-(--school)" aria-hidden="true"></span>
                                <span><span class="sr-only">Our motto: </span>{{ $school->motto }}</span>
                            </p>
                        @endif
                        <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                            @if ($applyUrl)
                                <a href="{{ $applyUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-(--school) px-6 py-3.5 text-base font-semibold text-white transition hover:bg-(--school-deep)">
                                    <x-lucide-user-plus class="size-4" aria-hidden="true" /> Apply for admission
                                </a>
                            @elseif ($site->whatsappLink() || $school->phone)
                                <a href="{{ $site->whatsappLink() ?? 'tel:'.$school->phone }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-(--school) px-6 py-3.5 text-base font-semibold text-white transition hover:bg-(--school-deep)">
                                    <x-lucide-calendar-days class="size-4" aria-hidden="true" /> Book a visit
                                </a>
                            @endif
                            @if ($resultsUrl)
                                <a href="{{ $resultsUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-6 py-3.5 text-base font-semibold text-ink ring-1 ring-line transition hover:ring-(--school)">
                                    <x-lucide-file-text class="size-4 text-(--school)" aria-hidden="true" /> Check results
                                </a>
                            @endif
                        </div>
                    </div>

                    <div class="relative">
                        @if ($site->coverUrl())
                            <img src="{{ $site->coverUrl() }}" alt="{{ $school->name }}" class="aspect-[4/3] w-full rounded-[28px] object-cover shadow-2xl ring-1 ring-black/5">
                        @else
                            <div class="relative grid aspect-[4/3] w-full place-items-center overflow-hidden rounded-[28px] bg-(--school) shadow-2xl" aria-hidden="true">
                                <div class="absolute inset-0 bg-[radial-gradient(circle_at_30%_20%,rgba(255,255,255,0.22),transparent_55%)]"></div>
                                <div class="absolute size-[130%] rounded-full border border-white/10"></div>
                                <div class="absolute size-[95%] rounded-full border border-white/10"></div>
                                <div class="absolute size-[60%] rounded-full border border-white/15"></div>
                                <div @class(['relative grid size-36 place-items-center rounded-[32px] bg-white p-4 shadow-xl sm:size-44', 'sm:-translate-y-[70px]' => (bool) $term])>
                                    <x-school-crest :school="$school" class="size-full rounded-2xl text-4xl" />
                                </div>
                            </div>
                        @endif

                        @if ($term)
                            <div class="relative mt-4 rounded-2xl bg-white p-4 shadow-card ring-1 ring-line sm:absolute sm:bottom-4 sm:left-4 sm:mt-0 sm:w-80 sm:bg-white/95 sm:shadow-xl sm:ring-black/5 sm:backdrop-blur" data-float>
                                <div class="flex items-center gap-2 text-xs font-semibold tracking-wide text-(--school) uppercase"><x-lucide-calendar-days class="size-3.5" aria-hidden="true" /> This term</div>
                                <div class="mt-1 font-bold">{{ $term->name }} · {{ $term->academicSession?->name }}</div>
                                <div class="text-sm text-muted">{{ $term->starts_on?->format('j M') }} to {{ $term->ends_on?->format('j M Y') }}</div>
                                @if ($term->mid_term_starts_on && $term->mid_term_ends_on)
                                    <div class="mt-2 text-sm"><span class="text-muted">Mid-term break:</span> {{ $term->mid_term_starts_on->format('j M') }} to {{ $term->mid_term_ends_on->format('j M') }}</div>
                                @endif
                                @if ($term->next_term_begins_on)
                                    <div class="text-sm"><span class="text-muted">Next term begins:</span> <span class="font-semibold">{{ $term->next_term_begins_on->format('j M Y') }}</span></div>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </section>

            {{-- Facts --}}
            @if ($facts !== [])
                <div class="relative z-10 mx-auto -mt-10 max-w-6xl px-4 sm:px-6">
                    <dl @class(['m-0 grid grid-cols-2 gap-px overflow-hidden rounded-2xl bg-line shadow-card ring-1 ring-line', 'lg:grid-cols-4' => count($facts) === 4, 'lg:grid-cols-3' => count($facts) === 3])>
                        @foreach ($facts as $label => $value)
                            <div class="bg-white px-5 py-4 sm:px-6 sm:py-5">
                                <dt class="text-xs font-semibold tracking-wide text-muted uppercase">{{ $label }}</dt>
                                <dd class="m-0 mt-1 text-[17px] font-bold tracking-[-0.01em] sm:text-lg">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endif

            {{-- About and welcome --}}
            @if ($hasAbout)
                <section id="about" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-16 sm:px-6 lg:py-24" data-reveal>
                    <div @class(['grid grid-cols-1 gap-10', 'lg:grid-cols-[minmax(0,1.1fr)_minmax(0,0.9fr)] lg:gap-16' => $site->paragraphs() !== [] && $site->welcomeParagraphs() !== []])>
                        @if ($site->paragraphs() !== [])
                            <div>
                                <p class="m-0 text-sm font-semibold tracking-wide text-(--school) uppercase">About us</p>
                                <h2 class="m-0 mt-2 text-[30px] leading-tight font-bold tracking-[-0.03em] sm:text-[38px]">Welcome to {{ $school->name }}</h2>
                                <div class="mt-5 flex max-w-2xl flex-col gap-4 text-[17px] leading-relaxed text-ink-700">
                                    @foreach ($site->paragraphs() as $paragraph)
                                        <p class="m-0">{!! nl2br(e($paragraph)) !!}</p>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        @if ($site->welcomeParagraphs() !== [])
                            <figure class="m-0 self-start rounded-[28px] bg-(--school-soft) p-7 sm:p-9">
                                <x-lucide-quote class="size-9 text-(--school)" aria-hidden="true" />
                                <blockquote class="m-0 mt-4 flex flex-col gap-3 text-[18px] leading-relaxed font-medium text-ink">
                                    @foreach ($site->welcomeParagraphs() as $paragraph)
                                        <p class="m-0">{!! nl2br(e($paragraph)) !!}</p>
                                    @endforeach
                                </blockquote>
                                @if ($site->welcomeName)
                                    <figcaption class="mt-7 flex items-center gap-3">
                                        <span class="grid size-12 flex-none place-items-center rounded-full bg-(--school) font-bold text-white" aria-hidden="true">{{ \Illuminate\Support\Str::of($site->welcomeName)->explode(' ')->filter()->reject(fn ($word) => in_array(rtrim($word, '.'), ['Mr', 'Mrs', 'Miss', 'Ms', 'Dr', 'Alhaji', 'Hajiya', 'Mallam', 'Malam', 'Ustadh', 'Chief', 'Prof', 'Engr', 'Pastor', 'Rev'], true))->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('') }}</span>
                                        <span>
                                            <span class="block font-semibold">{{ $site->welcomeName }}</span>
                                            @if ($site->welcomeTitle)<span class="block text-sm text-muted">{{ $site->welcomeTitle }}</span>@endif
                                        </span>
                                    </figcaption>
                                @endif
                            </figure>
                        @endif
                    </div>
                </section>
            @endif

            {{-- Highlights --}}
            @if ($site->highlights !== [])
                <section class="bg-canvas py-16 lg:py-24">
                    <div class="mx-auto max-w-6xl px-4 sm:px-6">
                        <p class="m-0 text-sm font-semibold tracking-wide text-(--school) uppercase">Why families choose us</p>
                        <h2 class="m-0 mt-2 max-w-2xl text-[30px] leading-tight font-bold tracking-[-0.03em] sm:text-[38px]">What your child gets at {{ $school->name }}</h2>
                        <ul class="m-0 mt-10 grid list-none grid-cols-1 gap-4 p-0 sm:grid-cols-2 lg:grid-cols-3" data-stagger>
                            @foreach ($site->highlights as $highlight)
                                <li class="rounded-2xl bg-white p-6 ring-1 ring-line transition hover:-translate-y-0.5 hover:shadow-card">
                                    <span class="grid size-11 place-items-center rounded-xl bg-(--school-soft) text-(--school)">
                                        <x-dynamic-component :component="'lucide-'.\App\Support\Schools\SchoolSite::highlightIcon($highlight)" class="size-5" aria-hidden="true" />
                                    </span>
                                    <p class="m-0 mt-4 text-[17px] leading-snug font-semibold">{{ $highlight }}</p>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif

            {{-- Classes --}}
            @if ($sections->isNotEmpty())
                <section id="classes" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-16 sm:px-6 lg:py-24" data-reveal>
                    <p class="m-0 text-sm font-semibold tracking-wide text-(--school) uppercase">Classes</p>
                    <h2 class="m-0 mt-2 text-[30px] leading-tight font-bold tracking-[-0.03em] sm:text-[38px]">{{ $facts['Classes'] ?? 'Our classes' }}</h2>
                    <div @class(['mt-10 grid grid-cols-1 gap-4 sm:grid-cols-2', 'lg:grid-cols-3' => $sections->count() === 3 || $sections->count() > 4, 'lg:grid-cols-4' => $sections->count() === 4])>
                        @foreach ($sections as $section)
                            <div class="flex flex-col rounded-2xl border border-line p-6">
                                <span class="grid size-11 place-items-center rounded-xl bg-(--school) text-white"><x-dynamic-component :component="'lucide-'.$section['icon']" class="size-5" aria-hidden="true" /></span>
                                <h3 class="m-0 mt-4 text-lg font-bold">{{ $section['label'] }}</h3>
                                <ul class="m-0 mt-3 flex list-none flex-wrap gap-1.5 p-0">
                                    @foreach ($section['levels'] as $level)
                                        <li class="rounded-full bg-chip px-2.5 py-1 text-sm font-medium text-ink-700">{{ $level }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Photos --}}
            @if ($photos !== [])
                <section id="photos" class="mx-auto max-w-6xl scroll-mt-20 px-4 pb-16 sm:px-6 lg:pb-24" x-data="{ open: null, photos: {{ \Illuminate\Support\Js::from($photos) }} }" x-on:keydown.escape.window="open = null">
                    <p class="m-0 text-sm font-semibold tracking-wide text-(--school) uppercase">Photos</p>
                    <h2 class="m-0 mt-2 text-[30px] leading-tight font-bold tracking-[-0.03em] sm:text-[38px]">Life at {{ $school->name }}</h2>
                    <div class="mt-10 grid auto-rows-[150px] grid-cols-2 gap-3 sm:auto-rows-[210px] lg:grid-cols-4">
                        @foreach ($photos as $index => $url)
                            <button type="button" x-on:click="open = {{ $index }}" @class(['group overflow-hidden rounded-2xl bg-chip', 'col-span-2 row-span-2' => $index === 0])>
                                <img src="{{ $url }}" alt="{{ $school->name }}, photo {{ $index + 1 }}" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">
                            </button>
                        @endforeach
                    </div>
                    <div x-show="open !== null" x-cloak x-transition.opacity class="fixed inset-0 z-50 grid place-items-center bg-ink/90 p-4" x-on:click.self="open = null" role="dialog" aria-modal="true" aria-label="Photo">
                        <img :src="photos[open]" alt="{{ $school->name }}" class="max-h-[85vh] max-w-full rounded-2xl object-contain">
                        <button type="button" x-on:click="open = null" class="absolute top-4 right-4 grid size-11 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20" aria-label="Close"><x-lucide-x class="size-5" aria-hidden="true" /></button>
                        <button type="button" x-show="photos.length > 1" x-on:click="open = (open + photos.length - 1) % photos.length" class="absolute left-4 grid size-11 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20" aria-label="Previous photo"><x-lucide-chevron-left class="size-5" aria-hidden="true" /></button>
                        <button type="button" x-show="photos.length > 1" x-on:click="open = (open + 1) % photos.length" class="absolute right-4 grid size-11 place-items-center rounded-full bg-white/10 text-white hover:bg-white/20" aria-label="Next photo"><x-lucide-chevron-right class="size-5" aria-hidden="true" /></button>
                    </div>
                </section>
            @endif

            {{-- Admissions --}}
            <section id="admissions" class="mx-auto max-w-6xl scroll-mt-20 px-4 pb-16 sm:px-6 lg:pb-24" data-reveal>
                <div class="grid grid-cols-1 overflow-hidden rounded-[32px] bg-(--school-deep) text-white lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]">
                    <div class="relative p-8 sm:p-12">
                        <div class="pointer-events-none absolute -top-24 -left-24 size-72 rounded-full bg-white/5" aria-hidden="true"></div>
                        <p class="relative m-0 text-sm font-semibold tracking-wide text-white/70 uppercase">Admissions{{ $admissionsSession ? ' · '.$admissionsSession->name : '' }}</p>
                        <h2 class="relative m-0 mt-2 text-[30px] leading-tight font-bold tracking-[-0.03em] sm:text-[38px]">{{ $admissionsSession ? 'Join our school family' : 'Admissions are closed for now' }}</h2>
                        <p class="relative m-0 mt-4 max-w-md text-[17px] leading-relaxed text-white/80">
                            {{ $admissionsSession ? 'Apply online in about ten minutes. No need to visit first: we’ll guide you through each step.' : 'Call or message us to ask about the next intake, or to visit the school.' }}
                        </p>
                        <div class="relative mt-8 flex flex-col gap-3 sm:flex-row">
                            @if ($applyUrl)
                                <a href="{{ $applyUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-5 py-3.5 font-semibold whitespace-nowrap text-(--school-deep) transition hover:bg-(--school-soft)">Start your application <x-lucide-arrow-right class="size-4" aria-hidden="true" /></a>
                            @endif
                            @if ($site->whatsappLink())
                                <a href="{{ $site->whatsappLink() }}" class="inline-flex items-center justify-center gap-2 rounded-xl px-5 py-3.5 font-semibold whitespace-nowrap text-white ring-1 ring-white/30 transition hover:bg-white/10"><x-lucide-message-circle class="size-4" aria-hidden="true" /> Ask on WhatsApp</a>
                            @elseif ($school->phone)
                                <a href="tel:{{ $school->phone }}" class="inline-flex items-center justify-center gap-2 rounded-xl px-5 py-3.5 font-semibold whitespace-nowrap text-white ring-1 ring-white/30 transition hover:bg-white/10"><x-lucide-phone class="size-4" aria-hidden="true" /> Call {{ $phone }}</a>
                            @endif
                        </div>
                    </div>
                    <ol class="m-0 grid list-none grid-cols-1 gap-px bg-white/10 p-0 sm:grid-cols-2">
                        @foreach ([
                            ['Apply online', 'Fill in the form with your child’s details and the class they’re joining.'],
                            ['Meet the school', 'We invite your child for an entrance test or a chat, at the school or online.'],
                            ['Get your letter', 'Accept the admission offer online and see the first term’s fees.'],
                            ['Start school', 'Your child resumes with their class, and you get a parent login.'],
                        ] as $step => [$title, $body])
                            <li class="bg-(--school-deep) p-7 sm:p-8">
                                <span class="grid size-9 place-items-center rounded-full bg-white/10 font-mono text-sm font-bold">{{ $step + 1 }}</span>
                                <h3 class="m-0 mt-4 text-lg font-bold">{{ $title }}</h3>
                                <p class="m-0 mt-1.5 text-[15px] leading-relaxed text-white/75">{{ $body }}</p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            {{-- For parents --}}
            <section class="mx-auto max-w-6xl px-4 pb-16 sm:px-6 lg:pb-24" data-reveal>
                <h2 class="m-0 text-[26px] leading-tight font-bold tracking-[-0.03em] sm:text-[30px]">Already a parent here?</h2>
                <div @class(['mt-6 grid grid-cols-1 gap-4', 'md:grid-cols-2' => (bool) $resultsUrl])>
                    @if ($resultsUrl)
                        <a href="{{ $resultsUrl }}" class="group flex items-start gap-4 rounded-2xl border border-line p-6 transition hover:border-(--school) hover:shadow-card">
                            <span class="grid size-12 flex-none place-items-center rounded-xl bg-(--school-soft) text-(--school)"><x-lucide-ticket class="size-5" aria-hidden="true" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-lg font-bold">Check results with a PIN</span>
                                <span class="mt-1 block text-[15px] text-muted">Type your child’s admission number and the PIN from your result card.</span>
                            </span>
                            <x-lucide-arrow-up-right class="size-5 flex-none text-muted transition group-hover:text-(--school)" aria-hidden="true" />
                        </a>
                    @endif
                    <a href="{{ route('login') }}" class="group flex items-start gap-4 rounded-2xl border border-line p-6 transition hover:border-(--school) hover:shadow-card">
                        <span class="grid size-12 flex-none place-items-center rounded-xl bg-(--school-soft) text-(--school)"><x-lucide-smartphone class="size-5" aria-hidden="true" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-lg font-bold">Parents’ portal</span>
                            <span class="mt-1 block text-[15px] text-muted">See report cards, attendance and fees{{ $onlinePayments ? ', and pay online' : '' }}. Log in with the phone number the school has for you.</span>
                        </span>
                        <x-lucide-arrow-up-right class="size-5 flex-none text-muted transition group-hover:text-(--school)" aria-hidden="true" />
                    </a>
                </div>
            </section>

            {{-- Contact --}}
            <section id="contact" class="scroll-mt-20 bg-ink text-white">
                <div class="mx-auto grid max-w-6xl grid-cols-1 gap-10 px-4 py-16 sm:px-6 md:grid-cols-2 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1fr)] lg:py-20">
                    <div>
                        <h2 class="m-0 text-[30px] leading-tight font-bold tracking-[-0.03em] sm:text-[36px]">Come and see us</h2>
                        <p class="m-0 mt-3 max-w-sm text-[17px] leading-relaxed text-white/70">We’d love to show you around. Call or send a message to book a visit.</p>
                    </div>
                    <div class="flex flex-col gap-4">
                        <h3 class="m-0 text-xs font-semibold tracking-wide text-white/50 uppercase">Talk to us</h3>
                        @if ($phone)
                            <a href="tel:{{ $school->phone }}" class="flex items-center gap-3 text-lg font-semibold hover:text-(--school-soft)"><x-lucide-phone class="size-5 text-white/60" aria-hidden="true" /> {{ $phone }}</a>
                        @endif
                        @if ($site->whatsappLink())
                            <a href="{{ $site->whatsappLink() }}" target="_blank" rel="noopener" class="flex items-center gap-3 text-lg font-semibold hover:text-(--school-soft)"><x-lucide-message-circle class="size-5 text-white/60" aria-hidden="true" /> WhatsApp us</a>
                        @endif
                        @if ($school->email)
                            <a href="mailto:{{ $school->email }}" class="flex items-center gap-3 font-semibold break-all hover:text-(--school-soft)"><x-lucide-mail class="size-5 flex-none text-white/60" aria-hidden="true" /> {{ $school->email }}</a>
                        @endif
                        @if ($site->hours)
                            <p class="m-0 flex items-start gap-3 text-white/80"><x-lucide-clock class="mt-0.5 size-5 flex-none text-white/60" aria-hidden="true" /> {{ $site->hours }}</p>
                        @endif
                    </div>
                    @if ($school->address)
                        <div class="flex flex-col gap-4">
                            <h3 class="m-0 text-xs font-semibold tracking-wide text-white/50 uppercase">Find us</h3>
                            <p class="m-0 flex items-start gap-3 text-[17px] leading-relaxed"><x-lucide-map-pin class="mt-1 size-5 flex-none text-white/60" aria-hidden="true" /> <span>{{ $school->address }}@if ($place)<br><span class="text-white/60">{{ $place }}</span>@endif</span></p>
                            @if ($mapLink)
                                <a href="{{ $mapLink }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 self-start rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-ink transition hover:bg-(--school-soft)"><x-lucide-navigation class="size-4" aria-hidden="true" /> Open in Google Maps</a>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="border-t border-white/10">
                    <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-5 text-sm text-white/50 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <span>© {{ now()->year }} {{ $school->name }}</span>
                        <a href="{{ route('home') }}" class="hover:text-white">Powered by <span class="font-semibold text-white/80">Ta’aleem</span></a>
                    </div>
                </div>
            </section>
        </main>

        {{-- Quick actions on phones --}}
        @if ($actions !== [])
            <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 px-3 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur-md lg:hidden" aria-label="Quick actions">
                <div @class(['grid gap-2', 'grid-cols-3' => count($actions) === 3, 'grid-cols-2' => count($actions) === 2, 'grid-cols-1' => count($actions) === 1])>
                    @foreach ($actions as $label => [$href, $icon])
                        <a href="{{ $href }}" @class(['flex items-center justify-center gap-2 rounded-xl py-3 text-sm font-semibold', 'bg-(--school) text-white' => $loop->last, 'bg-(--school-soft) text-(--school-deep)' => ! $loop->last])>
                            <x-dynamic-component :component="'lucide-'.$icon" class="size-4" aria-hidden="true" /> {{ $label }}
                        </a>
                    @endforeach
                </div>
            </nav>
        @endif
    </div>
</x-layouts.base>
