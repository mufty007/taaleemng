{{-- The admission letter as the family opens it from the school's link: read, accept, print. --}}
<x-layouts.base :title="'Admission letter · '.$school->name">
    <x-slot:head>
        <style>@media print { @page { size: A4 portrait; margin: 14mm; } }</style>
    </x-slot:head>

    <div class="no-print sticky top-0 z-10 border-b border-line bg-white/90 backdrop-blur">
        <div class="mx-auto flex max-w-[210mm] flex-wrap items-center justify-between gap-3 px-4 py-3">
            <span class="text-sm font-semibold">{{ $school->name }}</span>
            <div class="flex flex-wrap items-center gap-2">
                @if ($acceptUrl)
                    <form method="POST" action="{{ $acceptUrl }}" data-native>
                        @csrf
                        <x-button variant="brand" icon="check">Accept the offer</x-button>
                    </form>
                @endif
                <x-button variant="secondary" icon="printer" type="button" onclick="window.print()">Print or save as PDF</x-button>
            </div>
        </div>
    </div>

    <div class="flex flex-col gap-4 px-4 py-6 print:block print:p-0">
        @if (session('status'))
            <div class="no-print mx-auto w-full max-w-[210mm] rounded-2xl border border-naija/20 bg-naija-50 px-5 py-3 text-[15px] font-medium text-naija-700" role="status">{{ session('status') }}</div>
        @elseif ($letter->applicant->accepted_at)
            <div class="no-print mx-auto w-full max-w-[210mm] rounded-2xl border border-naija/20 bg-naija-50 px-5 py-3 text-[15px] font-medium text-naija-700">You accepted this offer on {{ $letter->applicant->accepted_at->format('j F Y') }}.</div>
        @endif

        @include('admissions.partials.letter', ['letter' => $letter, 'school' => $school])
    </div>
</x-layouts.base>
