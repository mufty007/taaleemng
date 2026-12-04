{{-- @mention suggestions above a composer. $target is 'draft' or 'thread'. --}}
<div x-show="mention.open && mention.target === '{{ $target }}' && mentionMatches.length" x-cloak class="absolute bottom-full left-0 z-20 mb-2 w-64 overflow-hidden rounded-xl border border-line bg-white shadow-panel" role="listbox">
    <template x-for="(person, index) in mentionMatches" :key="person.id">
        <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm" :class="index === mention.index ? 'bg-brand-50 text-brand-600' : 'hover:bg-chip'" x-on:mousedown.prevent="pickMention(person)" x-text="person.name" role="option"></button>
    </template>
</div>
