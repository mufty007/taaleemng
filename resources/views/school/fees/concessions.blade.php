<x-layouts.app title="Discounts & scholarships">
    <x-page-header kicker="Finance" title="Discounts & scholarships" description="Give a discount or scholarship once and it comes off every invoice the student gets, until it ends.">
        <x-slot:actions>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'give-concession')">Give a discount</x-button>
        </x-slot:actions>
    </x-page-header>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat-card label="Active discounts" :value="(string) $stats['discounts']" icon="badge-percent" tone="brand" :href="route('school.concessions.index', ['show' => 'discount'])" />
        <x-stat-card label="Active scholarships" :value="(string) $stats['scholarships']" icon="hand-heart" tone="naija" :href="route('school.concessions.index', ['show' => 'scholarship'])" />
        <x-stat-card label="Students benefiting" :value="(string) $stats['students']" icon="users" tone="sky" />
        <x-stat-card :label="'Taken off '.($term ? mb_strtolower($term->name) : 'this term')" :value="$stats['given']" icon="receipt-text" tone="gold" :hint="$term ? 'On '.$term->name.' invoices' : null" />
    </section>

    <x-card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line px-5 py-3">
            @foreach ($filters as $value => $label)
                <a href="{{ route('school.concessions.index', ['show' => $value]) }}" @class(['rounded-full px-3 py-1 text-sm font-semibold', 'bg-brand-50 text-brand-600' => $filter === $value, 'text-muted hover:text-ink' => $filter !== $value])>{{ $label }}</a>
            @endforeach
        </div>

        @if ($concessions->isEmpty())
            <x-empty-state icon="badge-percent" title="{{ $filter === 'ended' ? 'Nothing has ended yet' : 'No discounts or scholarships yet' }}" body="Sibling discounts, staff children, scholarships: give them here once instead of editing invoices every term." />
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($concessions as $concession)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line px-5 py-3.5 last:border-b-0">
                        <x-avatar :person="$concession->student" class="size-10 rounded-xl text-sm" />
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('school.students.show', $concession->student) }}#fees" class="font-semibold hover:text-brand-600">{{ $concession->student->registerName() }}</a>
                            <span class="text-sm text-muted">· {{ $concession->student->currentEnrolment?->classArm?->displayName() ?? 'Not in a class' }}</span>
                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                                <x-badge :tone="$concession->kind->tone()">{{ $concession->kind->label() }}</x-badge>
                                <span class="font-semibold">{{ $concession->name }}</span>
                                <span class="text-muted">{{ $concession->value() }}{{ $concession->sponsor ? ' · funded by '.$concession->sponsor : '' }}</span>
                            </div>
                            <div class="mt-0.5 text-xs text-muted">
                                Given {{ $concession->created_at->format('j M Y') }}{{ $concession->granter ? ' by '.$concession->granter->name : '' }}
                                · {{ $concession->ended_at ? 'Ended '.$concession->ended_at->format('j M Y') : ($concession->ends_on ? 'Until '.$concession->ends_on->format('j M Y') : 'No end date') }}
                                @if ($concession->note)· {{ $concession->note }}@endif
                            </div>
                        </div>
                        @if ($concession->isActive())
                            <form method="POST" action="{{ route('school.concessions.end', $concession) }}" data-confirm="End {{ $concession->student->first_name }}’s {{ $concession->name }}? Invoices already issued keep it." data-confirm-action="End it" data-confirm-tone="danger">
                                @csrf
                                <x-button variant="ghost" size="sm" icon="circle-stop">End</x-button>
                            </form>
                        @else
                            <x-badge tone="neutral">Ended</x-badge>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($concessions->hasPages())
                <div class="border-t border-line px-5 py-4">{{ $concessions->links() }}</div>
            @endif
        @endif
    </x-card>

    <x-drawer name="give-concession" title="Give a discount or scholarship" description="It comes off every invoice these students get from now on." :show="$errors->concession->isNotEmpty() || $preselected !== []" width="sm:max-w-xl">
        <form method="POST" action="{{ route('school.concessions.store') }}" id="concession-form" class="flex flex-col gap-4"
            x-data="{
                kind: @js(old('kind', 'discount')),
                basis: @js(old('basis', 'percent')),
                query: '',
                students: @js($students),
                selected: @js(old('students', $preselected)),
                get matches() {
                    const q = this.query.trim().toLowerCase();
                    return q === '' ? this.students : this.students.filter((s) => s.name.toLowerCase().includes(q) || s.class.toLowerCase().includes(q));
                },
                toggle(ulid) { this.selected = this.selected.includes(ulid) ? this.selected.filter((u) => u !== ulid) : [...this.selected, ulid]; },
            }">
            @csrf

            <div class="flex flex-col gap-1.5">
                <div class="flex items-center justify-between gap-2">
                    <label for="concession-search" class="text-sm font-semibold">Students</label>
                    <span class="text-sm text-muted" x-text="selected.length === 1 ? '1 chosen' : selected.length + ' chosen'"></span>
                </div>
                <input id="concession-search" type="search" x-model="query" class="field" placeholder="Search by name or class (e.g. JSS 2A)" autocomplete="off">
                <div class="max-h-60 overflow-y-auto rounded-xl border border-line">
                    <template x-for="student in matches.slice(0, 200)" :key="student.ulid">
                        <label class="flex cursor-pointer items-center gap-3 border-b border-line px-3 py-2 text-sm last:border-b-0 hover:bg-canvas">
                            <input type="checkbox" name="students[]" :value="student.ulid" :checked="selected.includes(student.ulid)" x-on:change="toggle(student.ulid)" class="size-4 accent-brand-600">
                            <span class="min-w-0 flex-1 truncate font-medium" x-text="student.name"></span>
                            <span class="flex-none text-xs text-muted" x-text="student.class"></span>
                        </label>
                    </template>
                    <p class="m-0 px-3 py-4 text-center text-sm text-muted" x-show="matches.length === 0">No student matches.</p>
                </div>
                {{-- Chosen students hidden by the search still go with the form. --}}
                <template x-for="ulid in selected.filter((u) => ! matches.slice(0, 200).some((s) => s.ulid === u))" :key="ulid">
                    <input type="hidden" name="students[]" :value="ulid">
                </template>
                @error('students', 'concession')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Discount or scholarship">
                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2.5 font-semibold has-checked:border-brand has-checked:bg-brand-50"><input type="radio" name="kind" value="discount" x-model="kind" class="accent-brand-600"> <x-lucide-badge-percent class="size-4 text-brand-600" aria-hidden="true" /> Discount</label>
                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2.5 font-semibold has-checked:border-naija has-checked:bg-naija-50"><input type="radio" name="kind" value="scholarship" x-model="kind" class="accent-naija"> <x-lucide-hand-heart class="size-4 text-naija" aria-hidden="true" /> Scholarship</label>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-field label="Name on the invoice" name="name" bag="concession" list="concession-names" placeholder="e.g. Sibling discount" required />
                <datalist id="concession-names">@foreach ($suggestions as $suggestion)<option value="{{ $suggestion }}">@endforeach</datalist>
                <div x-show="kind === 'scholarship'" x-cloak>
                    <x-field label="Funded by (optional)" name="sponsor" bag="concession" placeholder="e.g. Old Students’ Association" />
                </div>
            </div>

            <div class="flex flex-col gap-1.5">
                <span class="text-sm font-semibold">How much off</span>
                <div class="grid grid-cols-2 gap-2">
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2 text-sm font-semibold has-checked:border-brand has-checked:bg-brand-50"><input type="radio" name="basis" value="percent" x-model="basis" class="accent-brand-600"> A percentage</label>
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2 text-sm font-semibold has-checked:border-brand has-checked:bg-brand-50"><input type="radio" name="basis" value="amount" x-model="basis" class="accent-brand-600"> A fixed amount</label>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div x-show="basis === 'percent'"><x-field label="Percent off" name="percent" type="number" min="1" max="100" bag="concession" placeholder="e.g. 10" /></div>
                <div x-show="basis === 'amount'" x-cloak><x-field label="Amount off each term (₦)" name="amount" inputmode="decimal" bag="concession" placeholder="e.g. 20,000" /></div>
                <x-select-field label="Off" name="fee_item_id" :options="$feeItems" placeholder="The whole invoice" bag="concession" />
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-field label="Until (optional)" name="ends_on" type="date" bag="concession" hint="Blank: until you end it." />
                <x-field label="Note (optional)" name="note" bag="concession" placeholder="e.g. Approved by the proprietor" />
            </div>

            @if ($term)
                <label class="flex items-start gap-3 rounded-xl border border-line bg-canvas px-4 py-3">
                    <input type="hidden" name="apply_now" value="0">
                    <input type="checkbox" name="apply_now" value="1" class="mt-1 size-4 accent-brand-600" @checked(old('apply_now', true))>
                    <span><span class="block text-sm font-semibold">Take it off the {{ $term->name }} invoice too</span><span class="block text-sm text-muted">If they already have one. Anything overpaid becomes credit for the family.</span></span>
                </label>
            @endif
        </form>
        <x-slot:footer><x-button variant="brand" icon="check" form="concession-form">Give it</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
