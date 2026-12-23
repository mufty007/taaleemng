{{-- School census. Shared by the report screen and its printout. --}}
<section class="grid grid-cols-2 gap-3 lg:grid-cols-4 print:grid-cols-4">
    <x-report.stat label="On roll" :value="number_format($stats['on_roll'])" :hint="$stats['boys'].' boys · '.$stats['girls'].' girls'" />
    <x-report.stat label="Staff on roll" :value="number_format($stats['staff'])" hint="Active staff" tone="sky" />
    <x-report.stat label="With a LIN" :value="number_format($stats['with_lin'])" :hint="$stats['without_lin'].' still without a LIN'" tone="naija" />
    <x-report.stat label="DNEMIS school code" :value="$dnemis ?: 'Not set'" :hint="$dnemis ? 'Used on the census file' : 'Add it in School information'" tone="gold" />
</section>

<x-report.panel title="By class" description="Students on roll this session" :padding="false">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[520px] border-collapse text-left text-sm print:min-w-0">
            <thead>
                <tr class="text-xs font-semibold tracking-[0.05em] text-muted uppercase">
                    <th scope="col" class="px-5 py-3">Class</th>
                    <th scope="col" class="px-3 py-3 text-right">Boys</th>
                    <th scope="col" class="px-3 py-3 text-right">Girls</th>
                    <th scope="col" class="px-5 py-3 text-right">Students</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($classes as $row)
                    <tr class="border-t border-line">
                        <th scope="row" class="px-5 py-2.5 text-left font-semibold">{{ $row['class'] }}</th>
                        <td class="px-3 py-2.5 text-right tabular-nums">{{ $row['boys'] }}</td>
                        <td class="px-3 py-2.5 text-right tabular-nums">{{ $row['girls'] }}</td>
                        <td class="px-5 py-2.5 text-right font-semibold tabular-nums">{{ $row['total'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-6 text-muted">No students are enrolled in this session yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-report.panel>
