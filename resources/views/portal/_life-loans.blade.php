<x-card :padding="false">
    <h2 class="m-0 border-b border-line px-5 py-3.5 text-base font-semibold">Library books</h2>
    @foreach ($life['loans'] as $loan)
        <div class="flex items-center justify-between gap-3 border-b border-line px-5 py-3 text-sm last:border-b-0">
            <span class="font-semibold">{{ $loan->book->title }}</span>
            <x-badge :tone="$loan->isOverdue() ? 'danger' : 'sky'">{{ $loan->isOverdue() ? 'Overdue since '.$loan->due_on->format('j M') : 'Due '.$loan->due_on->format('j M') }}</x-badge>
        </div>
    @endforeach
</x-card>
