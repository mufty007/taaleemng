<x-layouts.app :title="$label">
    <x-card class="mx-auto mt-8 w-full max-w-lg">
        @if ($addonPrice !== null)
            @php $icon = \App\Support\Platform\Modules::ALL[$module]['icon']; @endphp
            <x-empty-state :icon="$icon" :title="$label.' is a paid add-on'" :body="\App\Support\Billing\AddonCatalog::pitch($module).($addonPrice ? ' It costs '.\App\Support\Money::format($addonPrice).' a month on top of '.$school->name.'’s plan.' : '')">
                <div class="flex flex-wrap justify-center gap-2">
                    @can('school.manage')
                        <x-button variant="brand" icon="plus" :href="route('school.settings.edit').'#addons'">Add {{ $label }}</x-button>
                    @endcan
                    <x-button variant="secondary" :href="route('school.dashboard')" icon="arrow-left">Back to the dashboard</x-button>
                </div>
                @cannot('school.manage')
                    <p class="m-0 mt-3 text-sm text-muted">Ask your school admin to add it in Settings.</p>
                @endcannot
            </x-empty-state>
        @else
            <x-empty-state icon="lock" :title="$label.' isn’t switched on'" :body="$label.' isn’t part of '.$school->name.'’s plan yet. Ask Ta’aleem to switch it on, or to move to a plan that includes it.'">
                <x-button variant="secondary" :href="route('school.dashboard')" icon="arrow-left">Back to the dashboard</x-button>
            </x-empty-state>
        @endif
    </x-card>
</x-layouts.app>
