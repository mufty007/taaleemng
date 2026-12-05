<x-layouts.app :title="$thread->subject">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.inbox.index') }}" class="hover:text-ink">Parent messages</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="truncate text-ink">{{ $thread->subject }}</span>
    </div>

    <x-page-header :kicker="$thread->topic->label()" :title="$thread->subject" :description="'From '.$thread->guardian->fullName().($thread->guardian->phone ? ' · '.\App\Models\User::displayPhone($thread->guardian->phone) : '')">
        <x-slot:actions>
            @if ($thread->isClosed())<x-badge>Closed</x-badge>@endif
            <form method="POST" action="{{ route('school.inbox.close', $thread) }}">
                @csrf
                <x-button variant="secondary" :icon="$thread->isClosed() ? 'rotate-ccw' : 'check-check'">{{ $thread->isClosed() ? 'Reopen' : 'Close' }}</x-button>
            </form>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <div class="flex min-w-0 flex-col gap-4">
            @include('inbox._live', ['feedUrl' => route('school.inbox.feed', $thread), 'threadUlid' => $thread->ulid, 'viewerIsSchool' => true])

            <x-card>
                <form method="POST" action="{{ route('school.inbox.reply', $thread) }}" class="flex flex-col gap-3">
                    @csrf
                    <label for="reply-body" class="text-sm font-semibold">Reply to {{ $thread->guardian->fullName() }}</label>
                    <textarea id="reply-body" name="body" rows="4" maxlength="{{ \App\Models\InboxMessage::MAX_LENGTH }}" class="field resize-y" required>{{ old('body') }}</textarea>
                    @error('body', 'reply')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="close" value="0"><input type="checkbox" name="close" value="1" class="size-4 accent-brand-600"> Close the conversation after replying</label>
                        <x-button variant="brand" icon="send">Send reply</x-button>
                    </div>
                    <p class="m-0 text-xs text-muted">{{ $thread->guardian->email ? 'They see it in the portal and get it by email.' : 'They see it in the portal (no email address on file).' }}</p>
                </form>
            </x-card>
        </div>

        <aside class="flex flex-col gap-3">
            <x-card :padding="false">
                <h2 class="m-0 border-b border-line px-5 py-3 text-base font-semibold">{{ $thread->guardian->fullName() }}’s children</h2>
                @foreach ($thread->guardian->students as $child)
                    <a href="{{ route('school.students.show', $child) }}" @class(['flex items-center gap-3 border-b border-line px-5 py-2.5 text-sm last:border-b-0 hover:bg-canvas', 'bg-brand-50' => $thread->student_id === $child->id])>
                        <x-avatar :person="$child" class="size-8 rounded-lg text-xs" />
                        <span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $child->fullName() }}</span><span class="block text-xs text-muted">{{ $child->currentEnrolment?->classArm?->displayName() ?? 'Not in a class' }}</span></span>
                    </a>
                @endforeach
            </x-card>
        </aside>
    </div>
</x-layouts.app>
