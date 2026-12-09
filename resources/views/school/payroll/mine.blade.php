@php
    use App\Support\Money;
@endphp

<x-layouts.app title="My payslips">
    <x-page-header kicker="{{ $staff->fullName() }}" title="My payslips" description="Your payslips show here once the bursary marks your pay as paid. Print one, or download it as a PDF for your bank." />

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 [&>*:first-child]:col-span-2 sm:[&>*:first-child]:col-span-1">
        <x-stat-card label="Net pay this year" :value="$yearToDate['net']" icon="banknote" tone="naija" />
        <x-stat-card label="Gross this year" :value="$yearToDate['gross']" icon="arrow-up-right" tone="brand" />
        <x-stat-card label="Deductions this year" :value="$yearToDate['deductions']" icon="minus" tone="gold" :hint="'PAYE '.$yearToDate['paye'].' · into your pension '.$yearToDate['pension']" />
    </section>

    <x-card :padding="false">
        @if ($lines->isEmpty())
            <x-empty-state icon="banknote" title="No payslips yet" body="When the bursary pays a month’s salary and marks it paid, its payslip appears here." />
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($lines as $line)
                    <li class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3.5 last:border-b-0">
                        <span class="grid size-10 flex-none place-items-center rounded-xl bg-naija-50 text-naija-700"><x-lucide-receipt-text class="size-5" aria-hidden="true" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold">{{ $line->run->label() }}</div>
                            <div class="text-sm text-muted">Paid {{ $line->paid_at->format('j M Y') }} · gross {{ Money::format($line->gross()) }} · deductions {{ Money::format($line->deductions) }}</div>
                        </div>
                        <div class="text-right font-mono text-lg font-bold tabular-nums">{{ Money::format($line->net_pay) }}</div>
                        <div class="flex gap-1">
                            <a href="{{ route('school.my-payslips.show', $line) }}" target="_blank" rel="noopener" class="grid size-10 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" title="View and print" aria-label="View the {{ $line->run->label() }} payslip"><x-lucide-printer class="size-4" aria-hidden="true" /></a>
                            <a href="{{ route('school.my-payslips.pdf', $line) }}" download class="grid size-10 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" title="Download PDF" aria-label="Download the {{ $line->run->label() }} payslip as a PDF"><x-lucide-file-down class="size-4" aria-hidden="true" /></a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</x-layouts.app>
