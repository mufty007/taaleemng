{{-- A parent's conversation with the school, as either side sees it. Expects $messages and $viewerIsSchool. --}}
@foreach ($messages as $message)
    @php($mine = $message->from_school === $viewerIsSchool)
    <div @class(['flex', 'justify-end' => $mine]) id="m-{{ $message->id }}">
        <div @class(['max-w-[85%] rounded-2xl px-4 py-3 sm:max-w-[70%]', 'bg-brand-600 text-white' => $mine, 'border border-line bg-white' => ! $mine])>
            <div @class(['mb-1 text-xs font-semibold', 'text-brand-100' => $mine, 'text-muted' => ! $mine])>
                {{ $message->from_school ? ($message->user?->name ?? 'The school').' · school' : ($message->user?->name ?? 'Parent') }}
                · {{ $message->created_at->isToday() ? $message->created_at->format('g:ia') : $message->created_at->format('j M, g:ia') }}
            </div>
            <div class="text-[15px] whitespace-pre-line [overflow-wrap:anywhere]">{{ $message->body }}</div>
        </div>
    </div>
@endforeach
