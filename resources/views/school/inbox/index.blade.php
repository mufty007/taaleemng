<x-layouts.app title="Parent messages">
    <x-page-header kicker="Families" title="Parent messages" :description="$seesAll ? 'Everything parents have written to the school.' : 'Messages about fees, and about the children in your class.'" />

    <x-card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line px-5 py-3">
            @foreach ($filters as $value => $label)
                <a href="{{ route('school.inbox.index', array_filter(['show' => $value, 'topic' => $topic?->value])) }}" @class(['rounded-full px-3 py-1 text-sm font-semibold', 'bg-brand-50 text-brand-600' => $filter === $value, 'text-muted hover:text-ink' => $filter !== $value])>{{ $label }}@if ($value === 'waiting' && $waiting > 0) <span class="ml-1 rounded-full bg-danger px-1.5 text-xs text-white">{{ $waiting }}</span>@endif</a>
            @endforeach
            <form method="GET" class="ml-auto">
                <input type="hidden" name="show" value="{{ $filter }}">
                <select name="topic" class="field py-1.5 text-sm" onchange="this.form.requestSubmit()" aria-label="Topic">
                    <option value="">Every topic</option>
                    @foreach ($topics as $value => $label)<option value="{{ $value }}" @selected($topic?->value === $value)>{{ $label }}</option>@endforeach
                </select>
            </form>
        </div>

        @if ($threads->isEmpty())
            <x-empty-state icon="inbox" title="{{ $filter === 'waiting' ? 'Nobody is waiting for a reply' : 'No messages here' }}" body="When a parent writes from the portal, it shows here for whoever should answer it." />
        @else
            <ul class="m-0 list-none p-0">
                @foreach ($threads as $thread)
                    @php($last = $thread->messages->first())
                    <li class="border-b border-line last:border-b-0">
                        <a href="{{ route('school.inbox.show', $thread) }}" class="flex items-start gap-3 px-5 py-3.5 hover:bg-canvas">
                            <span class="grid size-10 flex-none place-items-center rounded-xl bg-chip text-muted"><x-dynamic-component :component="'lucide-'.$thread->topic->icon()" class="size-5" aria-hidden="true" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span @class(['truncate', 'font-bold' => $thread->awaitingSchool(), 'font-semibold' => ! $thread->awaitingSchool()])>{{ $thread->subject }}</span>
                                    @if ($thread->awaitingSchool())<x-badge tone="danger">Needs a reply</x-badge>@elseif ($thread->isClosed())<x-badge>Closed</x-badge>@endif
                                </span>
                                <span class="block truncate text-sm text-muted">{{ $thread->guardian->fullName() }}{{ $thread->student ? ' · '.$thread->student->fullName().($thread->student->currentEnrolment ? ' ('.$thread->student->currentEnrolment->classArm->displayName().')' : '') : '' }} · {{ $thread->topic->label() }}</span>
                                @if ($last)<span class="block truncate text-sm">{{ $last->from_school ? 'You: ' : '' }}{{ \Illuminate\Support\Str::limit($last->body, 110) }}</span>@endif
                            </span>
                            <span class="flex-none text-xs text-muted">{{ $thread->last_message_at?->diffForHumans(short: true) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($threads->hasPages())<div class="border-t border-line px-5 py-4">{{ $threads->links() }}</div>@endif
        @endif
    </x-card>
</x-layouts.app>
