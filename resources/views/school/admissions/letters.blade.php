{{-- Admission letters to print: one applicant, or every offer at once, one letter per A4 page. --}}
<x-layouts.base :title="$title">
    <x-slot:head>
        <style>
            @media print {
                @page { size: A4 portrait; margin: 14mm; }
                .letter-page { break-after: page; }
                .letter-page:last-child { break-after: auto; }
            }
        </style>
    </x-slot:head>

    <x-print.toolbar width="max-w-[210mm]">
        <span class="text-sm text-muted">{{ $letters->count() }} {{ str('letter')->plural($letters->count()) }}</span>
    </x-print.toolbar>

    <div class="flex flex-col gap-6 px-4 py-6 print:block print:p-0">
        @foreach ($letters as $letter)
            @include('admissions.partials.letter', ['letter' => $letter, 'school' => $school])
        @endforeach
    </div>
</x-layouts.base>
