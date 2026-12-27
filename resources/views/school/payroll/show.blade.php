@php
    use App\Support\Money;
@endphp

<x-layouts.app :title="$run->label().' payroll'">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.payroll.index') }}" class="hover:text-ink">Payroll</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $run->label() }}</span>
    </div>

    <x-page-header kicker="Finance" :title="$run->label().' payroll'" :description="$run->headcount.' staff · prepared by '.($run->preparer?->name ?? 'the bursary').($run->isVoid() ? ' · Voided: '.$run->void_reason : '')">
        <x-slot:actions>
            <x-badge :tone="$run->status->tone()">{{ $run->status->label() }}</x-badge>
            <x-button variant="secondary" icon="printer" :href="route('school.payroll.sheet', $run)" target="_blank">Print sheet</x-button>
            <x-button variant="secondary" icon="file-down" :href="route('school.payroll.pdf', $run)" download>All payslips (PDF)</x-button>
            @if (! $run->isVoid())
                <x-button variant="secondary" icon="landmark" :href="route('school.payroll.bank-file', $run)" download>Bank payment file</x-button>
            @endif
            @if ($canManage && ! $run->isVoid() && $withEmail > 0)
                <form method="POST" action="{{ route('school.payroll.email', $run) }}" data-confirm="Email {{ $withEmail }} {{ str('payslip')->plural($withEmail) }} to staff as PDFs?">
                    @csrf
                    <x-button variant="secondary" icon="mail">Email payslips</x-button>
                </form>
            @endif
            @if ($canManage && ! $run->isVoid() && ! $run->isPaid())
                <form method="POST" action="{{ route('school.payroll.paid', $run) }}">
                    @csrf
                    <x-button variant="brand" icon="check">Mark all paid</x-button>
                </form>
                <x-button variant="ghost" icon="ban" type="button" x-data x-on:click="$dispatch('open-drawer', 'void-payroll')">Void</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
        <x-stat-card label="Gross pay" :value="Money::format($run->gross_total)" icon="arrow-up-right" tone="brand" />
        <x-stat-card label="Deductions" :value="Money::format($run->deductions_total)" icon="minus" tone="gold" />
        <x-stat-card label="Net to pay" :value="Money::format($run->net_total)" icon="banknote" tone="naija" />
        <x-stat-card label="Cost to the school" :value="Money::format($run->employerCost())" icon="building-2" tone="brand" :hint="$run->pension_employer_total > 0 ? 'Gross pay plus '.Money::format($run->pension_employer_total).' school pension' : 'Gross pay'" />
    </div>

    @php
        $namedGaps = $namedGaps ?? ['bank' => [], 'tax_id' => [], 'nin' => [], 'state' => [], 'pension_pin' => [], 'nhf_number' => []];
        $gapNotes = array_filter([
            $namedGaps['bank'] !== [] ? implode(', ', $namedGaps['bank']).' '.(count($namedGaps['bank']) === 1 ? 'has' : 'have').' no bank or account number (left out of the bank file)' : null,
            $namedGaps['tax_id'] !== [] ? implode(', ', $namedGaps['tax_id']).' '.(count($namedGaps['tax_id']) === 1 ? 'has' : 'have').' PAYE but no tax ID' : null,
            ($namedGaps['nin'] ?? []) !== [] ? implode(', ', $namedGaps['nin']).' '.(count($namedGaps['nin']) === 1 ? 'has' : 'have').' PAYE but no NIN' : null,
            ($namedGaps['state'] ?? []) !== [] ? implode(', ', $namedGaps['state']).' '.(count($namedGaps['state']) === 1 ? 'has' : 'have').' PAYE but no state of residence' : null,
            $namedGaps['pension_pin'] !== [] ? implode(', ', $namedGaps['pension_pin']).' '.(count($namedGaps['pension_pin']) === 1 ? 'has' : 'have').' pension but no RSA PIN' : null,
            $namedGaps['nhf_number'] !== [] ? implode(', ', $namedGaps['nhf_number']).' '.(count($namedGaps['nhf_number']) === 1 ? 'has' : 'have').' NHF but no NHF number' : null,
        ]);
    @endphp
    @if (! $run->isVoid() && $gapNotes !== [])
        <div class="flex items-start gap-3 rounded-xl border border-gold-200 bg-gold-50 px-4 py-3 text-[15px]" role="status">
            <x-lucide-triangle-alert class="mt-0.5 size-5 shrink-0 text-gold" aria-hidden="true" />
            <div>
                <span class="font-semibold">Some staff records are missing details:</span>
                {{ implode('; ', $gapNotes) }}. A school admin can add them on each staff record. IDs and states added there show in these schedules straight away. Bank details show in the next payroll you prepare.
            </div>
        </div>
    @endif

    @if (! $run->isVoid() && ($run->paye_total + $run->pensionTotal() + $run->nhf_total) > 0)
        <x-card :padding="false">
            <div class="border-b border-line px-5 py-3">
                <h2 class="m-0 text-base font-semibold">Remittances</h2>
                <p class="m-0 mt-0.5 text-sm text-muted">What to pay over after salaries, with the schedule each one needs.</p>
            </div>
            <ul class="m-0 list-none divide-y divide-line p-0">
                @if ($run->paye_total > 0)
                    <li class="flex flex-col gap-2 px-5 py-3.5">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-baseline gap-x-3">
                                    <span class="font-semibold">PAYE tax</span>
                                    <span class="font-mono font-semibold">{{ Money::format($run->paye_total) }}</span>
                                </div>
                                <p class="m-0 text-sm text-muted">Due {{ $dueDates['paye'] }}. Pay each person’s tax office from their state of residence.</p>
                            </div>
                            <x-button variant="ghost" size="sm" icon="file-spreadsheet" :href="route('school.payroll.schedule', [$run, 'paye'])" download>All states (CSV)</x-button>
                        </div>
                        <ul class="m-0 list-none p-0">
                            @foreach ($payeByState as $row)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-1.5 text-sm">
                                    <span>{{ ucfirst($row['office']) }} · {{ Money::format($row['amount']) }} · {{ $row['staff'] }} {{ str('person')->plural($row['staff']) }}</span>
                                    <x-button variant="ghost" size="sm" icon="file-spreadsheet" :href="route('school.payroll.schedule', [$run, 'paye', 'state' => $row['state']])" download>Schedule (CSV)</x-button>
                                </li>
                            @endforeach
                        </ul>
                    </li>
                @endif
                @if ($run->pensionTotal() > 0)
                    <li class="flex flex-col gap-2 px-5 py-3.5">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-baseline gap-x-3">
                                    <span class="font-semibold">Pension</span>
                                    <span class="font-mono font-semibold">{{ Money::format($run->pensionTotal()) }}</span>
                                </div>
                                <p class="m-0 text-sm text-muted">Due {{ $dueDates['pension'] }}. {{ Money::format($run->pension_employee_total) }} from staff and {{ Money::format($run->pension_employer_total) }} from the school. Upload one schedule for all staff through a PenCom-approved provider.</p>
                            </div>
                            <x-button variant="ghost" size="sm" icon="file-spreadsheet" :href="route('school.payroll.schedule', [$run, 'pension'])" download>One schedule for all staff (CSV)</x-button>
                        </div>
                        <ul class="m-0 list-none p-0">
                            @foreach ($pensionByPfa as $row)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-1.5 text-sm">
                                    <span>{{ $row['administrator'] }} · {{ Money::format($row['amount']) }} · {{ $row['staff'] }} {{ str('person')->plural($row['staff']) }}</span>
                                    <x-button variant="ghost" size="sm" icon="file-spreadsheet" :href="route('school.payroll.schedule', [$run, 'pension', 'pfa' => $row['administrator']])" download>Schedule (CSV)</x-button>
                                </li>
                            @endforeach
                        </ul>
                    </li>
                @endif
                @if ($run->nhf_total > 0)
                    <li class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:gap-6">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-baseline gap-x-3">
                                <span class="font-semibold">National Housing Fund</span>
                                <span class="font-mono font-semibold">{{ Money::format($run->nhf_total) }}</span>
                            </div>
                            <p class="m-0 text-sm text-muted">Due {{ $dueDates['nhf'] }}. To the Federal Mortgage Bank of Nigeria.</p>
                        </div>
                        <x-button variant="ghost" size="sm" icon="file-spreadsheet" :href="route('school.payroll.schedule', [$run, 'nhf'])" download>Schedule (CSV)</x-button>
                    </li>
                @endif
            </ul>
        </x-card>
    @endif

    @if (! $run->isVoid() && $remittances !== [])
        @include('school.payroll._filing')
    @endif

    <x-card :padding="false">
        <div class="border-b border-line px-5 py-3">
            <h2 class="m-0 text-base font-semibold">Payslips</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px] border-collapse text-left text-[15px]">
                <thead>
                    <tr class="text-xs font-semibold tracking-[0.05em] text-muted uppercase">
                        <th scope="col" class="px-5 py-3">Staff</th>
                        <th scope="col" class="px-3 py-3 text-right">Gross</th>
                        <th scope="col" class="px-3 py-3 text-right">PAYE</th>
                        <th scope="col" class="px-3 py-3 text-right">Pension</th>
                        <th scope="col" class="px-3 py-3 text-right">NHF</th>
                        <th scope="col" class="px-3 py-3 text-right">Other</th>
                        <th scope="col" class="px-3 py-3 text-right">Net</th>
                        <th scope="col" class="px-5 py-3 text-right">Pay</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($run->lines as $line)
                        <tr class="border-t border-line">
                            <td class="px-5 py-3">
                                <span class="block font-semibold">{{ $line->staff_name }}</span>
                                <span class="block text-xs text-muted">{{ $line->designation }} · {{ $line->staff_no }}{{ $line->bank_account_number ? ' · '.$line->bank_name.' '.$line->bank_account_number : '' }}</span>
                            </td>
                            <td class="px-3 py-3 text-right font-mono text-sm">{{ Money::format($line->gross()) }}</td>
                            <td class="px-3 py-3 text-right font-mono text-sm">{{ $line->paye ? Money::format($line->paye) : '—' }}</td>
                            <td class="px-3 py-3 text-right font-mono text-sm">{{ $line->pension_employee ? Money::format($line->pension_employee) : '—' }}</td>
                            <td class="px-3 py-3 text-right font-mono text-sm">{{ $line->nhf ? Money::format($line->nhf) : '—' }}</td>
                            <td class="px-3 py-3 text-right font-mono text-sm">{{ $line->other_deductions ? Money::format($line->other_deductions) : '—' }}</td>
                            <td class="px-3 py-3 text-right font-mono font-semibold">{{ Money::format($line->net_pay) }}</td>
                            <td class="px-5 py-3">
                                <div class="flex justify-end gap-1">
                                    @if ($line->emailed_at)
                                        <span class="grid size-9 place-items-center text-naija" title="Emailed {{ $line->emailed_at->format('j M, g:ia') }}"><x-lucide-mail-check class="size-4" aria-hidden="true" /><span class="sr-only">Emailed {{ $line->emailed_at->format('j M') }}</span></span>
                                    @endif
                                    <a href="{{ route('school.payroll.payslip', [$run, $line]) }}" target="_blank" rel="noopener" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" title="Payslip" aria-label="Payslip for {{ $line->staff_name }}"><x-lucide-printer class="size-4" aria-hidden="true" /></a>
                                    <a href="{{ route('school.payroll.payslip.pdf', [$run, $line]) }}" download class="grid size-9 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" title="Download PDF" aria-label="Download {{ $line->staff_name }}’s payslip as a PDF"><x-lucide-file-down class="size-4" aria-hidden="true" /></a>
                                    @if ($canManage && ! $run->isVoid() && ! $line->isPaid())
                                        <form method="POST" action="{{ route('school.payroll.line-paid', [$run, $line]) }}">
                                            @csrf
                                            <button type="submit" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-naija-50 hover:text-naija-700" title="Mark paid" aria-label="Mark {{ $line->staff_name }} paid"><x-lucide-check class="size-4" aria-hidden="true" /></button>
                                        </form>
                                    @elseif ($line->isPaid())
                                        <x-badge tone="naija">Paid</x-badge>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-line font-semibold">
                        <td class="px-5 py-3">Totals</td>
                        <td class="px-3 py-3 text-right font-mono text-sm">{{ Money::format($run->gross_total) }}</td>
                        <td class="px-3 py-3 text-right font-mono text-sm">{{ Money::format($run->paye_total) }}</td>
                        <td class="px-3 py-3 text-right font-mono text-sm">{{ Money::format($run->pension_employee_total) }}</td>
                        <td class="px-3 py-3 text-right font-mono text-sm">{{ Money::format($run->nhf_total) }}</td>
                        <td class="px-3 py-3 text-right font-mono text-sm">{{ Money::format((int) $run->lines->sum('other_deductions')) }}</td>
                        <td class="px-3 py-3 text-right font-mono">{{ Money::format($run->net_total) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-card>

    @if ($canManage && ! $run->isVoid())
        <x-drawer name="void-payroll" title="Void this payroll" description="The run stays on record but you can prepare {{ $run->label() }} again." :show="$errors->voidPayroll->isNotEmpty()" width="sm:max-w-md">
            <form method="POST" action="{{ route('school.payroll.void', $run) }}" class="flex flex-col gap-4">
                @csrf
                <x-field label="Reason" name="reason" bag="voidPayroll" placeholder="e.g. Prepared before salary reviews" required />
                <x-button variant="danger" size="lg" icon="ban">Void payroll</x-button>
            </form>
        </x-drawer>
    @endif
</x-layouts.app>
