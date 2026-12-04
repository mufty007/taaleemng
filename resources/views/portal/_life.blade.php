{{-- The portal's "School life" tab: behaviour the school shared, hostel, bus route and library books. --}}
<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
    <x-card :padding="false" class="lg:col-span-2">
        <h2 class="m-0 border-b border-line px-5 py-3.5 text-base font-semibold">Merits and notes from school</h2>
        @forelse ($life['behaviour'] as $record)
            <div class="flex items-start gap-3 border-b border-line px-5 py-3 last:border-b-0">
                <span @class(['grid size-9 flex-none place-items-center rounded-xl', 'bg-naija-50 text-naija-700' => $record->points > 0, 'bg-danger-50 text-danger' => $record->points <= 0])>
                    <x-dynamic-component :component="'lucide-'.$record->kind->icon()" class="size-[18px]" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">{{ $record->category->label() }} <span class="font-normal text-muted">· {{ $record->occurred_on->format('j M Y') }}</span></div>
                    <p class="m-0 mt-0.5 text-[15px] whitespace-pre-line">{{ $record->description }}</p>
                    @if ($record->action)<p class="m-0 mt-0.5 text-sm font-semibold text-danger">{{ $record->action->label() }}{{ $record->action_until ? ' until '.$record->action_until->format('j M') : '' }}</p>@endif
                </div>
            </div>
        @empty
            <x-empty-state icon="award" title="Nothing shared yet" body="Merits and notes the school shares with you show here." />
        @endforelse
    </x-card>

    @foreach (['hostel', 'transport', 'loans'] as $section)
        @includeWhen(isset($life[$section]), 'portal._life-'.$section)
    @endforeach
</div>
