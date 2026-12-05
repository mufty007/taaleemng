{{-- The school's letterhead on a PDF: logo (or initials), name and contacts, and what the document is. --}}
<div class="accent"></div>
<table class="letterhead">
    <tr>
        <td class="crest">
            @if ($logo)
                <img src="{{ $logo }}" alt="">
            @else
                <div class="initials">{{ $school->initials() }}</div>
            @endif
        </td>
        <td style="padding-bottom: 12px;">
            <div class="school-name">{{ $school->name }}</div>
            @if ($school->motto)<div class="small" style="font-style: italic;">“{{ $school->motto }}”</div>@endif
            <div class="small">{{ collect([$school->address, $school->lga, $school->state])->filter()->join(', ') }}</div>
            <div class="small">{{ collect([$school->phone, $school->email, $school->website])->filter()->join(' · ') }}</div>
        </td>
        <td class="doc">
            <span class="doc-label">{{ $document }}</span>
            @isset($heading)<div class="doc-title">{{ $heading }}</div>@endisset
            @isset($subheading)<div class="small">{{ $subheading }}</div>@endisset
        </td>
    </tr>
</table>
