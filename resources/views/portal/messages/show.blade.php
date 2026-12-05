<x-layouts.app :title="$thread->subject">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.portal.messages.index') }}" class="hover:text-ink">Messages</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="truncate text-ink">{{ $thread->subject }}</span>
    </div>

    <x-page-header :kicker="$thread->topic->label().($thread->student ? ' · '.$thread->student->fullName() : '')" :title="$thread->subject" :description="$thread->isClosed() ? 'The school closed this conversation. Write again to reopen it.' : null" />

    @include('inbox._live', ['feedUrl' => route('school.portal.messages.feed', $thread), 'threadUlid' => $thread->ulid, 'viewerIsSchool' => false])

    <x-card>
        <form method="POST" action="{{ route('school.portal.messages.reply', $thread) }}" class="flex flex-col gap-3">
            @csrf
            <label for="reply-body" class="text-sm font-semibold">Write back</label>
            <textarea id="reply-body" name="body" rows="4" maxlength="{{ \App\Models\InboxMessage::MAX_LENGTH }}" class="field resize-y" required>{{ old('body') }}</textarea>
            @error('body', 'reply')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
            <div class="flex justify-end"><x-button variant="brand" icon="send">Send</x-button></div>
        </form>
    </x-card>
</x-layouts.app>
