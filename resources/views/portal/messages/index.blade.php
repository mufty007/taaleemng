<x-layouts.app title="Messages">
    <x-page-header :kicker="$currentSchool->name" title="Messages to the school" description="Ask a question or tell the school something. The right person replies here, and by email if the school has your address.">
        <x-slot:actions>
            <x-button variant="brand" icon="plus" type="button" x-data x-on:click="$dispatch('open-drawer', 'new-message')">New message</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card :padding="false">
        @forelse ($threads as $thread)
            @php($last = $thread->messages->first())
            <a href="{{ route('school.portal.messages.show', $thread) }}" class="flex items-start gap-3 border-b border-line px-5 py-3.5 last:border-b-0 hover:bg-canvas">
                <span class="grid size-10 flex-none place-items-center rounded-xl bg-chip text-muted"><x-dynamic-component :component="'lucide-'.$thread->topic->icon()" class="size-5" aria-hidden="true" /></span>
                <span class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-2">
                        <span @class(['truncate', 'font-bold' => $thread->unreadByFamily(), 'font-semibold' => ! $thread->unreadByFamily()])>{{ $thread->subject }}</span>
                        @if ($thread->unreadByFamily())<x-badge tone="brand">New reply</x-badge>@elseif ($thread->isClosed())<x-badge>Closed</x-badge>@endif
                    </span>
                    <span class="block truncate text-sm text-muted">{{ $thread->topic->label() }}{{ $thread->student ? ' · '.$thread->student->first_name : '' }}</span>
                    @if ($last)<span class="block truncate text-sm">{{ $last->from_school ? 'School: ' : 'You: ' }}{{ \Illuminate\Support\Str::limit($last->body, 100) }}</span>@endif
                </span>
                <span class="flex-none text-xs text-muted">{{ $thread->last_message_at?->diffForHumans(short: true) }}</span>
            </a>
        @empty
            <x-empty-state icon="message-circle" title="No messages yet" body="Write to the school about fees, lessons, an absence, or anything else." />
        @endforelse
    </x-card>

    <x-drawer name="new-message" title="Write to the school" :show="$errors->message->isNotEmpty() || $preselected !== ''" width="sm:max-w-lg">
        <form method="POST" action="{{ route('school.portal.messages.store') }}" id="new-message-form" class="flex flex-col gap-4">
            @csrf
            <x-select-field label="About" name="topic" :options="$topics" bag="message" required />
            @if ($children->isNotEmpty())
                <x-select-field label="Which child" name="child" :options="$children->mapWithKeys(fn ($child) => [$child->ulid => $child->fullName()])->all()" placeholder="Not about one child" bag="message" :value="old('child', $preselected)" />
            @endif
            <x-field label="Subject" name="subject" bag="message" maxlength="120" placeholder="e.g. Question about the second term invoice" required />
            <div class="flex flex-col gap-1.5">
                <label for="message-body" class="text-sm font-semibold">Message</label>
                <textarea id="message-body" name="body" rows="6" maxlength="{{ \App\Models\InboxMessage::MAX_LENGTH }}" class="field resize-y" required>{{ old('body') }}</textarea>
                @error('body', 'message')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
            </div>
        </form>
        <x-slot:footer><x-button variant="brand" icon="send" form="new-message-form">Send</x-button></x-slot:footer>
    </x-drawer>
</x-layouts.app>
