<x-layouts.app title="Scheme of work">
    <x-page-header kicker="Teaching" title="Scheme of work" description="The topic for each week of the term, by subject and class. New lesson notes start from that week’s topic.">
        <x-slot:actions>
            <x-button variant="secondary" icon="notebook-text" :href="route('school.lesson-notes.index')">Lesson notes</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" class="grid grid-cols-1 gap-2 rounded-2xl border border-line bg-white p-3 sm:grid-cols-3" x-data>
        <select name="subject" class="field py-2" x-on:change="$el.form.requestSubmit()" aria-label="Subject">
            @foreach ($subjects as $id => $name)<option value="{{ $id }}" @selected($subjectId === $id)>{{ $name }}</option>@endforeach
        </select>
        <select name="level" class="field py-2" x-on:change="$el.form.requestSubmit()" aria-label="Class">
            @foreach ($levels as $id => $name)<option value="{{ $id }}" @selected($levelId === $id)>{{ $name }}</option>@endforeach
        </select>
        <select name="term" class="field py-2" x-on:change="$el.form.requestSubmit()" aria-label="Term">
            @foreach ([1 => 'First term', 2 => 'Second term', 3 => 'Third term'] as $sequence => $label)<option value="{{ $sequence }}" @selected($termSequence === $sequence)>{{ $label }}</option>@endforeach
        </select>
    </form>

    <form method="POST" action="{{ route('school.schemes.save') }}" class="flex flex-col gap-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="subject_id" value="{{ $subjectId }}">
        <input type="hidden" name="class_level_id" value="{{ $levelId }}">
        <input type="hidden" name="term_sequence" value="{{ $termSequence }}">

        <x-card :padding="false">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] border-collapse text-left text-[15px]">
                    <thead>
                        <tr class="text-xs font-semibold tracking-[0.05em] text-muted uppercase">
                            <th scope="col" class="w-20 px-5 py-3">Week</th>
                            <th scope="col" class="px-3 py-3">Topic</th>
                            <th scope="col" class="px-5 py-3">Objectives</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (range(1, \App\Models\SchemeEntry::WEEKS) as $week)
                            @php($entry = $entries->get($week))
                            <tr class="border-t border-line align-top">
                                <th scope="row" class="px-5 py-3 font-semibold">{{ $week }}</th>
                                @if ($canEdit)
                                    <td class="px-3 py-2"><input type="text" name="weeks[{{ $week }}][topic]" value="{{ old("weeks.{$week}.topic", $entry?->topic) }}" maxlength="200" class="field py-2" placeholder="{{ $week === 13 ? 'Revision and examination' : 'Topic' }}" aria-label="Week {{ $week }} topic"></td>
                                    <td class="px-5 py-2"><textarea name="weeks[{{ $week }}][objectives]" rows="1" class="field resize-y py-2" aria-label="Week {{ $week }} objectives">{{ old("weeks.{$week}.objectives", $entry?->objectives) }}</textarea></td>
                                @else
                                    <td class="px-3 py-3">{{ $entry?->topic ?? '—' }}</td>
                                    <td class="px-5 py-3 text-sm whitespace-pre-line text-muted">{{ $entry?->objectives }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        @if ($canEdit)
            <div class="sticky bottom-[calc(0.75rem+var(--tabbar-h,0px))] z-10 flex flex-wrap items-center gap-3 rounded-2xl border border-line bg-white/95 p-3 shadow-panel backdrop-blur sm:bottom-4">
                <x-button variant="brand" icon="check">Save scheme</x-button>
                <p class="m-0 text-sm text-muted">Clear a topic to remove that week.</p>
            </div>
        @endif
    </form>
</x-layouts.app>
