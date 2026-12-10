{{-- A school's own public page (admission form, result checker, exam room): the school's name up front, Ta'aleem in the footer. --}}
@props(['title', 'school', 'width' => 'max-w-3xl'])

@php($siteUrl = app(\App\Support\Tenancy\CurrentSchool::class)->run($school, fn () => \App\Support\Schools\SchoolSite::current()->published) && ! in_array('web-page', $school->modulesOff(), true) ? route('site.show', $school) : null)

<x-layouts.base :title="$title.' · '.$school->name">
    <div class="flex min-h-screen flex-col bg-canvas">
        <header class="border-b border-line bg-white">
            <div class="mx-auto flex {{ $width }} items-center gap-4 px-4 py-4 sm:px-6">
                <a href="{{ $siteUrl ?? '#' }}" @class(['flex min-w-0 items-center gap-3', 'pointer-events-none' => ! $siteUrl])>
                    <x-school-crest :school="$school" class="size-11 flex-none rounded-2xl text-base" />
                    <span class="min-w-0">
                        <span class="block truncate text-lg font-bold tracking-[-0.02em]">{{ $school->name }}</span>
                        <span class="block truncate text-sm text-muted">{{ $school->motto ?: trim(($school->lga ? $school->lga.', ' : '').($school->state ?? '')) }}</span>
                    </span>
                </a>
                @if ($siteUrl)
                    <a href="{{ $siteUrl }}" class="ml-auto hidden flex-none items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold text-muted ring-1 ring-line hover:text-ink sm:inline-flex">
                        <x-lucide-school class="size-4" aria-hidden="true" /> School page
                    </a>
                @endif
            </div>
        </header>

        <main class="mx-auto w-full {{ $width }} flex-1 px-4 py-8 sm:px-6 sm:py-10" data-enter>
            {{ $slot }}
        </main>

        <footer class="border-t border-line bg-white">
            <div class="mx-auto flex {{ $width }} flex-wrap items-center justify-between gap-3 px-4 py-4 text-sm text-muted sm:px-6">
                <span>{{ $school->address }}{{ $school->phone ? ' · '.\App\Models\User::displayPhone($school->phone) : '' }}</span>
                <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 hover:text-ink">Powered by <span class="font-semibold text-ink">Ta’aleem</span></a>
            </div>
        </footer>
    </div>
</x-layouts.base>
