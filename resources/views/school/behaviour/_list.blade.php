{{-- Behaviour records, newest first. --}}
@foreach ($records as $record)
    <div class="flex items-start gap-3 border-b border-line px-5 py-3.5 last:border-b-0">
        <span @class(['grid size-9 flex-none place-items-center rounded-xl', 'bg-naija-50 text-naija-700' => $record->kind === \App\Enums\BehaviourKind::Merit, 'bg-danger-50 text-danger' => $record->kind !== \App\Enums\BehaviourKind::Merit])>
            <x-dynamic-component :component="'lucide-'.$record->kind->icon()" class="size-[18px]" aria-hidden="true" />
        </span>
        <div class="min-w-0 flex-1">
            <div class="font-semibold">
                @if ($showStudent ?? true)
                    <a href="{{ route('school.students.show', $record->student) }}#behaviour" class="hover:text-brand-600">{{ $record->student->registerName() }}</a>
                    <span class="font-normal text-muted">· {{ $record->student->currentEnrolment?->classArm?->displayName() }}</span>
                @else
                    {{ $record->category->label() }}
                @endif
            </div>
            <div class="text-sm text-muted">
                @if ($showStudent ?? true){{ $record->category->label() }} · @endif{{ $record->occurred_on->format('D j M') }} · {{ $record->recorder?->name ?? 'Staff' }}{{ $record->share_with_parents ? ' · shared with parents' : '' }}
            </div>
            <p class="m-0 mt-1 text-[15px] whitespace-pre-line">{{ $record->description }}</p>
            @if ($record->action)
                <p class="m-0 mt-1 text-sm font-semibold text-danger">{{ $record->action->label() }}{{ $record->action_until ? ' until '.$record->action_until->format('j M') : '' }}</p>
            @endif
        </div>
        <span @class(['flex-none font-mono text-sm font-bold', 'text-naija-700' => $record->points > 0, 'text-danger' => $record->points < 0])>{{ $record->points > 0 ? '+' : '' }}{{ $record->points }}</span>
        @if (auth()->user()->can('behaviour.manage') || $record->recorded_by === auth()->id())
            <form method="POST" action="{{ route('school.behaviour.destroy', $record) }}" data-confirm="This record will be removed." data-confirm-title="Remove it?" data-confirm-action="Remove">
                @csrf
                @method('DELETE')
                <button class="grid size-8 place-items-center rounded-lg text-muted hover:bg-danger-50 hover:text-danger" aria-label="Remove"><x-lucide-trash-2 class="size-4" aria-hidden="true" /></button>
            </form>
        @endif
    </div>
@endforeach
