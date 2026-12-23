<x-layouts.app title="Vice principal rights">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.members.index') }}" class="hover:text-ink">Users & roles</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">Vice principal rights</span>
    </div>

    <x-page-header kicker="System" title="Vice principal rights" description="All vice principals at this school share these rights. A vice principal cannot change them.">
        @if ($enabled)
            <x-slot:actions>
                <form method="POST" action="{{ route('school.members.vice-principal.reset') }}" data-confirm="Set every right back to the default?" data-confirm-title="Reset to defaults?" data-confirm-action="Reset" data-confirm-tone="brand">
                    @csrf
                    <x-button variant="secondary">Reset to defaults</x-button>
                </form>
            </x-slot:actions>
        @endif
    </x-page-header>

    @unless ($enabled)
        <x-card>
            <x-empty-state icon="user-cog" title="The vice principal role is off" body="Ask Ta’aleem to turn it on for this school. Starter schools do not get this role." />
        </x-card>
    @else
        <form method="POST" action="{{ route('school.members.vice-principal.update') }}" class="flex max-w-3xl flex-col gap-5">
            @csrf
            @method('PUT')

            @foreach (collect($catalogue)->groupBy('area') as $area => $items)
                <x-card class="flex flex-col gap-4">
                    <h2 class="m-0 text-base font-semibold">{{ $area }}</h2>
                    @foreach ($items as $key => $right)
                        <label class="flex flex-wrap items-start justify-between gap-4 border-t border-line pt-4 first:border-t-0 first:pt-0">
                            <span>
                                <span class="block font-semibold">{{ $right['label'] }}</span>
                                <span class="mt-0.5 block text-sm text-muted">{{ $right['hint'] }}</span>
                            </span>
                            @php $canGrant = \App\Support\Permissions\VicePrincipalRights::principalHas($key); @endphp
                            <span class="flex flex-none items-center gap-2 text-sm font-semibold">
                                <input type="hidden" name="{{ $key }}" value="0">
                                <input type="checkbox" name="{{ $key }}" value="1" class="size-4 accent-brand-600" @checked($canGrant && old($key, $rights[$key] ?? false)) @disabled(! $canGrant)>
                                {{ $canGrant ? (($rights[$key] ?? false) ? 'On' : 'Off') : 'Off' }}
                            </span>
                            @unless ($canGrant)
                                <span class="basis-full text-sm text-muted">The Principal role does not have this right, so it stays off.</span>
                            @endunless
                        </label>
                    @endforeach
                </x-card>
            @endforeach

            <div><x-button variant="brand" icon="check">Save</x-button></div>
        </form>
    @endunless
</x-layouts.app>
