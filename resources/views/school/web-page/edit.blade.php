<x-layouts.app title="Web page">
    <x-page-header kicker="System" title="Web page" description="A simple public page for families: about the school, the classes you run, admissions, the result checker and how to reach you.">
        <x-slot:actions>
            <x-button variant="secondary" icon="external-link" :href="$pageUrl" target="_blank">{{ $site->published ? 'Open the page' : 'Preview the page' }}</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ route('school.web-page.update') }}" class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
        @csrf
        @method('PUT')

        <x-card class="flex flex-col gap-4">
            <x-field label="Headline" name="tagline" :value="$site->tagline" placeholder="e.g. A caring school where every child shines" hint="The big line at the top. Leave it empty to show “Welcome to {{ $school->name }}”." maxlength="120" />

            <div class="flex flex-col gap-1.5">
                <label for="about" class="text-sm font-semibold">About the school</label>
                <textarea id="about" name="about" rows="7" maxlength="3000" class="field resize-y" placeholder="When the school started, what you believe in, and what a day here is like.">{{ old('about', $site->about) }}</textarea>
                <p class="m-0 text-[13px] text-muted">Leave a blank line between paragraphs.</p>
                @error('about')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="highlights" class="text-sm font-semibold">Highlights</label>
                <textarea id="highlights" name="highlights" rows="5" class="field resize-y" placeholder="Small classes of 25&#10;Strong WAEC and NECO results&#10;Qur’an and Islamic Studies&#10;School bus across Ikeja">{{ old('highlights', implode("\n", $site->highlights)) }}</textarea>
                <p class="m-0 text-[13px] text-muted">One per line, up to {{ $maxHighlights }}.</p>
                @error('highlights')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-field label="Opening hours" name="hours" :value="$site->hours" placeholder="Mon to Fri, 7:30am to 3:00pm" maxlength="120" />
                <x-field label="WhatsApp number" name="whatsapp" type="tel" :value="$site->whatsapp ? \App\Models\User::displayPhone($site->whatsapp) : null" placeholder="0803 123 4567" hint="Families can message the school from the page." />
            </div>

            <label class="flex items-start gap-3 text-[15px]">
                <input type="hidden" name="show_results" value="0">
                <input type="checkbox" name="show_results" value="1" class="mt-0.5 size-4 rounded border-line accent-brand-600" @checked(old('show_results', $site->showResults))>
                <span><span class="font-semibold">Show the result checker button</span><span class="block text-sm text-muted">Families check published results with a PIN card.</span></span>
            </label>

            <label class="flex items-start gap-3 rounded-xl border border-line px-4 py-3 text-[15px] has-checked:border-naija has-checked:bg-naija-50">
                <input type="hidden" name="published" value="0">
                <input type="checkbox" name="published" value="1" class="mt-0.5 size-4 rounded border-line accent-naija" @checked(old('published', $site->published))>
                <span><span class="font-semibold">Publish the page</span><span class="block text-sm text-muted">Anyone with the link can see it. Untick to hide it again.</span></span>
            </label>

            <x-button variant="brand" class="self-start" icon="check">Save the web page</x-button>
        </x-card>

        <div class="flex flex-col gap-6">
            <x-card>
                <div class="flex items-center justify-between gap-3">
                    <h2 class="m-0 text-lg font-semibold">Your page’s link</h2>
                    <x-badge :tone="$site->published ? 'success' : 'neutral'">{{ $site->published ? 'Live' : 'Hidden' }}</x-badge>
                </div>
                <p class="m-0 mt-2 text-[15px] text-muted">Share it on WhatsApp, flyers and your school signboard.</p>
                <div class="mt-4 flex items-center gap-2" x-data="{ copied: false, link: @js($pageUrl) }">
                    <input type="text" readonly value="{{ $pageUrl }}" class="field flex-1 font-mono text-sm" aria-label="Page link" x-on:focus="$el.select()">
                    <x-button variant="secondary" type="button" icon="copy" x-on:click="navigator.clipboard.writeText(link); copied = true; setTimeout(() => copied = false, 2000)"><span x-text="copied ? 'Copied' : 'Copy'">Copy</span></x-button>
                </div>
            </x-card>
            <x-card>
                <h2 class="m-0 text-lg font-semibold">Also on the page</h2>
                <ul class="m-0 mt-3 flex list-none flex-col gap-2 p-0 text-[15px]">
                    <li class="flex gap-2"><x-lucide-school class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" /> Your name, logo, motto, address, phone and email, from <a href="{{ route('school.profile.edit') }}" class="font-semibold text-brand-600 hover:text-ink">School information</a>.</li>
                    <li class="flex gap-2"><x-lucide-layers class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" /> The sections and classes you run.</li>
                    <li class="flex gap-2"><x-lucide-user-plus class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" /> An “Apply for admission” button while admissions are open.</li>
                    <li class="flex gap-2"><x-lucide-log-in class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" /> A login button for parents and staff.</li>
                </ul>
            </x-card>
        </div>
    </form>
</x-layouts.app>
