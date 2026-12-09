@php
    $today = collect($attendance['week'])->firstWhere('today', true);
    $present = $attendance['students'] - $today['absent'];
    $mostAbsent = max(1, collect($attendance['week'])->max('absent'));
@endphp
<div class="flex w-full flex-col gap-3">
    <div class="grid grid-cols-2 gap-3">
        <div class="rounded-[14px] bg-white p-4">
            <div class="text-xs text-muted">Students present today</div>
            <div class="text-[28px] font-bold tracking-[-0.02em]">{{ round($present / $attendance['students'] * 100) }}%</div>
            <div class="text-xs font-semibold text-brand-600">{{ $present }} of {{ $attendance['students'] }}</div>
        </div>
        <div class="rounded-[14px] bg-white p-4">
            <div class="text-xs text-muted">Staff clocked in by 7:45</div>
            <div class="text-[28px] font-bold tracking-[-0.02em]">{{ $attendance['staffIn'] }} / {{ $attendance['staff'] }}</div>
            <div class="text-xs font-semibold text-danger">{{ $attendance['staff'] - $attendance['staffIn'] }} late arrivals</div>
        </div>
    </div>
    <figure class="m-0 flex flex-col gap-3 rounded-[14px] bg-white p-4">
        <figcaption class="flex flex-wrap items-baseline justify-between gap-2 text-sm font-semibold">
            Students absent this week
            <span class="text-xs font-medium text-muted">Thursday: heavy rain</span>
        </figcaption>
        <div class="flex h-[150px] items-end gap-3">
            @foreach ($attendance['week'] as $day)
                <div class="flex h-full flex-1 flex-col items-center justify-end gap-2">
                    <span class="text-xs font-semibold">{{ $day['absent'] }}</span>
                    <div
                        @class(['w-full rounded-[10px]', 'bg-brand' => $day['today'], 'bg-brand-100' => ! $day['today']])
                        style="height: {{ round($day['absent'] / $mostAbsent * 100) }}%"
                        aria-hidden="true"
                    ></div>
                    <span @class(['text-xs', 'font-semibold text-ink' => $day['today'], 'text-muted' => ! $day['today']])>{{ $day['today'] ? 'Today' : $day['day'] }}</span>
                </div>
            @endforeach
        </div>
    </figure>
</div>
