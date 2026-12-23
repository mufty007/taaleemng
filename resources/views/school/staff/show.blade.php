<x-layouts.app :title="$staff->fullName()">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.staff.index') }}" class="hover:text-ink">Staff</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $staff->fullName() }}</span>
    </div>

    <x-credentials />

    <div class="flex flex-wrap items-center gap-5 rounded-3xl border border-line bg-white p-6" data-enter>
        @can('staff.manage')
            <x-photo-upload :person="$staff" :action="route('school.staff.photo', $staff)" :name="$staff->fullName()" />
        @else
            <x-avatar :person="$staff" class="size-20 rounded-3xl text-2xl" />
        @endcan
        <div class="min-w-0 flex-1">
            <h1 class="m-0 text-[28px] leading-tight font-bold tracking-[-0.03em]">{{ $staff->fullName() }}</h1>
            <div class="mt-1.5 flex flex-wrap items-center gap-2 text-[15px] text-muted">
                <span>{{ $staff->designation }}</span>
                <span aria-hidden="true">·</span>
                <span class="font-mono">{{ $staff->staff_no }}</span>
                <x-badge :tone="$staff->status === \App\Enums\StaffStatus::Active ? 'naija' : 'neutral'">{{ $staff->status->label() }}</x-badge>
            </div>
        </div>
        @can('update', $staff)
            <x-button variant="soft" icon="pencil" :href="route('school.staff.edit', $staff)">Edit</x-button>
        @endcan
    </div>

    <x-tabs
        :tabs="array_filter([
            'teaching' => ['label' => 'Teaching', 'count' => $staff->formClasses->count() + $staff->classSubjects->count()],
            'details' => 'Details',
            'pay' => $canSeePay ? 'Pay' : null,
            'login' => 'Login',
        ])"
        label="Staff sections"
    >
        <x-tab name="teaching">
            <x-card :padding="false">
                <h2 class="m-0 border-b border-line px-6 py-4 text-lg font-semibold">Teaching this session</h2>
                @if ($staff->formClasses->isEmpty() && $staff->classSubjects->isEmpty())
                    <x-empty-state icon="book-open" title="No classes assigned" body="Assign subjects from each class’s page." />
                @else
                    <ul class="m-0 list-none p-0">
                        @foreach ($staff->formClasses as $formClass)
                            <li class="flex items-center justify-between gap-3 border-b border-line px-6 py-3">
                                <span class="font-semibold">{{ $formClass->displayName() }}</span>
                                <x-badge tone="brand">Form teacher</x-badge>
                            </li>
                        @endforeach
                        @foreach ($staff->classSubjects->sortBy(fn ($classSubject) => sprintf('%03d', $classSubject->classArm->level->position).$classSubject->classArm->name) as $classSubject)
                            <li class="flex items-center justify-between gap-3 border-b border-line px-6 py-3 last:border-b-0">
                                <span class="font-medium">{{ $classSubject->subject->name }}</span>
                                <span class="text-sm text-muted">{{ $classSubject->classArm->displayName() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </x-tab>

        <x-tab name="details" class="max-w-2xl">
            <x-card>
                <h2 class="m-0 mb-4 text-lg font-semibold">Details</h2>
                <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-3 text-[15px]">
                    <dt class="text-muted">Phone</dt>
                    <dd class="m-0 font-medium">{{ $staff->phone ?? '—' }}</dd>
                    <dt class="text-muted">Email</dt>
                    <dd class="m-0 truncate font-medium">{{ $staff->email ?? '—' }}</dd>
                    <dt class="text-muted">Department</dt>
                    <dd class="m-0 font-medium">{{ $staff->department ?? '—' }}</dd>
                    <dt class="text-muted">Employment</dt>
                    <dd class="m-0 font-medium">{{ $staff->employment_type->label() }}</dd>
                    <dt class="text-muted">Joined</dt>
                    <dd class="m-0 font-medium">{{ $staff->date_employed?->format('j M Y') ?? '—' }}</dd>
                    <dt class="text-muted">Qualification</dt>
                    <dd class="m-0 font-medium">{{ $staff->qualification ?? '—' }}</dd>
                    <dt class="text-muted">NIN</dt>
                    <dd class="m-0 font-medium">{{ $staff->nin ?? 'Not recorded' }}</dd>
                    <dt class="text-muted">State of residence</dt>
                    <dd class="m-0 font-medium">{{ $staff->state_of_residence ?? 'Not recorded' }}</dd>
                </dl>
            </x-card>
        </x-tab>

        @if ($canSeePay)
            <x-tab name="pay" class="max-w-2xl">
                <x-card>
                    <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="m-0 text-lg font-semibold">Pay each month</h2>
                        @if ($pay)
                            <span class="text-sm text-muted">From the figures on file today</span>
                        @endif
                    </div>
                    @if (! $pay)
                        <p class="m-0 text-[15px] text-muted">No basic salary is set, so payroll skips them.</p>
                    @else
                        <dl class="m-0 grid grid-cols-[minmax(0,1fr)_auto] gap-x-6 gap-y-2.5 text-[15px]">
                            <dt class="text-muted">Basic salary</dt>
                            <dd class="m-0 text-right font-mono">{{ \App\Support\Money::format($pay->basic) }}</dd>
                            @if ($pay->housing > 0)
                                <dt class="text-muted">Housing allowance</dt>
                                <dd class="m-0 text-right font-mono">{{ \App\Support\Money::format($pay->housing) }}</dd>
                            @endif
                            @if ($pay->transport > 0)
                                <dt class="text-muted">Transport allowance</dt>
                                <dd class="m-0 text-right font-mono">{{ \App\Support\Money::format($pay->transport) }}</dd>
                            @endif
                            @if ($pay->otherAllowances > 0)
                                <dt class="text-muted">Other allowances</dt>
                                <dd class="m-0 text-right font-mono">{{ \App\Support\Money::format($pay->otherAllowances) }}</dd>
                            @endif
                            <dt class="border-t border-line pt-2.5 font-semibold">Gross pay</dt>
                            <dd class="m-0 border-t border-line pt-2.5 text-right font-mono font-semibold">{{ \App\Support\Money::format($pay->gross()) }}</dd>
                            <dt class="text-muted">PAYE tax</dt>
                            <dd class="m-0 text-right font-mono text-danger">−{{ \App\Support\Money::format($pay->paye) }}</dd>
                            @if ($pay->pensionEmployee > 0)
                                <dt class="text-muted">Pension ({{ \App\Support\Finance\Payroll\PayrollSettings::percent($payrollSettings->pensionEmployeeRate) }})</dt>
                                <dd class="m-0 text-right font-mono text-danger">−{{ \App\Support\Money::format($pay->pensionEmployee) }}</dd>
                            @endif
                            @if ($pay->nhf > 0)
                                <dt class="text-muted">National Housing Fund</dt>
                                <dd class="m-0 text-right font-mono text-danger">−{{ \App\Support\Money::format($pay->nhf) }}</dd>
                            @endif
                            @if ($pay->otherDeductions > 0)
                                <dt class="text-muted">Other deductions</dt>
                                <dd class="m-0 text-right font-mono text-danger">−{{ \App\Support\Money::format($pay->otherDeductions) }}</dd>
                            @endif
                            <dt class="border-t border-line pt-2.5 text-base font-bold">Net pay</dt>
                            <dd class="m-0 border-t border-line pt-2.5 text-right font-mono text-base font-bold text-brand-700">{{ \App\Support\Money::format($pay->net()) }}</dd>
                        </dl>
                        @if ($pay->pensionEmployer > 0)
                            <p class="m-0 mt-4 rounded-xl bg-brand-50 px-4 py-3 text-sm">The school adds {{ \App\Support\Money::format($pay->pensionEmployer) }} to their pension, so they cost {{ \App\Support\Money::format($pay->employerCost()) }} a month.</p>
                        @endif

                        <dl class="m-0 mt-5 grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-3 border-t border-line pt-5 text-[15px]">
                            <dt class="text-muted">Tax ID</dt>
                            <dd class="m-0 font-medium">{{ $staff->tax_id ?? 'Not recorded' }}</dd>
                            <dt class="text-muted">Pension</dt>
                            <dd class="m-0 font-medium">{{ $staff->pays_pension ? (($staff->pension_pin ?? 'No RSA PIN yet').($staff->pension_administrator ? ' · '.$staff->pension_administrator : '')) : 'Not on the pension scheme' }}</dd>
                            <dt class="text-muted">NHF</dt>
                            <dd class="m-0 font-medium">{{ $staff->pays_nhf ? ($staff->nhf_number ?? 'Contributes · no NHF number yet') : 'Does not contribute' }}</dd>
                            @if ($staff->annual_rent > 0)
                                <dt class="text-muted">Rent declared</dt>
                                <dd class="m-0 font-medium">{{ \App\Support\Money::format($staff->annual_rent) }} a year</dd>
                            @endif
                            <dt class="text-muted">Bank</dt>
                            <dd class="m-0 font-medium">{{ $staff->bank_name ? $staff->bank_name.($staff->bank_account_number ? ' · '.$staff->bank_account_number : '') : '—' }}</dd>
                        </dl>
                    @endif
                </x-card>
            </x-tab>
        @endif

        <x-tab name="login" class="max-w-2xl">
            <x-card>
                <h2 class="m-0 mb-4 text-lg font-semibold">Login</h2>
                @if ($staff->user)
                    <p class="m-0 text-[15px]">
                        {{ $staff->user->last_login_at ? 'Last logged in '.$staff->user->last_login_at->diffForHumans() : 'Has not logged in yet' }}
                    </p>
                    @if ($staff->user->email && ! $staff->user->last_login_at)
                        @can('users.manage')
                            <form method="POST" action="{{ route('school.members.invite', $staff->user->ulid) }}" class="mt-4">
                                @csrf
                                <x-button variant="soft" size="sm" icon="mail">Email a sign-in link</x-button>
                            </form>
                        @endcan
                    @endif
                @else
                    <p class="m-0 text-[15px] text-muted">No login</p>
                @endif
            </x-card>
        </x-tab>
    </x-tabs>
</x-layouts.app>
