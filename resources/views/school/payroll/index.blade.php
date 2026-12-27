@php
    use App\Support\Finance\Payroll\PayrollSettings;
    use App\Support\Money;
@endphp

<x-layouts.app title="Payroll">
    <x-page-header kicker="Finance" title="Payroll" description="Prepare monthly pay from salaries on each staff record, with PAYE, pension and NHF worked out, then pay staff and send the remittances.">
        <x-slot:actions>
            @if ($canManage)
                <x-button variant="secondary" icon="percent" type="button" x-data x-on:click="$dispatch('open-drawer', 'payroll-settings')">Deductions</x-button>
            @endif
            <form method="GET">
                <label for="year" class="sr-only">Year</label>
                <select id="year" name="year" class="field w-32 bg-white py-2" x-data x-on:change="$el.form.requestSubmit()">
                    @foreach ($years as $option)
                        <option value="{{ $option }}" @selected($year === (int) $option)>{{ $option }}</option>
                    @endforeach
                </select>
            </form>
            <x-button variant="secondary" icon="file-spreadsheet" :href="route('school.payroll.annual', $year)" download>Annual PAYE return</x-button>
            @if ($canManage && $withSalary > 0)
                <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-payroll')">Prepare payroll</x-button>
            @elseif ($canManage)
                <x-button variant="brand" icon="briefcase" :href="route('school.staff.index')">Set staff salaries</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($withSalary === 0)
        <x-card>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="m-0 text-base font-semibold">Set salaries before preparing payroll</h2>
                    <p class="m-0 mt-1 text-sm text-muted">Open each staff record, edit, and fill in basic salary (plus allowances and deductions if you use them).</p>
                </div>
                <x-button variant="soft" icon="briefcase" :href="route('school.staff.index')">Open staff list</x-button>
            </div>
        </x-card>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-stat-card label="Staff with salary" :value="(string) $withSalary" icon="banknote" tone="naija" hint="Included when you prepare a run" />
        {{-- Salaries are set on each staff record, which a bursar can't open: they get a pointer instead of a link that ends in "no access". --}}
        @can('staff.manage')
            <x-stat-card label="No salary set" :value="(string) $withoutSalary" icon="user-round-x" tone="gold" hint="Skipped until you set basic salary" :href="route('school.staff.index')" />
        @else
            <x-stat-card label="No salary set" :value="(string) $withoutSalary" icon="user-round-x" tone="gold" hint="Skipped until the school admin sets basic salary in Staff" />
        @endcan
        <x-stat-card label="Deductions" :value="collect([$settings->deductPaye ? 'PAYE' : null, $settings->deductPension ? 'Pension' : null, 'NHF'])->filter()->join(' · ')" icon="percent" tone="brand" :hint="$settings->deductPension ? 'Pension '.PayrollSettings::percent($settings->pensionEmployeeRate).' + '.PayrollSettings::percent($settings->pensionEmployerRate).' from the school · NHF for staff who opt in' : 'Pension is off · NHF for staff who opt in'" />
    </div>

    <x-card :padding="false">
        <div class="border-b border-line px-5 py-3">
            <h2 class="m-0 text-base font-semibold">{{ $year }} runs</h2>
            <p class="m-0 mt-0.5 text-sm text-muted">The annual PAYE return for {{ $year }} is due on {{ $annualDue }}.</p>
        </div>
        @if ($runs->isEmpty())
            <x-empty-state icon="banknote" title="No payroll yet this year" body="Set basic salaries on staff records, then prepare a month’s payroll here." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] border-collapse text-left text-[15px]">
                    <thead>
                        <tr class="text-xs font-semibold tracking-[0.05em] text-muted uppercase">
                            <th scope="col" class="px-5 py-3">Month</th>
                            <th scope="col" class="px-3 py-3">Staff</th>
                            <th scope="col" class="px-3 py-3 text-right">Net pay</th>
                            <th scope="col" class="px-3 py-3">Status</th>
                            <th scope="col" class="px-5 py-3"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($runs as $run)
                            <tr @class(['border-t border-line', 'opacity-60' => $run->isVoid()])>
                                <td class="px-5 py-3 font-semibold">{{ $run->label() }}</td>
                                <td class="px-3 py-3 text-sm text-muted">{{ $run->headcount }} · by {{ $run->preparer?->name ?? 'the bursary' }}</td>
                                <td class="px-3 py-3 text-right font-mono font-semibold">{{ Money::format($run->net_total) }}</td>
                                <td class="px-3 py-3"><x-badge :tone="$run->status->tone()">{{ $run->status->label() }}</x-badge></td>
                                <td class="px-5 py-3 text-right">
                                    <x-button variant="ghost" size="sm" icon="arrow-right" :href="route('school.payroll.show', $run)">Open</x-button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    @if ($canManage)
        <x-drawer name="payroll-settings" title="Payroll deductions" description="Applied to each payroll you prepare from now on. Runs already prepared keep their figures." :show="$errors->payrollSettings->isNotEmpty()" width="sm:max-w-lg">
            <form method="POST" action="{{ route('school.payroll.settings') }}" class="flex flex-col gap-4">
                @csrf
                @method('PUT')

                <label class="flex items-start gap-3 rounded-xl border border-line bg-canvas px-4 py-3">
                    <input type="checkbox" name="deduct_paye" value="1" @checked(old('deduct_paye', $settings->deductPaye)) class="mt-1 size-4 rounded border-line accent-brand-600">
                    <span>
                        <span class="block text-sm font-semibold">Deduct PAYE tax</span>
                        <span class="block text-sm text-muted">Worked out on the Nigeria Tax Act 2025 bands. Staff paid ₦70,000 a month or less pay none.</span>
                    </span>
                </label>

                <div class="rounded-xl border border-line px-4 py-3">
                    <div class="text-xs font-semibold tracking-[0.05em] text-muted uppercase">Yearly tax bands</div>
                    <table class="mt-2 w-full text-sm">
                        <tbody>
                            @foreach ($taxBands as $band)
                                <tr>
                                    <td class="py-1">{{ $band['band'] }}</td>
                                    <td class="py-1 text-right font-mono font-semibold">{{ $band['rate'] }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="m-0 mt-2 text-[13px] text-muted">Tax is on gross pay less pension, NHF and rent relief (20% of rent paid, up to ₦500,000 a year).</p>
                </div>

                <label class="flex items-start gap-3 rounded-xl border border-line bg-canvas px-4 py-3">
                    <input type="checkbox" name="deduct_pension" value="1" @checked(old('deduct_pension', $settings->deductPension)) class="mt-1 size-4 rounded border-line accent-brand-600">
                    <span>
                        <span class="block text-sm font-semibold">Deduct pension</span>
                        <span class="block text-sm text-muted">On basic, housing and transport, for staff marked as contributing. You can untick it for each person on their staff record.</span>
                    </span>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <x-field label="Staff share (%)" name="pension_employee_rate" bag="payrollSettings" inputmode="decimal" :value="old('pension_employee_rate', $settings->pensionEmployeeRate)" hint="At least 8%" />
                    <x-field label="School share (%)" name="pension_employer_rate" bag="payrollSettings" inputmode="decimal" :value="old('pension_employer_rate', $settings->pensionEmployerRate)" hint="At least 10%" />
                </div>

                <x-field label="PenCom employer code" name="pencom_code" bag="payrollSettings" :value="old('pencom_code', $pencomCode)" hint="The code you sign in with when you pay pension." />

                <p class="m-0 text-sm text-muted">National Housing Fund (2.5% of basic) is deducted only for staff who opt in on their staff record.</p>

                <x-button variant="brand" size="lg" icon="check">Save deductions</x-button>
            </form>
        </x-drawer>

        <x-drawer name="new-payroll" title="Prepare payroll" description="Pulls active staff who have a basic salary. Amounts are snapped for this month." :show="$errors->isNotEmpty() || request()->boolean('new')" width="sm:max-w-md">
            <form method="POST" action="{{ route('school.payroll.store') }}" class="flex flex-col gap-4">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <x-select-field label="Month" name="month" :options="$monthOptions" :value="old('month', (string) now()->month)" required />
                <x-button variant="brand" size="lg" icon="check">Prepare {{ $year }} payroll</x-button>
            </form>
        </x-drawer>
    @endif
</x-layouts.app>
