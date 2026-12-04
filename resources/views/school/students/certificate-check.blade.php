<x-layouts.school-public title="Certificate check" :school="$school">
    <div class="mx-auto flex max-w-md flex-col items-center gap-5 text-center">
        @if ($certificate)
            <span class="grid size-16 place-items-center rounded-full bg-naija-50 text-naija"><x-lucide-badge-check class="size-9" aria-hidden="true" /></span>
            <div>
                <h1 class="m-0 text-2xl font-bold tracking-[-0.02em]">Genuine leaving certificate</h1>
                <p class="m-0 mt-1 text-[15px] text-muted">{{ $school->name }} issued this certificate through Ta’aleem.</p>
            </div>
            <x-card class="w-full text-left">
                <dl class="m-0 grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-2 text-[15px]">
                    <dt class="text-muted">Name</dt><dd class="m-0 font-semibold">{{ $certificate->student->fullName() }}</dd>
                    <dt class="text-muted">Certificate no.</dt><dd class="m-0 font-mono font-semibold">{{ $certificate->serial_no }}</dd>
                    <dt class="text-muted">Last class</dt><dd class="m-0 font-semibold">{{ $certificate->last_class }}</dd>
                    <dt class="text-muted">Left</dt><dd class="m-0 font-semibold">{{ $certificate->left_on->format('j F Y') }}</dd>
                </dl>
            </x-card>
        @else
            <span class="grid size-16 place-items-center rounded-full bg-danger-50 text-danger"><x-lucide-badge-x class="size-9" aria-hidden="true" /></span>
            <div>
                <h1 class="m-0 text-2xl font-bold tracking-[-0.02em]">We can’t find this certificate</h1>
                <p class="m-0 mt-1 text-[15px] text-muted">It was not issued by {{ $school->name }} through Ta’aleem. Please contact the school.</p>
            </div>
        @endif
    </div>
</x-layouts.school-public>
