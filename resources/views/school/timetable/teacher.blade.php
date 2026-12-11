<x-layouts.app :title="'Timetable · '.$staff->fullName()">
    <x-page-header kicker="Timetable" :title="$staff->fullName()" :description="$lessonCount.' '.\Illuminate\Support\Str::plural('lesson', $lessonCount).' a week'.($staff->designation ? ' · '.$staff->designation : '')">
        <x-slot:actions>
            <x-button data-native variant="secondary" icon="printer" :href="route('school.timetable.print', ['kind' => 'teacher', 'ulid' => $staff->ulid])">Print</x-button>
        </x-slot:actions>
    </x-page-header>

    @if ($otherSchoolClashes->isNotEmpty())
        <div class="flex items-start gap-3 rounded-2xl border border-danger/30 bg-danger-50 px-5 py-4 text-sm" role="alert">
            <x-lucide-triangle-alert class="mt-0.5 size-5 flex-none text-danger" aria-hidden="true" />
            <div class="min-w-0 flex-1">
                <p class="m-0 font-semibold text-ink">{{ $otherSchoolClashes->count() }} {{ \Illuminate\Support\Str::plural('lesson', $otherSchoolClashes->count()) }} here {{ $otherSchoolClashes->count() === 1 ? 'clashes' : 'clash' }} with {{ $staff->first_name }}’s timetable at another school</p>
                <ul class="m-0 mt-1.5 list-none p-0 text-muted">
                    @foreach ($otherSchoolClashes->take(8) as $clash)
                        <li>{{ \App\Models\Period::DAYS[$clash['day']] }} {{ $clash['here']->period->times() }}: {{ $clash['here']->classSubject->subject->name }} {{ $clash['here']->classArm->displayName() }} here, {{ $clash['class'] }} at {{ $clash['school'] }} ({{ \Illuminate\Support\Carbon::parse($clash['starts_at'])->format('g:i') }} – {{ \Illuminate\Support\Carbon::parse($clash['ends_at'])->format('g:i') }})</li>
                    @endforeach
                </ul>
                <p class="m-0 mt-1.5 text-muted">Move these lessons, or agree the days with the other school.</p>
            </div>
        </div>
    @endif

    @include('school.timetable._tabs', ['current' => 'teachers'])

    @if ($teachers->isNotEmpty())
        <form method="GET" class="flex items-center gap-2" x-data x-on:change="window.location.assign(@js(route('school.timetable.teacher', '__staff__')).replace('__staff__', $event.target.value))">
            <label for="teacher" class="text-sm font-semibold">Teacher</label>
            <select id="teacher" class="field w-64 bg-white py-2">
                @foreach ($teachers as $teacher)
                    <option value="{{ $teacher->ulid }}" @selected($teacher->is($staff))>{{ $teacher->fullName() }}</option>
                @endforeach
            </select>
        </form>
    @endif

    <x-card :padding="false" class="p-2">
        @include('school.timetable._week', ['show' => 'teacher'])
    </x-card>
</x-layouts.app>
