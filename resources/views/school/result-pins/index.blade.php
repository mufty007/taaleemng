<x-layouts.app title="Result checker PINs">
    <x-page-header kicker="Results" title="Result checker PINs" description="Make PIN cards to sell or hand out. Families type the admission number and PIN at your result checker to see a published report card.">
        <x-slot:actions>
            <x-button variant="secondary" icon="external-link" :href="$checkerUrl" target="_blank">Open the result checker</x-button>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-pins')">Make PINs</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card>
        <form method="GET" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1"><x-field label="Find a card by its serial number" name="serial" :value="$search" placeholder="e.g. GFA-000123" /></div>
            <x-button variant="secondary" icon="search">Find</x-button>
        </form>
        @if ($search !== '')
            <div class="mt-4 rounded-xl border border-line px-4 py-3 text-[15px]">
                @if (! $found)
                    No card has the serial {{ $search }}.
                @else
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <span class="font-semibold">{{ $found->serial }}</span>
                            <span class="text-muted">· {{ $found->term ? $found->term->name.' · '.$found->term->academicSession?->name : 'Any term' }} · used {{ $found->uses }} of {{ $found->max_uses }}</span>
                            <div class="text-sm text-muted">{{ $found->student ? 'Belongs to '.$found->student->fullName().' ('.$found->student->admission_no.')' : 'Not used yet' }}{{ $found->isVoid() ? ' · Voided' : '' }}</div>
                        </div>
                        @unless ($found->isVoid())
                            <form method="POST" action="{{ route('school.result-pins.void', $found) }}" data-confirm="Stop PIN {{ $found->serial }} from working?">
                                @csrf
                                <x-button variant="ghost" size="sm" icon="ban">Void</x-button>
                            </form>
                        @endunless
                    </div>
                @endif
            </div>
        @endif
    </x-card>

    <x-card :padding="false">
        <div class="border-b border-line px-5 py-3"><h2 class="m-0 text-base font-semibold">Batches</h2></div>
        @if ($batches->isEmpty())
            <x-empty-state icon="ticket" title="No PINs yet" body="Make a batch, print the cards and sell or hand them out when results are published." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] border-collapse text-left text-[15px]">
                    <thead>
                        <tr class="text-xs font-semibold tracking-[0.05em] text-muted uppercase">
                            <th scope="col" class="px-5 py-3">Batch</th>
                            <th scope="col" class="px-3 py-3">Term</th>
                            <th scope="col" class="px-3 py-3 text-right">Cards</th>
                            <th scope="col" class="px-3 py-3 text-right">Used</th>
                            <th scope="col" class="px-5 py-3"><span class="sr-only">Print</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($batches as $batch)
                            <tr class="border-t border-line">
                                <td class="px-5 py-3 font-semibold">{{ $batch->batch }}<span class="block text-xs font-normal text-muted">{{ $batch->max_uses }} checks per card</span></td>
                                <td class="px-3 py-3 text-sm">{{ $terms[$batch->term_id] ?? 'Any term' }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $batch->cards }}{{ $batch->voided ? ' ('.$batch->voided.' void)' : '' }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $batch->used }}</td>
                                <td class="px-5 py-3 text-right"><x-button variant="ghost" size="sm" icon="printer" :href="route('school.result-pins.print', ['batch' => $batch->batch])" target="_blank">Print cards</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    <x-drawer name="new-pins" title="Make PINs" description="Each card has a serial number and a 12-digit PIN. The first student a card is used for keeps it." :show="$errors->pins->isNotEmpty()" width="sm:max-w-md">
        <form method="POST" action="{{ route('school.result-pins.store') }}" class="flex flex-col gap-4">
            @csrf
            <x-field label="How many cards" name="count" bag="pins" type="number" min="1" max="500" value="100" required />
            <x-select-field label="Works for" name="term_id" bag="pins" :options="$terms" :value="$currentTerm?->id" placeholder="Any term" />
            <x-field label="Checks per card" name="max_uses" bag="pins" type="number" min="1" max="10" value="5" hint="How many times the card can open results." required />
            <x-button variant="brand" size="lg" icon="check">Make PINs</x-button>
        </form>
    </x-drawer>
</x-layouts.app>
