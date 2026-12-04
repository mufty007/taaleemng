{{-- One message, inside an x-for that names it `m`. $inThread hides the reply button. --}}
<div class="group relative flex gap-3 rounded-xl px-2 py-1 hover:bg-canvas" :id="'m-' + m.ulid">
    <div class="w-9 flex-none">
        <span x-show="{{ $grouped ?? 'true' }}" class="grid size-9 place-items-center rounded-xl bg-brand-50 text-xs font-bold text-brand-600" x-text="m.user.initials"></span>
    </div>
    <div class="min-w-0 flex-1">
        <div class="flex items-baseline gap-2" x-show="{{ $grouped ?? 'true' }}">
            <span class="text-[15px] font-semibold" x-text="m.user.name"></span>
            <span class="text-xs text-muted" x-text="m.time"></span>
        </div>
        <template x-if="m.deleted"><p class="m-0 text-sm text-muted italic">This message was deleted.</p></template>
        <template x-if="! m.deleted && editing !== m.id">
            <div>
                <div class="text-[15px] leading-relaxed break-words" x-html="m.html"></div>
                <span x-show="m.edited" class="text-xs text-muted">(edited)</span>
            </div>
        </template>
        <template x-if="editing === m.id">
            <div class="mt-1 flex flex-col gap-2">
                <textarea class="field resize-y" rows="2" x-model="editText" x-on:keydown.enter.prevent.exact="saveEdit(m)" x-on:keydown.escape="editing = null" aria-label="Edit message"></textarea>
                <div class="flex gap-2"><x-button size="sm" variant="brand" type="button" x-on:click="saveEdit(m)">Save</x-button><x-button size="sm" variant="ghost" type="button" x-on:click="editing = null">Cancel</x-button></div>
            </div>
        </template>
        <div class="mt-1 flex flex-wrap gap-2" x-show="m.files.length">
            <template x-for="file in m.files" :key="file.url">
                <a :href="file.url" target="_blank" rel="noopener" class="block overflow-hidden rounded-xl border border-line bg-white hover:border-brand">
                    <template x-if="file.image"><img :src="file.url" :alt="file.name" class="max-h-48 max-w-[16rem] object-cover" loading="lazy"></template>
                    <template x-if="! file.image"><span class="flex items-center gap-2 px-3 py-2 text-sm"><x-lucide-file class="size-4 text-muted" aria-hidden="true" /><span class="max-w-[12rem] truncate font-semibold" x-text="file.name"></span><span class="text-xs text-muted" x-text="size(file.size)"></span></span></template>
                </a>
            </template>
        </div>
        <div class="mt-1 flex flex-wrap items-center gap-1.5" x-show="m.reactions.length || (m.replies && ! {{ $inThread ?? 'false' }})">
            <template x-for="reaction in m.reactions" :key="reaction.emoji">
                <button type="button" class="rounded-full border px-2 py-0.5 text-sm" :class="reaction.mine ? 'border-brand-600 bg-brand-50' : 'border-line bg-white'" x-on:click="react(m, reaction.emoji)" :aria-pressed="reaction.mine"><span x-text="reaction.emoji"></span> <span class="text-xs font-semibold" x-text="reaction.count"></span></button>
            </template>
            @unless ($inThread ?? false)
                <button type="button" x-show="m.replies" class="text-sm font-semibold text-brand-600 hover:text-ink" x-on:click="openThread(m)" x-text="m.replies + (m.replies === 1 ? ' reply' : ' replies')"></button>
            @endunless
        </div>
    </div>
    <div x-show="! m.deleted && canPost" class="absolute -top-3 right-2 hidden items-center gap-0.5 rounded-xl border border-line bg-white p-0.5 shadow-card group-hover:flex group-focus-within:flex">
        <div class="relative">
            <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" x-on:click="picker = picker === m.id ? null : m.id" aria-label="React"><x-lucide-smile-plus class="size-4" aria-hidden="true" /></button>
            <div x-show="picker === m.id" x-on:click.outside="picker = null" class="absolute top-9 right-0 z-20 flex gap-1 rounded-xl border border-line bg-white p-1 shadow-panel">
                <template x-for="emoji in emojis" :key="emoji"><button type="button" class="grid size-8 place-items-center rounded-lg text-lg hover:bg-chip" x-on:click="react(m, emoji)" x-text="emoji"></button></template>
            </div>
        </div>
        @unless ($inThread ?? false)
            <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" x-on:click="openThread(m)" aria-label="Reply in thread"><x-lucide-message-square-reply class="size-4" aria-hidden="true" /></button>
        @endunless
        <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" x-show="m.canEdit" x-on:click="startEdit(m)" aria-label="Edit"><x-lucide-pencil class="size-4" aria-hidden="true" /></button>
        <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" x-on:click="copyLink(m)" aria-label="Copy link"><x-lucide-link class="size-4" aria-hidden="true" /></button>
        <button type="button" class="grid size-8 place-items-center rounded-lg text-muted hover:bg-danger-50 hover:text-danger" x-show="m.canDelete" x-on:click="remove(m)" aria-label="Delete"><x-lucide-trash-2 class="size-4" aria-hidden="true" /></button>
    </div>
</div>
