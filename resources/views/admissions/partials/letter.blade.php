{{--
    One admission letter on its own A4 page: letterhead, reference and date, the school's
    wording, the first term's fees and the signature. Used by staff printouts and the
    family's page.
--}}
@php
    $applicant = $letter->applicant;
@endphp

<article class="letter-page mx-auto flex w-full max-w-[210mm] flex-col gap-5 rounded-2xl border border-line bg-white p-[12mm] shadow-card print:rounded-none print:border-0 print:p-0 print:shadow-none">
    <div class="h-1.5 rounded-full bg-gradient-to-r from-brand-700 via-brand to-brand-200" aria-hidden="true"></div>

    <x-print.letterhead :school="$school" document="Offer of admission">
        <div class="mt-1 font-mono text-xs text-muted">Ref: {{ $applicant->application_no }}</div>
        <div class="text-xs text-muted">{{ $letter->date->format('j F Y') }}</div>
    </x-print.letterhead>

    <div class="text-[15px] leading-relaxed">
        <p class="m-0">{{ $applicant->guardian_title ? $applicant->guardian_title.' ' : '' }}{{ $applicant->guardian_first_name }} {{ $applicant->guardian_last_name }}</p>
        @if ($applicant->address)<p class="m-0 text-muted">{{ $applicant->address }}</p>@endif

        <p class="m-0 mt-5">Dear {{ $applicant->guardian_title ? $applicant->guardian_title.' '.$applicant->guardian_last_name : $applicant->guardian_first_name }},</p>

        <h2 class="m-0 mt-4 text-base font-bold tracking-[0.02em] uppercase underline underline-offset-4">Offer of provisional admission: {{ $applicant->fullName() }}</h2>

        @foreach ($letter->paragraphs as $paragraph)
            <p class="m-0 mt-3 whitespace-pre-line">{{ $paragraph }}</p>
        @endforeach
    </div>

    @if ($letter->fees->isNotEmpty())
        <div class="break-inside-avoid">
            <h3 class="m-0 text-sm font-semibold tracking-[0.06em] text-muted uppercase">{{ $letter->feeTerm?->name ?? 'First term' }} fees · {{ $applicant->classLevel->name }}</h3>
            <table class="mt-2 w-full border-collapse text-[14px]">
                <tbody>
                    @foreach ($letter->fees as $fee)
                        <tr class="border-b border-line">
                            <td class="py-1.5">{{ $fee['name'] }}@if ($fee['optional'])<span class="text-xs text-muted"> (optional)</span>@endif</td>
                            <td class="py-1.5 text-right tabular-nums">{{ \App\Support\Money::format($fee['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" class="pt-2 text-left">Total to pay (compulsory items)</th>
                        <td class="pt-2 text-right font-bold tabular-nums">{{ \App\Support\Money::format($letter->total()) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif

    <div class="mt-4 grid grid-cols-2 gap-8 text-[14px] break-inside-avoid">
        <div>
            <p class="m-0">Yours faithfully,</p>
            <div class="mt-10 border-t border-ink pt-1.5">
                <div class="font-semibold">{{ $letter->signatoryName ?: '________________________' }}</div>
                <div class="text-muted">{{ $letter->signatoryTitle }}, {{ $school->name }}</div>
            </div>
        </div>
        <div class="self-end rounded-xl border border-dashed border-line p-3 text-[13px] text-muted">
            <div class="font-semibold text-ink">Acceptance</div>
            @if ($applicant->accepted_at)
                Accepted on {{ $applicant->accepted_at->format('j F Y') }}.
            @else
                Please accept by <span class="font-semibold text-ink">{{ $letter->acceptBy->format('j F Y') }}</span>.
            @endif
        </div>
    </div>

    <x-print.footer>{{ $school->name }} · {{ $applicant->application_no }}</x-print.footer>
</article>
