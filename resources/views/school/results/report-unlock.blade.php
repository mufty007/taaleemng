<x-layouts.school-public :title="$student->first_name.'’s report card'" :school="$school" width="max-w-md">
    <div class="flex flex-col gap-6">
        <div class="flex flex-col items-center gap-4 text-center">
            <span class="grid size-14 place-items-center rounded-2xl bg-brand-50 text-brand-600"><x-lucide-shield-check class="size-7" aria-hidden="true" /></span>
            <div>
                <h1 class="m-0 text-2xl font-bold tracking-[-0.02em]">{{ $student->first_name }}’s {{ $term->name }} report card</h1>
                <p class="m-0 mt-1.5 text-[15px] text-muted">{{ $term->academicSession->name }} session. To keep children’s results private, confirm you are the parent first.</p>
            </div>
        </div>

        @if ($hasPhone)
            <form method="POST" action="{{ request()->fullUrl() }}" class="flex flex-col gap-4 rounded-3xl border border-line bg-white p-5 shadow-card sm:p-6">
                @csrf
                <x-field label="Your phone number" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="0803 123 4567" hint="The number you gave the school." required autofocus />
                <x-button variant="brand" size="lg" icon="file-text" class="w-full">Open the report card</x-button>
            </form>
        @else
            <div class="rounded-3xl border border-line bg-white p-5 text-[15px] text-muted sm:p-6">
                The school has no phone number for {{ $student->first_name }}’s parents, so this link can’t be opened. Sign in to the parent portal, or use a result checker card.
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm">
            <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 font-semibold text-brand-600 hover:text-ink"><x-lucide-log-in class="size-4" aria-hidden="true" /> Parent login</a>
            <a href="{{ route('results.check', $school) }}" class="inline-flex items-center gap-1.5 font-semibold text-brand-600 hover:text-ink"><x-lucide-ticket class="size-4" aria-hidden="true" /> Use a result checker card</a>
        </div>
    </div>
</x-layouts.school-public>
