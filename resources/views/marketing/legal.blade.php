@php
    use App\Support\Marketing\CompanyDetails;

    $title = $page === 'privacy' ? 'Privacy policy' : 'Terms of service';
    $company = [
        'name' => CompanyDetails::legalName(),
        'rcNumber' => CompanyDetails::rcNumber(),
        'address' => CompanyDetails::address(),
        'email' => CompanyDetails::email(),
        'phone' => CompanyDetails::phone(),
    ];
    $who = $company['name'].($company['rcNumber'] ? ' ('.$company['rcNumber'].')' : '');
@endphp

<x-layouts.marketing :title="$title">
    <article class="mx-auto flex max-w-[760px] flex-col gap-6 px-4 pt-16 pb-24 sm:px-6">
        <header class="flex flex-col gap-4" data-enter>
            <div class="kicker">Legal</div>
            <h1 class="m-0 text-[clamp(36px,5vw,56px)] leading-[1.05] font-bold tracking-tightest">{{ $title }}</h1>
            <p class="m-0 text-[15px] text-muted">Last updated {{ CompanyDetails::legalUpdated()->format('j F Y') }}</p>
        </header>

        <div class="legal-copy">
            @include('marketing.legal.'.$page, ['company' => $company, 'who' => $who])

            <h2 id="contact">Contact us</h2>
            <p>
                {{ $who }}@if ($company['address']), {{ $company['address'] }}@endif.
                Email <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a>@if ($company['phone']) or call <a href="{{ $company['phone']['href'] }}">{{ $company['phone']['display'] }}</a>@endif.
            </p>
        </div>

        <nav class="flex flex-wrap gap-3 border-t border-line pt-6 text-[15px]" aria-label="Legal pages">
            <a href="{{ route('privacy') }}" @class(['font-semibold', 'text-ink' => $page === 'privacy', 'text-brand-600 hover:text-ink' => $page !== 'privacy'])>Privacy policy</a>
            <span class="text-line" aria-hidden="true">|</span>
            <a href="{{ route('terms') }}" @class(['font-semibold', 'text-ink' => $page === 'terms', 'text-brand-600 hover:text-ink' => $page !== 'terms'])>Terms of service</a>
        </nav>
    </article>
</x-layouts.marketing>
