<x-layouts.app :title="'Week '.$note->week.' · '.$note->topic">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.lesson-notes.index') }}" class="hover:text-ink">Lesson notes</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">Week {{ $note->week }}</span>
    </div>

    <x-page-header :kicker="($note->author?->name ?? 'Teacher').' · '.$note->term->name" :title="$note->topic">
        <x-slot:actions>
            <x-badge :tone="$note->status->tone()">{{ $note->status->label() }}</x-badge>
            <x-button data-native variant="secondary" icon="printer" :href="route('school.lesson-notes.print', $note)">Print</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <x-card>@include('school.lesson-notes._body')</x-card>

        <div class="flex flex-col gap-4">
            @if ($note->reviewed_at)
                <x-card>
                    <h2 class="m-0 text-base font-semibold">{{ $note->status->label() }}</h2>
                    <p class="m-0 mt-1 text-sm text-muted">By {{ $note->reviewer?->name ?? 'a reviewer' }}, {{ $note->reviewed_at->format('j M Y, g:ia') }}</p>
                    @if ($note->review_comment)<p class="m-0 mt-3 text-[15px] whitespace-pre-line">{{ $note->review_comment }}</p>@endif
                </x-card>
            @endif

            @if ($canReview)
                <x-card>
                    <h2 class="m-0 text-base font-semibold">Review</h2>
                    <p class="m-0 mt-1 text-sm text-muted">Submitted {{ $note->submitted_at?->format('j M, g:ia') }}.</p>
                    <form method="POST" action="{{ route('school.lesson-notes.review', $note) }}" class="mt-3 flex flex-col gap-3" x-data="{ decision: @js(old('decision', 'approve')) }">
                        @csrf
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2.5 text-sm font-semibold has-checked:border-naija has-checked:bg-naija-50"><input type="radio" name="decision" value="approve" x-model="decision" class="accent-naija"> Approve</label>
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2.5 text-sm font-semibold has-checked:border-danger has-checked:bg-danger-50"><input type="radio" name="decision" value="return" x-model="decision" class="accent-danger"> Return</label>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="review_comment" class="text-sm font-semibold">Comment <span class="font-normal text-muted" x-text="decision === 'return' ? '(needed)' : '(optional)'"></span></label>
                            <textarea id="review_comment" name="review_comment" rows="4" class="field resize-y">{{ old('review_comment') }}</textarea>
                            @error('review_comment')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                        </div>
                        <x-button variant="brand" icon="check" class="self-start">Save review</x-button>
                    </form>
                </x-card>
            @endif
        </div>
    </div>
</x-layouts.app>
