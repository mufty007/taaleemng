<x-layouts.app title="Behaviour">
    <x-page-header kicker="Students" title="Behaviour" :description="($manager ? 'Merits and incidents across the school' : 'Merits and incidents you have recorded').($term ? ' this '.mb_strtolower($term->name).'.' : '.')">
        <x-slot:actions>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'record-behaviour')">Record</x-button>
        </x-slot:actions>
    </x-page-header>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Merits" :value="(string) $stats['merits']" icon="award" tone="naija" :href="route('school.behaviour.index', ['kind' => 'merit'])" />
        <x-stat-card label="Incidents" :value="(string) $stats['incidents']" icon="shield-alert" tone="danger" :href="route('school.behaviour.index', ['kind' => 'incident'])" />
    </section>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <x-card :padding="false">
            <div class="flex flex-wrap items-center gap-2 border-b border-line px-5 py-3">
                @foreach (['' => 'All', 'merit' => 'Merits', 'incident' => 'Incidents'] as $value => $label)
                    <a href="{{ route('school.behaviour.index', array_filter(['kind' => $value])) }}" @class(['rounded-full px-3 py-1 text-sm font-semibold', 'bg-brand-50 text-brand-600' => ($kind?->value ?? '') === $value, 'text-muted hover:text-ink' => ($kind?->value ?? '') !== $value])>{{ $label }}</a>
                @endforeach
            </div>
            @if ($records->isEmpty())
                <x-empty-state icon="shield-check" title="Nothing recorded yet" body="Record merits as well as incidents: parents like to hear good news too." />
            @else
                @include('school.behaviour._list', ['records' => $records])
            @endif
            @if ($records->hasPages())
                <div class="border-t border-line px-5 py-4">{{ $records->links() }}</div>
            @endif
        </x-card>

        <div class="flex flex-col gap-4">
            @if ($watch->isNotEmpty())
                <x-card :padding="false">
                    <h2 class="m-0 border-b border-line px-5 py-3 text-base font-semibold">Three or more incidents</h2>
                    @foreach ($watch as $row)
                        <a href="{{ route('school.students.show', $row['student']) }}#behaviour" class="flex items-center justify-between gap-3 border-b border-line px-5 py-2.5 text-sm last:border-b-0 hover:bg-canvas">
                            <span class="font-semibold">{{ $row['student']->registerName() }}</span>
                            <x-badge tone="danger">{{ $row['count'] }}</x-badge>
                        </a>
                    @endforeach
                </x-card>
            @endif
            @if ($stars->isNotEmpty())
                <x-card :padding="false">
                    <h2 class="m-0 border-b border-line px-5 py-3 text-base font-semibold">Most merit points</h2>
                    @foreach ($stars as $row)
                        <a href="{{ route('school.students.show', $row['student']) }}#behaviour" class="flex items-center justify-between gap-3 border-b border-line px-5 py-2.5 text-sm last:border-b-0 hover:bg-canvas">
                            <span class="font-semibold">{{ $row['student']->registerName() }}</span>
                            <x-badge tone="naija">+{{ $row['points'] }}</x-badge>
                        </a>
                    @endforeach
                </x-card>
            @endif
        </div>
    </div>

    <x-drawer name="record-behaviour" title="Record a merit or incident" :show="$errors->behaviour->isNotEmpty()" width="sm:max-w-lg">
        @include('school.behaviour._form', ['formId' => 'record-behaviour-form'])
        <x-slot:footer><x-button variant="brand" icon="check" form="record-behaviour-form">Save</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
