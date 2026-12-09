<x-layouts.print title="Gate pass" document="Exeat · gate pass" :school="$school" page="A5" width="max-w-[640px]">
    <x-slot:meta>
        <div class="mt-1.5 font-mono text-2xl font-bold tracking-[0.12em]">{{ $exeat->passCode() }}</div>
        <div class="text-sm text-muted">Pass code</div>
    </x-slot:meta>

    <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-3 py-5 text-[15px]">
        <dt class="text-muted">Student</dt>
        <dd class="m-0 font-semibold">{{ $exeat->student->fullName() }} · {{ $exeat->student->admission_no }}{{ $exeat->student->currentEnrolment?->classArm ? ' · '.$exeat->student->currentEnrolment->classArm->displayName() : '' }}</dd>
        <dt class="text-muted">Reason</dt>
        <dd class="m-0">{{ $exeat->reason }}{{ $exeat->destination ? ' · to '.$exeat->destination : '' }}</dd>
        <dt class="text-muted">Collected by</dt>
        <dd class="m-0">{{ $exeat->collected_by }}{{ $exeat->collector_relationship ? ' ('.$exeat->collector_relationship.')' : '' }}{{ $exeat->collector_phone ? ' · '.\App\Models\User::displayPhone($exeat->collector_phone) : '' }}</dd>
        <dt class="text-muted">Leaves</dt>
        <dd class="m-0 font-semibold">{{ $exeat->leaves_at?->format('l j F Y, g:ia') }}</dd>
        <dt class="text-muted">Back by</dt>
        <dd class="m-0 font-semibold">{{ $exeat->returns_by?->format('l j F Y, g:ia') }}</dd>
        <dt class="text-muted">Approved by</dt>
        <dd class="m-0">{{ $exeat->approver?->name ?? '—' }} · {{ $exeat->created_at->format('j M Y') }}</dd>
    </dl>

    <div class="mt-6 grid grid-cols-2 gap-8 text-sm text-muted">
        <span class="border-t border-dashed border-line pt-1 text-center">Signed out at the gate</span>
        <span class="border-t border-dashed border-line pt-1 text-center">Signed back in</span>
    </div>
</x-layouts.print>
