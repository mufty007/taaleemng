@php use App\Support\Money; @endphp

<div class="flex flex-col gap-6">
    <x-card id="addons">
        <h2 class="m-0 text-base font-semibold">Paid add-ons</h2>
        <p class="m-0 mt-1 text-sm text-muted">
            Extras {{ $school->name }} pays for each month on top of its plan.
            @if ($school->status === \App\Enums\SchoolStatus::Trial) It is on a free trial, so it has every add-on until {{ $school->trial_ends_at?->format('j M Y') ?? 'the trial ends' }}. @endif
            Payments recorded on an invoice extend these by the months paid.
        </p>
        <div class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-3">
            @forelse ($addons as $key => $addon)
                @php
                    $mine = $school->addonFor($key);
                    $bag = 'addon_'.$key;
                    $access = match (true) {
                        $mine?->complimentary => 'free',
                        $mine?->isActive() => 'paid',
                        default => 'off',
                    };
                    [$standing, $tone] = $mine?->standing() ?? ['Not added', 'neutral'];
                @endphp
                <form method="POST" action="{{ route('platform.schools.addons', [$school, $key]) }}" class="flex flex-col gap-3 rounded-2xl border border-line p-4" x-data="{ access: @js($access) }">
                    @csrf
                    @method('PUT')
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex items-center gap-3">
                            <span class="grid size-10 place-items-center rounded-xl bg-gold-50 text-gold"><x-dynamic-component :component="'lucide-'.$addon['icon']" class="size-5" aria-hidden="true" /></span>
                            <span>
                                <span class="block font-semibold">{{ $addon['label'] }}</span>
                                <span class="block text-xs text-muted">{{ $addon['monthly'] ? Money::format($addon['monthly']).' a month listed' : 'No listed price' }}</span>
                            </span>
                        </span>
                        <x-badge :tone="$tone">{{ $standing }}</x-badge>
                    </div>
                    <div class="grid grid-cols-3 gap-1 rounded-xl bg-chip p-1 text-sm font-medium" role="radiogroup" aria-label="{{ $addon['label'] }} access">
                        @foreach (['off' => 'Off', 'paid' => 'Paid', 'free' => 'Free'] as $value => $label)
                            <label class="cursor-pointer rounded-lg px-2 py-1.5 text-center transition" :class="access === '{{ $value }}' ? 'bg-white text-ink shadow-card' : 'text-muted hover:text-ink'">
                                <input type="radio" class="sr-only" name="access" value="{{ $value }}" x-model="access">{{ $label }}
                            </label>
                        @endforeach
                    </div>
                    <div x-show="access === 'paid'" x-cloak>
                        <x-field label="Paid up to" name="active_until" type="date" :bag="$bag" :id="'until-'.$key" :value="$mine?->active_until?->format('Y-m-d') ?? today()->addMonths(4)->format('Y-m-d')" />
                    </div>
                    <x-field label="This school’s price a month (₦)" name="monthly_price" :bag="$bag" :id="'price-'.$key" inputmode="decimal" :value="$mine?->monthly_price ? Money::toNaira($mine->monthly_price) : ''" :placeholder="$addon['monthly'] ? 'Listed: '.Money::toNaira($addon['monthly']) : 'e.g. 5,000'" />
                    <label class="flex items-center gap-2 text-sm" x-show="access !== 'off'">
                        <input type="hidden" name="renews" value="0">
                        <input type="checkbox" name="renews" value="1" class="size-4 rounded border-line text-brand-600" @checked($mine?->renews ?? true)>
                        Put it on the school’s plan invoices
                    </label>
                    <x-button variant="secondary" size="sm" icon="check" class="self-start">Save {{ $addon['label'] }}</x-button>
                </form>
            @empty
                <p class="m-0 text-sm text-muted lg:col-span-3">No modules are paid add-ons. Choose some on the <a href="{{ route('platform.modules.index') }}#addons" class="font-semibold text-brand-600">Modules</a> page.</p>
            @endforelse
        </div>
    </x-card>

    <x-card>
        <h2 class="m-0 text-base font-semibold">Modules in every plan</h2>
        <p class="m-0 mt-1 text-sm text-muted">What {{ $school->name }} can use. A module that’s off disappears from their menu, and its pages say it isn’t on their plan. Nothing is deleted.</p>
        <form method="POST" action="{{ route('platform.schools.modules', $school) }}" class="mt-5 flex flex-col gap-5">
            @csrf
            @method('PUT')
            @foreach ($moduleGroups as $group => $groupModules)
                @php $groupModules = array_diff_key($groupModules, $addons); @endphp
                @continue($groupModules === [])
                <div>
                    <p class="kicker m-0 mb-2">{{ \App\Support\Platform\Modules::GROUPS[$group] }}</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($groupModules as $key => $module)
                            <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-line p-4 transition has-checked:border-brand has-checked:bg-brand-50/40">
                                <input type="checkbox" name="modules[]" value="{{ $key }}" @checked($school->hasModule($key)) class="mt-1 size-4 rounded border-line text-brand-600">
                                <span class="min-w-0">
                                    <span class="block font-semibold">{{ $module['label'] }}</span>
                                    <span class="block text-sm text-muted">{{ $module['description'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <x-button variant="brand" icon="check" class="self-start">Save modules</x-button>
        </form>
    </x-card>
</div>
