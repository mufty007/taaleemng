@php
    $student = $certificate->student;
    $school = $currentSchool;
@endphp

<x-layouts.print :title="'Leaving certificate '.$certificate->serial_no" document="Leaving certificate" :school="$school">
    <x-slot:meta>
        <div class="mt-1 font-mono text-xs text-muted">No. {{ $certificate->serial_no }}</div>
        <div class="text-xs text-muted">{{ $certificate->created_at->format('j F Y') }}</div>
    </x-slot:meta>

    <div class="flex flex-col items-center py-6 text-center">
        <p class="m-0 text-sm font-semibold tracking-[0.2em] text-brand-600 uppercase">This is to certify that</p>
        <h2 class="m-0 mt-3 text-3xl font-bold tracking-[-0.02em]">{{ $student->registerName() }}</h2>
        <p class="m-0 mt-1 font-mono text-sm text-muted">Admission no. {{ $student->admission_no }}</p>
    </div>

    <dl class="m-0 grid grid-cols-1 gap-x-8 gap-y-3 rounded-2xl border border-line p-5 text-[15px] sm:grid-cols-2">
        <div><dt class="text-sm text-muted">Admitted</dt><dd class="m-0 font-semibold">{{ $certificate->admitted_on?->format('j F Y') ?? '—' }}</dd></div>
        <div><dt class="text-sm text-muted">Left</dt><dd class="m-0 font-semibold">{{ $certificate->left_on->format('j F Y') }}</dd></div>
        <div><dt class="text-sm text-muted">Last class</dt><dd class="m-0 font-semibold">{{ $certificate->last_class }}</dd></div>
        <div><dt class="text-sm text-muted">Reason for leaving</dt><dd class="m-0 font-semibold">{{ $certificate->reason->label() }}</dd></div>
        <div><dt class="text-sm text-muted">Conduct</dt><dd class="m-0 font-semibold">{{ $certificate->conduct }}</dd></div>
        <div><dt class="text-sm text-muted">Date of birth</dt><dd class="m-0 font-semibold">{{ $student->date_of_birth?->format('j F Y') ?? '—' }}</dd></div>
        @if ($certificate->remarks)
            <div class="sm:col-span-2"><dt class="text-sm text-muted">Remarks</dt><dd class="m-0 whitespace-pre-line">{{ $certificate->remarks }}</dd></div>
        @endif
    </dl>

    <div class="mt-10 grid grid-cols-[1fr_1fr_auto] items-end gap-8 text-sm">
        <div class="border-t border-ink pt-1.5"><div class="font-semibold">Principal</div><div class="text-muted">Signature and date</div></div>
        <div class="border-t border-ink pt-1.5"><div class="font-semibold">School stamp</div></div>
        <div class="flex flex-col items-center gap-1">
            <div class="size-[24mm] [&>svg]:size-full">{{ \App\Support\QrCode::svg(route('certificates.verify', ['school' => $school->slug, 'ulid' => $certificate->ulid]), 160) }}</div>
            <span class="text-[10px] text-muted">Scan to check</span>
        </div>
    </div>
</x-layouts.print>
