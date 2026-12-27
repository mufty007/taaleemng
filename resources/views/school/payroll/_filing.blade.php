@php
    use App\Enums\RemittanceKind;
    use App\Enums\RemittanceStatus;
    use App\Support\Finance\Payroll\Filing\FilingPartners;
    use App\Support\Money;

    $providers = FilingPartners::pensionProviders();
    $canPractise = FilingPartners::practice() !== null;
@endphp

<x-card :padding="false" id="filing">
    <div class="border-b border-line px-5 py-3">
        <h2 class="m-0 text-base font-semibold">Filing and payment</h2>
        <p class="m-0 mt-0.5 text-sm text-muted">Ta’aleem does not file or pay these for you yet. Pay each one yourself, then record the receipt here.{{ $canPractise ? ' A practice filing checks the details and sends nothing.' : '' }}</p>
    </div>
    <ul class="m-0 list-none divide-y divide-line p-0">
        @foreach ($remittances as $index => $file)
            @php
                $mine = $filings->where('kind', $file->kind)->where('payee', $file->payee);
                $paid = $mine->firstWhere('is_practice', false);
                $practice = $mine->firstWhere('is_practice', true);
                $problems = $file->problems();
                $failed = $errors->remittance->isNotEmpty() && old('kind') === $file->kind->value && old('payee') === $file->payee;
                $isPension = $file->kind === RemittanceKind::Pension;
            @endphp
            <li class="flex flex-col gap-3 px-5 py-4">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="font-semibold">{{ $file->kind->label() }}</span>
                            <span class="font-mono font-semibold">{{ Money::format($file->amount) }}</span>
                            @if ($paid)
                                <x-badge tone="naija">Paid</x-badge>
                            @elseif ($file->dueOn->isBefore(today()))
                                <x-badge tone="danger">Overdue, not recorded as paid</x-badge>
                            @else
                                <x-badge tone="gold">Due {{ $file->dueOn->format('j M Y') }}</x-badge>
                            @endif
                        </div>
                        <p class="m-0 mt-0.5 text-sm text-muted">To {{ $file->payeeLabel() }} · {{ $file->lines->count() }} {{ str('person')->plural($file->lines->count()) }}</p>
                        @if ($paid)
                            <p class="m-0 mt-0.5 text-sm">Paid {{ $paid->paid_on?->format('j M Y') }} by {{ $paid->channel }}, receipt {{ $paid->reference }}.</p>
                            @if ($paid->amount !== $file->amount)
                                <p class="m-0 mt-0.5 text-sm text-danger">The payment on record is {{ Money::format($paid->amount) }}, but the amount is now {{ Money::format($file->amount) }}.</p>
                            @endif
                        @endif
                        @if ($practice)
                            <p class="m-0 mt-0.5 text-sm text-muted">Practice filing on {{ $practice->updated_at->format('j M Y') }}: {{ $practice->status === RemittanceStatus::Accepted ? 'passed ('.$practice->reference.')' : 'not passed' }}. Nothing was sent.</p>
                        @endif
                    </div>
                    @if ($canManage && $canPractise && ! $paid)
                        <form method="POST" action="{{ route('school.payroll.remittances.practice', $run) }}" class="flex-none">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $file->kind->value }}">
                            <input type="hidden" name="payee" value="{{ $file->payee }}">
                            <x-button variant="secondary" size="sm" icon="list-checks">Practice filing</x-button>
                        </form>
                    @endif
                </div>

                @if (! $paid && $problems !== [])
                    <div class="rounded-xl border border-gold-200 bg-gold-50 px-4 py-3 text-sm">
                        <p class="m-0 font-semibold">Fix before you file</p>
                        <ul class="m-0 mt-1 list-disc pl-5">
                            @foreach ($problems as $problem)
                                <li>{{ $problem }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($isPension && ! $paid)
                    <details class="text-sm">
                        <summary class="cursor-pointer font-medium text-brand-600">PenCom-approved providers</summary>
                        <p class="m-0 mt-2 text-muted">Sign in with your PenCom employer code, upload one schedule for all staff, and pay. Check the web address before you sign in.</p>
                        <ul class="m-0 mt-2 flex list-none flex-wrap gap-x-4 gap-y-1 p-0">
                            @foreach ($providers as $name => $url)
                                <li>
                                    @if ($url)
                                        <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="text-brand-600 hover:underline">{{ $name }}</a>
                                    @else
                                        {{ $name }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif

                @if ($canManage)
                    <details class="text-sm" @if ($failed) open @endif>
                        <summary class="cursor-pointer font-medium text-brand-600">{{ $paid ? 'Correct this payment' : 'Record payment' }}</summary>
                        <form method="POST" action="{{ route('school.payroll.remittances.store', $run) }}" class="mt-3 grid gap-3 sm:grid-cols-3">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $file->kind->value }}">
                            <input type="hidden" name="payee" value="{{ $file->payee }}">
                            @foreach ([
                                ['channel', $isPension ? 'Provider' : 'How it was paid', 'text', $paid?->channel],
                                ['reference', 'Receipt number', 'text', $paid?->reference],
                                ['paid_on', 'Date paid', 'date', $paid?->paid_on?->format('Y-m-d')],
                            ] as [$field, $label, $type, $value])
                                <div class="flex flex-col gap-1.5">
                                    <label for="{{ $field }}-{{ $index }}" class="font-semibold">{{ $label }}</label>
                                    <input id="{{ $field }}-{{ $index }}" name="{{ $field }}" type="{{ $type }}" value="{{ $failed ? old($field) : $value }}" class="field" @if ($field === 'channel' && $isPension) list="pension-providers" @endif required>
                                    @if ($failed && $errors->remittance->has($field))
                                        <p class="m-0 font-medium text-danger">{{ $errors->remittance->first($field) }}</p>
                                    @endif
                                </div>
                            @endforeach
                            <div class="sm:col-span-3"><x-button variant="brand" size="sm" icon="check">Save payment</x-button></div>
                        </form>
                    </details>
                @endif
            </li>
        @endforeach
        @foreach ($filings->where('is_practice', false) as $filing)
            @if (! collect($remittances)->contains(fn ($file) => $file->kind === $filing->kind && $file->payee === $filing->payee))
                <li class="px-5 py-4 text-sm">Also on record: {{ $filing->kind->label() }} {{ Money::format($filing->amount) }} to {{ $filing->payee }}, receipt {{ $filing->reference }}. No one on this payroll is under it any more.</li>
            @endif
        @endforeach
    </ul>
    <datalist id="pension-providers">
        @foreach (array_keys($providers) as $name)
            <option value="{{ $name }}"></option>
        @endforeach
    </datalist>
</x-card>
