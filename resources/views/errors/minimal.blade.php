{{-- Branded layout for Laravel's built-in error pages (404, 403, 419, 429, 500, 503…). --}}
@php
    $code = trim($__env->yieldContent('code'));
    $hints = [
        '404' => 'The page may have moved, or the address may have a typing error.',
        '403' => 'Your account doesn’t have access to this page. Ask your school admin if you need it.',
        '419' => 'The page was open for too long. Go back, refresh it and try again.',
        '429' => 'Too many tries in a short time. Wait a minute, then try again.',
        '500' => 'Something went wrong on our side. Try again in a moment.',
        '503' => 'Ta’aleem is being updated. Please try again in a few minutes.',
    ];
@endphp
<x-layouts.base :title="trim($__env->yieldContent('title'))">
    <main class="grid min-h-screen place-items-center px-4 py-10">
        <div class="flex w-full max-w-lg flex-col items-center gap-5 text-center">
            <a href="{{ url('/') }}" aria-label="{{ config('app.name') }} home"><x-logo /></a>
            <span class="text-[64px] leading-none font-bold tracking-tightest text-brand-600">{{ $code }}</span>
            <h1 class="m-0 text-3xl font-bold tracking-[-0.03em]">@yield('message')</h1>
            <p class="m-0 text-[17px] leading-relaxed text-muted">{{ $hints[$code] ?? 'Please try again.' }}</p>
            <div class="flex flex-wrap justify-center gap-2">
                @auth
                    <x-button variant="brand" :href="route('app')">Back to my school</x-button>
                @else
                    <x-button variant="brand" :href="url('/')">Go to the home page</x-button>
                @endauth
                <x-button variant="secondary" :href="url('/contact')">Contact us</x-button>
            </div>
        </div>
    </main>
</x-layouts.base>
