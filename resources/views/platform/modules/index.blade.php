@php
    use App\Support\Money;
@endphp

<x-layouts.app title="Modules">
    <x-page-header kicker="Platform console" title="Modules" description="What schools can use. Switch a module on or off for every school at once, and choose which modules are paid add-ons and what they cost each month." />

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-stat-card label="Modules" :value="count(\App\Support\Platform\Modules::ALL)" hint="Switchable per school" icon="blocks" />
        <x-stat-card label="Paid add-ons" :value="count($addons)" :hint="collect($addons)->pluck('label')->join(', ') ?: 'None yet'" icon="sparkles" tone="gold" />
        <x-stat-card label="Add-ons each month" :value="Money::format($monthly)" hint="Paid add-ons running today" icon="trending-up" tone="naija" />
        <x-stat-card label="Schools on trial" :value="$trialSchools" hint="A trial includes every add-on" icon="clock" tone="sky" />
    </div>

    <x-tabs :tabs="['modules' => 'Modules', 'addons' => ['label' => 'Add-ons & prices', 'count' => count($addons)]]" :default="$errors->addons->isNotEmpty() ? 'addons' : null" label="Module sections">
        <x-tab name="modules">
            <div class="flex flex-col gap-6">
                @foreach ($groups as $group => $modules)
                    <section>
                        <h2 class="kicker m-0 mb-2">{{ $groupLabels[$group] }}</h2>
                        <x-card :padding="false">
                            @foreach ($modules as $key => $module)
                                @php
                                    $use = $usage[$key];
                                    $addon = $addons[$key] ?? null;
                                @endphp
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-3 border-b border-line px-5 py-4 last:border-b-0">
                                    <span @class(['grid size-11 flex-none place-items-center rounded-xl', 'bg-gold-50 text-gold' => $addon, 'bg-brand-50 text-brand-600' => ! $addon])>
                                        <x-dynamic-component :component="'lucide-'.$module['icon']" class="size-5" aria-hidden="true" />
                                    </span>
                                    <div class="min-w-[220px] flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold">{{ $module['label'] }}</span>
                                            @if ($addon)
                                                <x-badge tone="gold">Add-on · {{ $addon['monthly'] ? Money::format($addon['monthly']).'/month' : 'no price' }}</x-badge>
                                            @else
                                                <x-badge>In every plan</x-badge>
                                            @endif
                                        </div>
                                        <p class="m-0 text-sm text-muted">{{ $module['description'] }}</p>
                                    </div>
                                    <div class="w-full text-sm sm:w-56">
                                        <div class="flex items-baseline justify-between gap-2">
                                            <span class="text-muted">On for</span>
                                            <span class="font-semibold tabular-nums">{{ $use['on'] }} of {{ $schoolCount }}</span>
                                        </div>
                                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-line"><div class="h-full rounded-full {{ $addon ? 'bg-gold' : 'bg-brand-600' }}" style="width: {{ $schoolCount ? round($use['on'] / $schoolCount * 100) : 0 }}%"></div></div>
                                        <p class="m-0 mt-1 text-xs text-muted">
                                            {{ collect([
                                                $addon ? $use['paying'].' paying' : null,
                                                $addon && $use['free'] ? $use['free'].' free' : null,
                                                $use['switchedOff'] ? $use['switchedOff'].' switched off by Ta’aleem' : null,
                                            ])->filter()->join(' · ') ?: '—' }}
                                        </p>
                                    </div>
                                    <div class="flex flex-wrap gap-1.5">
                                        @if ($use['switchedOff'] > 0)
                                            <form method="POST" action="{{ route('platform.modules.switch', $key) }}" data-confirm="{{ $module['label'] }} is switched back on for every school{{ $addon ? '. Schools still need to pay for it, as it is an add-on' : '' }}." data-confirm-title="Switch on everywhere?" data-confirm-action="Switch on" data-confirm-tone="brand">
                                                @csrf
                                                <input type="hidden" name="on" value="1">
                                                <x-button variant="soft" size="sm" icon="power">On everywhere</x-button>
                                            </form>
                                        @endif
                                        @if ($use['switchedOff'] < $schoolCount)
                                            <form method="POST" action="{{ route('platform.modules.switch', $key) }}" data-confirm="{{ $module['label'] }} disappears from every school’s menu and its pages close. Nothing is deleted; switch it back on any time." data-confirm-title="Switch off everywhere?" data-confirm-action="Switch off">
                                                @csrf
                                                <input type="hidden" name="on" value="0">
                                                <x-button variant="ghost" size="sm" icon="power-off">Off everywhere</x-button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </x-card>
                    </section>
                @endforeach
                <p class="m-0 text-sm text-muted">To switch a module for one school, or give one school an add-on, open the school and use its Modules tab.</p>
            </div>
        </x-tab>

        <x-tab name="addons">
            <form method="POST" action="{{ route('platform.modules.addons') }}" class="flex flex-col gap-5">
                @csrf
                @method('PUT')
                <div class="rounded-2xl border border-gold-200 bg-gold-50 px-5 py-4 text-sm text-ink">
                    <p class="m-0 font-semibold">How add-ons work</p>
                    <ul class="m-0 mt-1 list-disc space-y-0.5 pl-5 text-muted">
                        <li>A school pays for an add-on by the month (one month, a term or a year) on top of its plan, from Settings or on an invoice you send.</li>
                        <li>Making a module an add-on closes it for schools that haven’t paid for it. Schools on a free trial keep every add-on until the trial ends. Nothing is deleted.</li>
                        <li>New prices apply to the next invoice; open invoices keep their amounts. You can set a school’s own price on its page.</li>
                    </ul>
                </div>
                @error('addons', 'addons')<p class="m-0 text-sm font-medium text-danger">{{ $message }}</p>@enderror

                <x-card :padding="false">
                    <div class="hidden grid-cols-[minmax(0,1.2fr)_9rem_minmax(0,2fr)] gap-4 border-b border-line px-5 py-3 text-xs font-semibold tracking-wide text-muted uppercase md:grid">
                        <span>Module</span><span>₦ a month</span><span>What schools read</span>
                    </div>
                    @foreach (\App\Support\Platform\Modules::ALL as $key => $module)
                        @php
                            $isAddon = (bool) old("addons.{$key}.paid", isset($addons[$key]));
                            $price = $addons[$key]['monthly'] ?? null;
                        @endphp
                        <div class="grid grid-cols-1 items-start gap-3 border-b border-line px-5 py-4 last:border-b-0 md:grid-cols-[minmax(0,1.2fr)_9rem_minmax(0,2fr)] md:gap-4" x-data="{ paid: @js($isAddon) }">
                            <label class="flex cursor-pointer items-start gap-3">
                                <input type="hidden" name="addons[{{ $key }}][paid]" value="0">
                                <input type="checkbox" name="addons[{{ $key }}][paid]" value="1" x-model="paid" class="mt-1 size-4 rounded border-line text-brand-600">
                                <span>
                                    <span class="block font-semibold">{{ $module['label'] }}</span>
                                    <span class="block text-sm text-muted" x-text="paid ? 'Paid add-on' : 'In every plan'">{{ $isAddon ? 'Paid add-on' : 'In every plan' }}</span>
                                </span>
                            </label>
                            <div x-show="paid" x-cloak>
                                <input type="text" name="addons[{{ $key }}][monthly]" value="{{ old("addons.{$key}.monthly", $price ? Money::toNaira($price) : '') }}" inputmode="decimal" class="field py-2" placeholder="e.g. 5,000" aria-label="{{ $module['label'] }} price a month">
                                @error("addons.{$key}.monthly", 'addons')<p class="m-0 mt-1 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                            </div>
                            <div x-show="paid" x-cloak>
                                <input type="text" name="addons[{{ $key }}][pitch]" value="{{ old("addons.{$key}.pitch", $addons[$key]['pitch'] ?? $module['description']) }}" maxlength="160" class="field py-2" aria-label="{{ $module['label'] }} description for schools">
                            </div>
                        </div>
                    @endforeach
                </x-card>
                <x-button variant="brand" icon="check" class="self-start">Save add-ons</x-button>
            </form>
        </x-tab>
    </x-tabs>
</x-layouts.app>
