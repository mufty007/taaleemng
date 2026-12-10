<x-layouts.app title="Web page">
    <x-page-header kicker="System" title="Web page" description="A public page for families: your story, classes, photos, admissions, the result checker and how to reach you.">
        <x-slot:actions>
            <x-button variant="secondary" icon="external-link" :href="$pageUrl" target="_blank">{{ $site->published ? 'Open the page' : 'Preview the page' }}</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ route('school.web-page.update') }}" enctype="multipart/form-data" class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,7fr)_minmax(0,4fr)]">
        @csrf
        @method('PUT')

        <div class="flex flex-col gap-6">
            <x-card class="flex flex-col gap-5">
                <div>
                    <h2 class="m-0 text-lg font-semibold">Look</h2>
                    <p class="m-0 mt-1 text-[15px] text-muted">Pick the colour closest to your uniform or logo, and a wide photo of the school for the top of the page.</p>
                </div>
                <fieldset class="m-0 border-0 p-0">
                    <legend class="text-sm font-semibold">Colour</legend>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($themes as $key => [$label, $main])
                            <label class="flex cursor-pointer items-center gap-2 rounded-full border border-line py-1.5 pr-3.5 pl-1.5 text-sm font-semibold has-checked:border-ink has-checked:ring-1 has-checked:ring-ink">
                                <input type="radio" name="theme" value="{{ $key }}" class="sr-only" @checked(old('theme', $site->theme) === $key)>
                                <span class="size-6 rounded-full" style="background: {{ $main }}"></span> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div x-data="{ preview: null, remove: false }" class="flex flex-col gap-2">
                    <span class="text-sm font-semibold">Cover photo</span>
                    <div class="grid aspect-[16/7] place-items-center overflow-hidden rounded-2xl border border-dashed border-line bg-canvas">
                        <template x-if="preview"><img :src="preview" alt="New cover photo" class="size-full object-cover"></template>
                        @if ($site->coverUrl())
                            <img x-show="! preview && ! remove" src="{{ $site->coverUrl() }}" alt="Cover photo" class="size-full object-cover">
                        @endif
                        <span x-show="! preview && {{ $site->coverUrl() ? 'remove' : 'true' }}" class="px-4 text-center text-sm text-muted">No cover photo. The page shows your logo on your colour instead.</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-line bg-white px-3.5 py-2 text-sm font-semibold hover:border-brand-600">
                            <x-lucide-image-plus class="size-4" aria-hidden="true" /> {{ $site->coverUrl() ? 'Change cover photo' : 'Add a cover photo' }}
                            <input type="file" name="cover" accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null; remove = false">
                        </label>
                        @if ($site->coverUrl())
                            <label class="flex items-center gap-2 text-sm text-muted"><input type="checkbox" name="remove_cover" value="1" x-model="remove" class="size-4 rounded border-line"> Remove it</label>
                        @endif
                        <span class="text-xs text-muted">Landscape, at least 800 pixels wide, up to 5 MB.</span>
                    </div>
                    @error('cover')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                </div>
            </x-card>

            <x-card class="flex flex-col gap-4">
                <h2 class="m-0 text-lg font-semibold">About the school</h2>
                <x-field label="Headline" name="tagline" :value="$site->tagline" placeholder="e.g. A caring school where every child shines" hint="The big line at the top. Leave it empty to show “Welcome to {{ $school->name }}”." maxlength="120" />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_160px]">
                    <div class="flex flex-col gap-1.5">
                        <label for="about" class="text-sm font-semibold">Your story</label>
                        <textarea id="about" name="about" rows="6" maxlength="3000" class="field resize-y" placeholder="When the school started, what you believe in, and what a day here is like.">{{ old('about', $site->about) }}</textarea>
                        <p class="m-0 text-[13px] text-muted">Leave a blank line between paragraphs.</p>
                        @error('about')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                    <x-field label="Year founded" name="founded" type="number" inputmode="numeric" :value="$site->founded" placeholder="e.g. 2009" min="1900" max="{{ now()->year }}" />
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="highlights" class="text-sm font-semibold">Highlights</label>
                    <textarea id="highlights" name="highlights" rows="5" class="field resize-y" placeholder="Small classes of 25&#10;Strong WAEC and NECO results&#10;Qur’an and Islamic Studies&#10;School bus across Ikeja">{{ old('highlights', implode("\n", $site->highlights)) }}</textarea>
                    <p class="m-0 text-[13px] text-muted">One per line, up to {{ $maxHighlights }}. Each gets a matching icon.</p>
                    @error('highlights')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                </div>
            </x-card>

            <x-card class="flex flex-col gap-4">
                <div>
                    <h2 class="m-0 text-lg font-semibold">Welcome from the head</h2>
                    <p class="m-0 mt-1 text-[15px] text-muted">A short, warm note from the proprietor, principal or head teacher. Families read this first.</p>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="welcome" class="text-sm font-semibold">Message</label>
                    <textarea id="welcome" name="welcome" rows="4" maxlength="1500" class="field resize-y" placeholder="Thank you for your interest in our school. Here, every child is known by name…">{{ old('welcome', $site->welcome) }}</textarea>
                    @error('welcome')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-field label="Name" name="welcome_name" :value="$site->welcomeName" placeholder="e.g. Mrs Folake Adeyemi" />
                    <x-field label="Title" name="welcome_title" :value="$site->welcomeTitle" placeholder="e.g. Principal" />
                </div>
            </x-card>

            <x-card class="flex flex-col gap-4">
                <div>
                    <h2 class="m-0 text-lg font-semibold">Photos</h2>
                    <p class="m-0 mt-1 text-[15px] text-muted">Up to {{ $maxPhotos }}: classrooms, assembly, sports, labs. Bright photos with children busy and smiling work best.</p>
                </div>
                @if ($site->photos !== [])
                    <ul class="m-0 grid list-none grid-cols-2 gap-3 p-0 sm:grid-cols-3">
                        @foreach ($site->photos as $index => $path)
                            <li x-data="{ remove: false }" class="relative overflow-hidden rounded-xl border border-line">
                                <img src="{{ $site->photoUrls()[$index] }}" alt="Photo {{ $index + 1 }}" class="aspect-[4/3] w-full object-cover" :class="remove && 'opacity-30'">
                                <label class="absolute right-2 bottom-2 flex items-center gap-1.5 rounded-lg bg-white/95 px-2 py-1 text-xs font-semibold shadow-sm">
                                    <input type="checkbox" name="remove_photos[]" value="{{ $path }}" x-model="remove" class="size-3.5 rounded border-line"> Remove
                                </label>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div x-data="{ count: 0 }">
                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-line bg-white px-3.5 py-2 text-sm font-semibold hover:border-brand-600">
                        <x-lucide-images class="size-4" aria-hidden="true" /> Add photos
                        <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" x-on:change="count = $event.target.files.length">
                    </label>
                    <span class="ml-2 text-sm text-muted" x-show="count" x-text="count + (count === 1 ? ' photo' : ' photos') + ' ready. Press Save.'"></span>
                    @error('photos')<p class="m-0 mt-2 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                    @error('photos.*')<p class="m-0 mt-2 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
                </div>
            </x-card>

            <x-card class="flex flex-col gap-4">
                <h2 class="m-0 text-lg font-semibold">Contact</h2>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-field label="Opening hours" name="hours" :value="$site->hours" placeholder="Mon to Fri, 7:30am to 3:00pm" maxlength="120" />
                    <x-field label="WhatsApp number" name="whatsapp" type="tel" :value="$site->whatsapp ? \App\Models\User::displayPhone($site->whatsapp) : null" placeholder="0803 123 4567" hint="Families can message the school from the page." />
                </div>
                <p class="m-0 text-sm text-muted">Your address, phone and email come from <a href="{{ route('school.profile.edit') }}" class="font-semibold text-brand-600 hover:text-ink">School information</a>.</p>
                <label class="flex items-start gap-3 text-[15px]">
                    <input type="hidden" name="show_results" value="0">
                    <input type="checkbox" name="show_results" value="1" class="mt-0.5 size-4 rounded border-line accent-brand-600" @checked(old('show_results', $site->showResults))>
                    <span><span class="font-semibold">Show the result checker</span><span class="block text-sm text-muted">Families check published results with a PIN card.</span></span>
                </label>
            </x-card>
        </div>

        <div class="flex flex-col gap-6 xl:sticky xl:top-6">
            <x-card class="flex flex-col gap-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="m-0 text-lg font-semibold">Your page</h2>
                    <x-badge :tone="$site->published ? 'success' : 'neutral'">{{ $site->published ? 'Live' : 'Hidden' }}</x-badge>
                </div>
                <div class="flex items-center gap-2" x-data="{ copied: false, link: @js($pageUrl) }">
                    <input type="text" readonly value="{{ $pageUrl }}" class="field flex-1 font-mono text-sm" aria-label="Page link" x-on:focus="$el.select()">
                    <x-button variant="secondary" type="button" icon="copy" x-on:click="navigator.clipboard.writeText(link); copied = true; setTimeout(() => copied = false, 2000)"><span x-text="copied ? 'Copied' : 'Copy'">Copy</span></x-button>
                </div>
                <p class="m-0 text-sm text-muted">Share it on WhatsApp, flyers and your signboard. Links shared on WhatsApp show your cover photo.</p>
                <label class="flex items-start gap-3 rounded-xl border border-line px-4 py-3 text-[15px] has-checked:border-naija has-checked:bg-naija-50">
                    <input type="hidden" name="published" value="0">
                    <input type="checkbox" name="published" value="1" class="mt-0.5 size-4 rounded border-line accent-naija" @checked(old('published', $site->published))>
                    <span><span class="font-semibold">Publish the page</span><span class="block text-sm text-muted">Anyone with the link can see it. Untick to hide it again.</span></span>
                </label>
                <x-button variant="brand" size="lg" icon="check">Save the web page</x-button>
            </x-card>
            <x-card>
                <h2 class="m-0 text-base font-semibold">Filled in for you</h2>
                <ul class="m-0 mt-3 flex list-none flex-col gap-2 p-0 text-[15px] text-muted">
                    <li class="flex gap-2"><x-lucide-calendar-days class="mt-0.5 size-4 flex-none" aria-hidden="true" /> This term’s dates and the next resumption date.</li>
                    <li class="flex gap-2"><x-lucide-layers class="mt-0.5 size-4 flex-none" aria-hidden="true" /> The sections and classes you run.</li>
                    <li class="flex gap-2"><x-lucide-user-plus class="mt-0.5 size-4 flex-none" aria-hidden="true" /> An “Apply” button while admissions are open.</li>
                    <li class="flex gap-2"><x-lucide-smartphone class="mt-0.5 size-4 flex-none" aria-hidden="true" /> Call, WhatsApp and Apply buttons for phones.</li>
                </ul>
            </x-card>
        </div>
    </form>
</x-layouts.app>
