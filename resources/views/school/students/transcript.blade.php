@php
    $student = $transcript->student;
    $trim = fn (float $value): string => rtrim(rtrim(number_format($value, 1), '0'), '.');
@endphp

<x-layouts.print :title="$student->fullName().' transcript'" document="Academic transcript" :school="$currentSchool" page="A4 landscape" width="max-w-[1100px]">
    <x-slot:meta>
        <div class="mt-1.5 text-lg font-bold">{{ $student->registerName() }}</div>
        <div class="font-mono text-sm text-muted">{{ $student->admission_no }}</div>
    </x-slot:meta>

    <section class="grid grid-cols-2 gap-x-8 gap-y-1.5 border-b border-line py-4 text-sm sm:grid-cols-4">
        <div><span class="text-muted">Date of birth</span><div class="font-semibold">{{ $student->date_of_birth?->format('j F Y') ?? '—' }}</div></div>
        <div><span class="text-muted">Admitted</span><div class="font-semibold">{{ $student->admitted_on?->format('j F Y') ?? '—' }}</div></div>
        <div><span class="text-muted">Current class</span><div class="font-semibold">{{ $student->currentEnrolment?->classArm?->displayName() ?? $student->status->label() }}</div></div>
        <div><span class="text-muted">Sessions on record</span><div class="font-semibold">{{ $transcript->sessions->count() }}</div></div>
    </section>

    @forelse ($transcript->sessions as $session)
        <section class="mt-5 break-inside-avoid">
            <h2 class="m-0 text-base font-bold">{{ $session['session'] }} session · {{ $session['class'] }}</h2>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full border-collapse text-[13px]">
                    <thead>
                        <tr class="bg-brand-50 text-left">
                            <th scope="col" class="border border-line px-2 py-1.5">Subject</th>
                            @foreach ($session['terms'] as $term)
                                <th scope="col" class="border border-line px-2 py-1.5 text-center" colspan="2">{{ $term['term']->name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transcript->subjects as $subject)
                            @continue(collect($session['terms'])->every(fn ($term) => ! isset($term['subjects'][$subject])))
                            <tr>
                                <th scope="row" class="border border-line px-2 py-1 text-left font-medium">{{ $subject }}</th>
                                @foreach ($session['terms'] as $term)
                                    @php($mark = $term['subjects'][$subject] ?? null)
                                    <td class="border border-line px-2 py-1 text-right tabular-nums">{{ $mark ? $trim($mark['total']) : '—' }}</td>
                                    <td class="border border-line px-2 py-1 text-center font-semibold">{{ $mark['grade'] ?? '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-semibold">
                            <th scope="row" class="border border-line px-2 py-1.5 text-left">Average · position</th>
                            @foreach ($session['terms'] as $term)
                                <td class="border border-line px-2 py-1.5 text-right tabular-nums" colspan="2">{{ $term['average'] !== null ? $trim($term['average']) : '—' }}{{ $term['position'] ? ' · '.$term['position'].' of '.$term['size'] : '' }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    @empty
        <p class="mt-6 text-center text-muted">No results on record yet.</p>
    @endforelse

    <div class="mt-8 grid grid-cols-2 gap-8 text-sm break-inside-avoid">
        <div class="border-t border-ink pt-1.5"><div class="font-semibold">Principal</div><div class="text-muted">Signature and date</div></div>
        <div class="border-t border-ink pt-1.5"><div class="font-semibold">School stamp</div></div>
    </div>
</x-layouts.print>
