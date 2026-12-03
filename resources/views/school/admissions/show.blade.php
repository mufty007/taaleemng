@php
    use App\Enums\ApplicantStatus;
@endphp

<x-layouts.app :title="$applicant->fullName().' · Admissions'">
    <div class="flex flex-wrap items-center gap-2 text-sm text-muted" aria-label="Breadcrumb">
        <a href="{{ route('school.admissions.index', ['stage' => $applicant->status->stage()]) }}" class="hover:text-ink">Admissions</a>
        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
        <span class="text-ink">{{ $applicant->application_no }}</span>
    </div>

    <x-page-header :kicker="'Application '.$applicant->application_no" :title="$applicant->fullName()" :description="'Applying for '.$applicant->classLevel->name.' in '.$applicant->academicSession->name.' · '.($applicant->source === 'online' ? 'applied online' : 'recorded at the office').' on '.$applicant->created_at->format('j M Y')">
        <x-slot:actions>
            <x-badge :tone="$applicant->status->tone()" class="px-3 py-1.5 text-sm">{{ $applicant->status->label() }}</x-badge>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,24rem)]">
        <x-tabs :tabs="['child' => 'Child', 'parent' => 'Parent', 'notes' => 'Exam & notes']" label="Application">
            <x-tab name="child">
                <x-card>
                    <dl class="m-0 grid grid-cols-1 gap-x-8 gap-y-4 text-[15px] sm:grid-cols-2">
                        @foreach ([
                            'Full name' => $applicant->fullName(),
                            'Gender' => $applicant->gender->label(),
                            'Date of birth' => $applicant->date_of_birth ? $applicant->date_of_birth->format('j F Y').' ('.$applicant->date_of_birth->age.' years)' : null,
                            'Religion' => $applicant->religion,
                            'State of origin' => $applicant->state_of_origin,
                            'Current or last school' => $applicant->previous_school,
                            'Home address' => $applicant->address,
                        ] as $label => $value)
                            <div>
                                <dt class="text-sm text-muted">{{ $label }}</dt>
                                <dd class="m-0 mt-0.5 font-medium">{{ $value ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-card>
            </x-tab>
            <x-tab name="parent">
                <x-card>
                    <dl class="m-0 grid grid-cols-1 gap-x-8 gap-y-4 text-[15px] sm:grid-cols-2">
                        @foreach ([
                            'Name' => $applicant->guardianName(),
                            'Relationship' => \App\Enums\GuardianRelationship::tryFrom($applicant->guardian_relationship)?->label(),
                            'Phone' => $applicant->guardian_phone,
                            'Email' => $applicant->guardian_email,
                            'Occupation' => $applicant->guardian_occupation,
                        ] as $label => $value)
                            <div>
                                <dt class="text-sm text-muted">{{ $label }}</dt>
                                <dd class="m-0 mt-0.5 font-medium">{{ $value ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    <div class="mt-5 flex flex-wrap gap-2 border-t border-line pt-4">
                        <x-button variant="soft" size="sm" icon="phone" :href="'tel:'.$applicant->guardian_phone">Call</x-button>
                        @if ($applicant->guardian_email)
                            <x-button variant="soft" size="sm" icon="mail" :href="'mailto:'.$applicant->guardian_email">Email</x-button>
                        @endif
                    </div>
                </x-card>
            </x-tab>
            <x-tab name="notes">
                <x-card>
                    <form method="POST" action="{{ route('school.admissions.update', $applicant) }}" class="flex flex-col gap-4">
                        @csrf
                        @method('PATCH')
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-field label="Entrance exam" name="exam_at" type="datetime-local" :value="$applicant->exam_at?->format('Y-m-d\TH:i')" />
                            <x-field label="Exam score (out of 100)" name="exam_score" type="number" step="0.5" min="0" max="100" inputmode="decimal" :value="$applicant->exam_score" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="notes" class="text-sm font-semibold">Notes</label>
                            <textarea id="notes" name="notes" rows="4" class="field resize-y" placeholder="Interview notes, documents seen, sibling at the school…">{{ old('notes', $applicant->notes) }}</textarea>
                        </div>
                        <x-button variant="secondary" class="self-start">Save</x-button>
                    </form>
                </x-card>
            </x-tab>
        </x-tabs>

        <div class="flex flex-col gap-5">
            @if ($applicant->status === ApplicantStatus::Enrolled && $applicant->student)
                <x-card>
                    <h2 class="m-0 text-base font-semibold">Enrolled</h2>
                    <p class="m-0 mt-1 text-[15px] text-muted">Now a student with admission number <span class="font-mono font-semibold text-ink">{{ $applicant->student->admission_no }}</span>.</p>
                    <x-button variant="soft" size="sm" icon="arrow-right" class="mt-4" :href="route('school.students.show', $applicant->student)">Open student record</x-button>
                </x-card>
            @endif

            @if ($letterWhatsApp !== false)
                <x-card>
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="m-0 text-base font-semibold">Admission letter</h2>
                            <p class="m-0 mt-1 text-sm text-muted">
                                @if ($applicant->accepted_at)
                                    Accepted {{ $applicant->accepted_at->format('j M Y') }}.
                                @elseif ($applicant->letter_sent_at)
                                    Emailed {{ $applicant->letter_sent_at->format('j M Y, g:ia') }}.
                                @else
                                    Dated {{ ($applicant->offered_at ?? now())->format('j M Y') }}. Send it so the family can read and accept it online.
                                @endif
                            </p>
                        </div>
                        <span class="grid size-10 flex-none place-items-center rounded-xl bg-sky-50 text-sky"><x-lucide-file-badge class="size-5" aria-hidden="true" /></span>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <x-button data-native size="sm" variant="secondary" icon="printer" :href="route('school.admissions.letter', $applicant)">Print</x-button>
                        @if ($applicant->guardian_email)
                            <form method="POST" action="{{ route('school.admissions.letter.email', $applicant) }}">
                                @csrf
                                <x-button size="sm" variant="soft" icon="mail">Email</x-button>
                            </form>
                        @endif
                        @if ($letterWhatsApp)
                            <x-button size="sm" variant="soft" icon="message-circle" :href="$letterWhatsApp" target="_blank" rel="noopener">WhatsApp</x-button>
                        @endif
                    </div>
                </x-card>
            @endif

            @if ($applicant->status->canEnrol())
                <x-card>
                    <h2 class="m-0 text-base font-semibold">Enrol {{ $applicant->first_name }}</h2>
                    <p class="m-0 mt-1 text-sm text-muted">Gives an admission number, a place in {{ $applicant->academicSession->name }}, and logins for {{ $applicant->first_name }} and the parent.</p>
                    <form method="POST" action="{{ route('school.admissions.enrol', $applicant) }}" class="mt-4 flex flex-col gap-3">
                        @csrf
                        <x-select-field label="Class" name="class_arm_id" :options="$arms->mapWithKeys(fn ($arm) => [$arm->id => $arm->displayName().($arm->stream ? ' · '.$arm->stream->name : '')])->all()" placeholder="Choose a class" required />
                        <x-button variant="brand" icon="user-plus">Enrol as a student</x-button>
                    </form>
                </x-card>
            @endif

            @if ($applicant->examSittings->isNotEmpty() || $exams->isNotEmpty() || in_array($applicant->status, [ApplicantStatus::Submitted, ApplicantStatus::Screening, ApplicantStatus::ExamScheduled], true))
                <x-card>
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="m-0 text-base font-semibold">Entrance exam</h2>
                        <a href="{{ route('school.admissions.exams.index') }}" class="text-sm font-semibold text-brand-600 hover:text-ink">All exams</a>
                    </div>

                    @foreach ($applicant->examSittings as $sitting)
                        @php
                            [$progressLabel, $progressTone] = $sitting->progress();
                            $percent = $sitting->percent();
                            $passed = $sitting->exam->passes($percent);
                        @endphp
                        <div class="mt-4 rounded-xl border border-line p-4">
                            <div class="flex items-start justify-between gap-3">
                                <a href="{{ route('school.admissions.exams.show', $sitting->exam) }}" class="min-w-0 font-semibold hover:text-brand-600">{{ $sitting->exam->title }}</a>
                                <x-badge :tone="$progressTone">{{ $progressLabel }}</x-badge>
                            </div>

                            @if ($sitting->hasResult())
                                <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span class="text-2xl font-bold tabular-nums">{{ rtrim(rtrim(number_format($percent, 1), '0'), '.') }}%</span>
                                    <span class="text-sm text-muted">{{ rtrim(rtrim(number_format($sitting->score, 1), '0'), '.') }} / {{ $sitting->max_score }}</span>
                                    @if ($passed !== null)<x-badge :tone="$passed ? 'naija' : 'danger'">{{ $passed ? 'Passed' : 'Below pass' }}</x-badge>@endif
                                </div>
                                @if ($sitting->exam->isOnline() && $sitting->hasStarted())
                                    <a href="{{ route('school.admissions.sittings.show', $sitting) }}" class="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-brand-600 hover:text-ink">See answers <x-lucide-chevron-right class="size-4" aria-hidden="true" /></a>
                                @endif
                            @elseif ($sitting->hasStarted())
                                <p class="m-0 mt-2 text-sm text-muted">Started {{ $sitting->started_at->format('g:ia') }}. The score shows here when {{ $applicant->first_name }} hands in.</p>
                            @else
                                <div class="mt-3 rounded-xl bg-canvas px-4 py-3" x-data="{ copied: false }">
                                    <div class="text-xs font-semibold tracking-[0.12em] text-muted uppercase">Exam code</div>
                                    <button type="button" class="mt-0.5 flex items-center gap-2 font-mono text-2xl font-bold tracking-[0.12em] hover:text-brand-600" x-on:click="navigator.clipboard.writeText(@js($sitting->displayCode())); copied = true; setTimeout(() => copied = false, 1500)" title="Copy code">
                                        {{ $sitting->displayCode() }}
                                        <x-lucide-copy class="size-4 text-muted" aria-hidden="true" x-show="! copied" />
                                        <x-lucide-check class="size-4 text-naija" aria-hidden="true" x-show="copied" x-cloak />
                                    </button>
                                    <div @class(['text-xs', 'text-danger' => $sitting->codeHasExpired(), 'text-muted' => ! $sitting->codeHasExpired()])>{{ $sitting->codeHasExpired() ? 'Expired on' : 'Works until' }} {{ $sitting->code_expires_at->format('l j F') }}{{ $sitting->exam->isOnline() ? ' · '.str_replace(['https://', 'http://'], '', $roomLink) : ' · on paper' }}</div>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    @if ($invites[$sitting->id])
                                        <x-button size="sm" variant="soft" icon="message-circle" :href="$invites[$sitting->id]" target="_blank" rel="noopener">WhatsApp</x-button>
                                    @endif
                                    @if ($applicant->guardian_email)
                                        <form method="POST" action="{{ route('school.admissions.sittings.email', $sitting) }}">
                                            @csrf
                                            <x-button size="sm" variant="soft" icon="mail">Email</x-button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('school.admissions.sittings.code', $sitting) }}" data-confirm="The code {{ $sitting->displayCode() }} stops working. Send the new one to the family." data-confirm-title="Give a new code?" data-confirm-action="New code" data-confirm-tone="brand">
                                        @csrf
                                        <x-button size="sm" variant="ghost" icon="refresh-cw">New code</x-button>
                                    </form>
                                    <form method="POST" action="{{ route('school.admissions.sittings.destroy', $sitting) }}" data-confirm="{{ $applicant->first_name }}’s code stops working. The application stays." data-confirm-title="Take off this exam?" data-confirm-action="Take off">
                                        @csrf
                                        @method('DELETE')
                                        <x-button size="sm" variant="ghost" icon="user-minus">Take off</x-button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @endforeach

                    @if ($exams->isNotEmpty())
                        <div x-data="{ booking: @js($applicant->examSittings->isEmpty() || $errors->exam->isNotEmpty()) }">
                            <button type="button" x-show="! booking" x-on:click="booking = true" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-600 hover:text-ink"><x-lucide-plus class="size-4" aria-hidden="true" /> Book another exam</button>
                            <form method="POST" action="{{ route('school.admissions.sittings.store', $applicant) }}" class="mt-4 flex flex-col gap-3" x-show="booking" @if ($applicant->examSittings->isNotEmpty() && $errors->exam->isEmpty()) x-cloak @endif>
                                @csrf
                                @if ($applicant->examSittings->isEmpty())
                                    <p class="m-0 text-sm text-muted">Book {{ $applicant->first_name }} for an exam. You get a code to send to the parent, who opens the exam with it at home or at the school.</p>
                                @endif
                                <x-select-field label="Exam" name="entrance_exam_id" :options="$exams->all()" bag="exam" placeholder="Choose an exam" required />
                                <x-field label="Date and time" name="exam_at" id="sitting_exam_at" type="datetime-local" bag="exam" :value="$applicant->exam_at?->format('Y-m-d\TH:i')" hint="Optional. Goes in the message to the parent." />
                                <x-button variant="brand" icon="ticket" class="self-start">Book and get a code</x-button>
                            </form>
                        </div>
                    @elseif ($applicant->examSittings->isEmpty())
                        <p class="m-0 mt-2 text-sm text-muted">Set up an entrance exam first. Then you can book {{ $applicant->first_name }} for it and send a code.</p>
                        <x-button size="sm" variant="soft" icon="plus" class="mt-3" :href="route('school.admissions.exams.index')">Set up an exam</x-button>
                    @endif
                </x-card>
            @endif

            @if ($nextSteps)
                <x-card>
                    <h2 class="m-0 text-base font-semibold">Next step</h2>
                    <form method="POST" action="{{ route('school.admissions.update', $applicant) }}" class="mt-3 flex flex-col gap-3" x-data="{ status: @js(old('status', '')) }">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="notes" value="{{ $applicant->notes }}">
                        <div class="flex flex-col gap-2" role="radiogroup" aria-label="Move the application to">
                            @foreach ($nextSteps as $step)
                                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-line px-3.5 py-2.5 text-[15px] has-checked:border-brand-600 has-checked:bg-brand-50">
                                    <input type="radio" name="status" value="{{ $step->value }}" x-model="status" class="accent-brand-600">
                                    {{ $step->label() }}
                                </label>
                            @endforeach
                        </div>
                        <div x-show="status === @js(ApplicantStatus::ExamScheduled->value)" x-cloak>
                            <x-field label="Exam date and time" name="exam_at" id="next_exam_at" type="datetime-local" :value="$applicant->exam_at?->format('Y-m-d\TH:i')" />
                        </div>
                        @if ($applicant->guardian_email)
                            <label class="flex items-center gap-2.5 text-sm" x-show="status === @js(ApplicantStatus::Offered->value)" x-cloak>
                                <input type="checkbox" name="send_letter" value="1" class="size-4 accent-brand-600" checked> Email the admission letter to {{ $applicant->guardian_first_name }}
                            </label>
                        @endif
                        @error('status')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                        <x-button class="self-start" x-bind:disabled="! status">Update</x-button>
                    </form>
                </x-card>
            @endif
        </div>
    </div>
</x-layouts.app>
