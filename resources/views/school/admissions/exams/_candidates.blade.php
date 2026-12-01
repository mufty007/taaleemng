{{-- The candidates table: codes to send, scores to type in, and the ranking to offer places from. --}}
@php
    use App\Enums\ApplicantStatus;
    $passers = $sittings->filter(fn ($sitting) => $exam->passes($sitting->percent()) && in_array($sitting->applicant->status, $offerable, true))->map(fn ($sitting) => $sitting->applicant->ulid)->values();
    $rank = 0;
@endphp

@if ($sittings->isEmpty())
    <x-card>
        <x-empty-state icon="user-plus" title="No candidates yet" body="On Admissions, tick the applicants, choose “Exam booked” and pick this exam. Or open one application and book it there. Each gets a code.">
            <x-button variant="secondary" icon="arrow-right" :href="route('school.admissions.index')">Go to Admissions</x-button>
        </x-empty-state>
    </x-card>
@else
    <x-card :padding="false" x-data="{ selected: [] }">
        <div class="flex flex-wrap items-center gap-2 border-b border-line px-5 py-3.5">
            <div x-show="! selected.length" class="flex flex-wrap items-center gap-2">
                <x-button size="sm" variant="secondary" icon="save" form="scores-form">Save scores</x-button>
                <form method="POST" action="{{ route('school.admissions.exams.email', $exam) }}" data-confirm="Every family whose child hasn’t sat it yet gets the link and their code by email." data-confirm-title="Email the codes?" data-confirm-action="Send emails" data-confirm-tone="brand">
                    @csrf
                    <x-button size="sm" variant="secondary" icon="mail">Email codes</x-button>
                </form>
                @if ($passers->isNotEmpty())
                    <x-button size="sm" variant="ghost" icon="list-checks" type="button" x-on:click="selected = {{ \Illuminate\Support\Js::from($passers) }}">Select everyone who passed</x-button>
                @endif
            </div>
            <div x-show="selected.length" x-cloak class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-semibold"><span x-text="selected.length"></span> selected</span>
                <x-button size="sm" variant="brand" icon="badge-check" form="offer-form">Offer a place</x-button>
                <x-button size="sm" variant="ghost" type="button" x-on:click="selected = []">Clear</x-button>
            </div>
            <span class="ml-auto text-xs text-muted">Scores are out of {{ $max }}. {{ $exam->isOnline() ? 'A blank box keeps the computer’s mark.' : 'Clear a box to take a score off.' }}</span>
        </div>
        @if ($errors->scores->isNotEmpty() || $errors->hasAny(['applicants', 'action']))
            <p class="m-0 border-b border-line bg-danger-50 px-5 py-2.5 text-sm font-medium text-danger" role="alert">{{ $errors->scores->first() ?: ($errors->first('applicants') ?: $errors->first('action')) }}</p>
        @endif

        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px] border-collapse text-left text-[15px]">
                <thead>
                    <tr class="text-xs font-semibold tracking-[0.05em] text-muted uppercase">
                        <th scope="col" class="w-10 py-3 pl-5"><span class="sr-only">Select</span></th>
                        <th scope="col" class="w-10 px-2 py-3 text-right">#</th>
                        <th scope="col" class="px-3 py-3">Candidate</th>
                        <th scope="col" class="px-3 py-3">Code</th>
                        <th scope="col" class="px-3 py-3">Status</th>
                        <th scope="col" class="px-3 py-3">Score</th>
                        <th scope="col" class="px-3 py-3">Result</th>
                        <th scope="col" class="px-5 py-3 text-right"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sittings as $sitting)
                        @php
                            [$progressLabel, $progressTone] = $sitting->progress();
                            $percent = $sitting->percent();
                            $passed = $exam->passes($percent);
                            $applicant = $sitting->applicant;
                            $writing = $sitting->hasStarted() && ! $sitting->isHandedIn();
                        @endphp
                        <tr class="border-t border-line hover:bg-canvas" :class="selected.includes(@js($applicant->ulid)) && 'bg-brand-50/60'">
                            <td class="py-3 pl-5">
                                @if (in_array($applicant->status, $offerable, true))
                                    <input type="checkbox" name="applicants[]" value="{{ $applicant->ulid }}" form="offer-form" x-model="selected" class="size-4 rounded border-line accent-brand-600" aria-label="Select {{ $applicant->fullName() }}">
                                @endif
                            </td>
                            <td class="px-2 py-3 text-right text-sm font-semibold text-muted tabular-nums">{{ $percent !== null ? ++$rank : '' }}</td>
                            <td class="px-3 py-3">
                                <a href="{{ route('school.admissions.show', $applicant) }}" class="font-medium hover:text-brand-600">{{ $applicant->registerName() }}</a>
                                <span class="block text-xs text-muted"><span class="font-mono">{{ $applicant->application_no }}</span> · {{ $applicant->classLevel->name }}@if ($applicant->status !== ApplicantStatus::ExamScheduled) · {{ $applicant->status->label() }}@endif</span>
                            </td>
                            <td class="px-3 py-3" x-data="{ copied: false }">
                                @if ($sitting->isHandedIn())
                                    <span class="text-sm text-muted">Used</span>
                                @else
                                    <button type="button" class="group/code inline-flex items-center gap-1.5 rounded-lg font-mono text-sm font-bold tracking-wider whitespace-nowrap text-ink hover:text-brand-600" x-on:click="navigator.clipboard.writeText(@js($sitting->displayCode())); copied = true; setTimeout(() => copied = false, 1500)" title="Copy code">
                                        {{ $sitting->displayCode() }}
                                        <x-lucide-copy class="size-3.5 text-muted group-hover/code:text-brand-600" aria-hidden="true" x-show="! copied" />
                                        <x-lucide-check class="size-3.5 text-naija" aria-hidden="true" x-show="copied" x-cloak />
                                    </button>
                                    <span @class(['block text-xs', 'text-danger' => $sitting->codeHasExpired(), 'text-muted' => ! $sitting->codeHasExpired()])>{{ $sitting->codeHasExpired() ? 'Expired' : 'Until' }} {{ $sitting->code_expires_at->format('j M') }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                <x-badge :tone="$progressTone">{{ $progressLabel }}</x-badge>
                                @if ($sitting->submitted_at)<span class="mt-0.5 block text-xs text-muted">{{ $sitting->submitted_at->format('j M, g:ia') }}</span>@endif
                            </td>
                            <td class="px-3 py-3">
                                <label class="flex items-center gap-1.5 text-sm text-muted">
                                    <input type="number" name="scores[{{ $sitting->ulid }}]" form="scores-form" value="{{ old('scores.'.$sitting->ulid, $sitting->score !== null ? rtrim(rtrim(number_format($sitting->score, 2, '.', ''), '0'), '.') : '') }}" min="0" max="{{ $max }}" step="0.5" inputmode="decimal" class="field w-20 px-2.5 py-1.5 text-right tabular-nums" @disabled($writing) aria-label="Score for {{ $applicant->fullName() }}" @if ($writing) title="Writing now: the computer marks it when they hand in" @endif>
                                    / {{ $max }}
                                </label>
                                @if ($sitting->marked_by === \App\Models\EntranceExamSitting::MARKED_BY_STAFF && $sitting->hasStarted())<span class="mt-0.5 block text-xs text-gold">Changed by staff</span>@endif
                            </td>
                            <td class="px-3 py-3">
                                @if ($percent !== null)
                                    <span class="text-lg font-bold tabular-nums">{{ rtrim(rtrim(number_format($percent, 1), '0'), '.') }}%</span>
                                    @if ($passed !== null)
                                        <x-badge :tone="$passed ? 'naija' : 'danger'" class="ml-1">{{ $passed ? 'Passed' : 'Below pass' }}</x-badge>
                                    @endif
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    @if ($exam->isOnline() && $sitting->isHandedIn() && $sitting->hasStarted())
                                        <a href="{{ route('school.admissions.sittings.show', $sitting) }}" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" title="See answers" aria-label="See {{ $applicant->first_name }}’s answers"><x-lucide-file-search class="size-[18px]" aria-hidden="true" /></a>
                                    @endif
                                    @unless ($sitting->isHandedIn())
                                        @if ($invites[$sitting->id])
                                            <a href="{{ $invites[$sitting->id] }}" target="_blank" rel="noopener" class="grid size-9 place-items-center rounded-lg text-naija hover:bg-naija-50" title="Send by WhatsApp" aria-label="Send {{ $applicant->first_name }}’s code by WhatsApp"><x-lucide-message-circle class="size-[18px]" aria-hidden="true" /></a>
                                        @endif
                                        @if ($applicant->guardian_email)
                                            <button type="submit" form="email-{{ $sitting->ulid }}" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" title="Email the code" aria-label="Email {{ $applicant->first_name }}’s code"><x-lucide-mail class="size-[18px]" aria-hidden="true" /></button>
                                        @endif
                                        <button type="submit" form="code-{{ $sitting->ulid }}" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-chip hover:text-ink" title="New code" aria-label="Give {{ $applicant->first_name }} a new code"><x-lucide-refresh-cw class="size-[18px]" aria-hidden="true" /></button>
                                    @endunless
                                    @unless ($sitting->hasStarted() || $sitting->hasResult())
                                        <button type="submit" form="remove-{{ $sitting->ulid }}" class="grid size-9 place-items-center rounded-lg text-muted hover:bg-danger-50 hover:text-danger" title="Take off this exam" aria-label="Take {{ $applicant->first_name }} off this exam"><x-lucide-user-minus class="size-[18px]" aria-hidden="true" /></button>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-card>

    {{-- The forms the table's inputs and buttons belong to (forms can't sit inside table rows). --}}
    <form method="POST" action="{{ route('school.admissions.exams.scores', $exam) }}" id="scores-form">@csrf @method('PUT')</form>
    <form method="POST" action="{{ route('school.admissions.bulk') }}" id="offer-form" data-confirm="The selected applicants move to “Offered a place”. You can then enrol them from their application." data-confirm-title="Offer places?" data-confirm-action="Offer places" data-confirm-tone="brand">
        @csrf
        <input type="hidden" name="action" value="{{ ApplicantStatus::Offered->value }}">
    </form>
    @foreach ($sittings as $sitting)
        @unless ($sitting->isHandedIn())
            <form method="POST" action="{{ route('school.admissions.sittings.email', $sitting) }}" id="email-{{ $sitting->ulid }}">@csrf</form>
            <form method="POST" action="{{ route('school.admissions.sittings.code', $sitting) }}" id="code-{{ $sitting->ulid }}" data-confirm="The code {{ $sitting->displayCode() }} stops working. Send the new one to the family." data-confirm-title="Give a new code?" data-confirm-action="New code" data-confirm-tone="brand">@csrf</form>
        @endunless
        @unless ($sitting->hasStarted() || $sitting->hasResult())
            <form method="POST" action="{{ route('school.admissions.sittings.destroy', $sitting) }}" id="remove-{{ $sitting->ulid }}" data-confirm="{{ $sitting->applicant->first_name }}’s code stops working. The application stays." data-confirm-title="Take off this exam?" data-confirm-action="Take off">@csrf @method('DELETE')</form>
        @endunless
    @endforeach
@endif
