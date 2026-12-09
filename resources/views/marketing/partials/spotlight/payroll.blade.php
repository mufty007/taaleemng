<div class="w-full overflow-hidden rounded-2xl bg-white text-sm">
    <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-line px-[18px] py-4">
        <div>
            <div class="text-xs text-muted">{{ $payroll['month'] }} payroll · {{ $payroll['staff'] }} staff</div>
            <div class="text-[17px] font-bold">Net pay {{ $payroll['net'] }}</div>
        </div>
        <span class="inline-flex items-center gap-1.5 rounded-[10px] bg-ink px-3 py-2 text-[13px] font-semibold text-white">
            <x-lucide-landmark class="size-4" aria-hidden="true" />
            Bank payment file
        </span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[420px] border-collapse text-left">
            <thead>
                <tr class="text-[11px] font-semibold tracking-[0.05em] text-muted">
                    <th scope="col" class="px-[18px] py-2 font-semibold">STAFF</th>
                    <th scope="col" class="py-2 pr-3 text-right font-semibold">GROSS</th>
                    <th scope="col" class="py-2 pr-3 text-right font-semibold">PAYE</th>
                    <th scope="col" class="py-2 pr-3 text-right font-semibold">PENSION</th>
                    <th scope="col" class="py-2 pr-[18px] text-right font-semibold">NET</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payroll['rows'] as $row)
                    <tr class="border-t border-line">
                        <th scope="row" class="px-[18px] py-2.5 text-left font-normal">
                            <span class="block font-semibold">{{ $row['name'] }}</span>
                            <span class="text-xs text-muted">{{ $row['role'] }}</span>
                        </th>
                        <td class="py-2.5 pr-3 text-right tabular-nums">{{ $row['gross'] }}</td>
                        <td class="py-2.5 pr-3 text-right text-danger tabular-nums">{{ $row['paye'] }}</td>
                        <td class="py-2.5 pr-3 text-right text-danger tabular-nums">{{ $row['pension'] }}</td>
                        <td class="py-2.5 pr-[18px] text-right font-bold tabular-nums">{{ $row['net'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="grid grid-cols-3 gap-px border-t border-line bg-line text-xs">
        <div class="bg-canvas px-[18px] py-3">
            <div class="text-muted">PAYE to remit</div>
            <div class="mt-0.5 text-[13px] font-bold tabular-nums">{{ $payroll['paye'] }}</div>
        </div>
        <div class="bg-canvas px-3 py-3">
            <div class="text-muted">Pension (8% + 10%)</div>
            <div class="mt-0.5 text-[13px] font-bold tabular-nums">{{ $payroll['pension'] }}</div>
        </div>
        <div class="bg-canvas px-3 py-3">
            <div class="text-muted">NHF</div>
            <div class="mt-0.5 text-[13px] font-bold tabular-nums">{{ $payroll['nhf'] }}</div>
        </div>
    </div>
</div>
