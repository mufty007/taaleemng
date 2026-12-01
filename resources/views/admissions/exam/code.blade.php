<x-layouts.school-public title="Entrance exam" :school="$school">
    <div class="mx-auto flex max-w-md flex-col gap-5 pt-2 sm:pt-8">
        @if (session('status'))
            <div class="flex items-center gap-3 rounded-2xl bg-naija-50 px-5 py-3 text-[15px] font-medium text-naija-700" role="status">
                <x-lucide-circle-check-big class="size-5 flex-none" aria-hidden="true" /> {{ session('status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('exam.enter') }}" class="flex flex-col gap-6 rounded-3xl border border-line bg-white p-6 shadow-card sm:p-8"
            x-data="{ code: @js(old('code', '')), format() { const raw = this.code.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 8); this.code = raw.length > 4 ? raw.slice(0, 4) + '-' + raw.slice(4) : raw; } }">
            @csrf
            <div class="flex flex-col items-center gap-3 text-center">
                <span class="grid size-14 place-items-center rounded-2xl bg-brand-50 text-brand-600"><x-lucide-key-round class="size-7" aria-hidden="true" /></span>
                <div class="kicker">Entrance exam</div>
                <h1 class="m-0 text-[28px] leading-tight font-bold tracking-[-0.03em]">Enter your exam code</h1>
                <p class="m-0 text-[15px] text-muted">{{ $school->name }} sent an 8-character code with this link. Type it below to open the exam.</p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="code" class="sr-only">Exam code</label>
                <input id="code" name="code" type="text" x-model="code" x-on:input="format()" value="{{ old('code') }}"
                    placeholder="XXXX-XXXX" maxlength="9" autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" autofocus required
                    @if ($errors->has('code')) aria-invalid="true" aria-describedby="code-error" @endif
                    @class(['field py-4 text-center font-mono text-[28px] font-bold tracking-[0.3em] uppercase placeholder:text-line sm:text-[32px]', 'field-error' => $errors->has('code')])>
                @error('code')
                    <p id="code-error" class="m-0 flex items-start gap-2 text-sm font-medium text-danger" role="alert"><x-lucide-circle-alert class="mt-0.5 size-4 flex-none" aria-hidden="true" /> {{ $message }}</p>
                @enderror
            </div>

            <x-button variant="brand" size="lg" icon="arrow-right" class="w-full" x-bind:disabled="code.replace('-', '').length < 8">Continue</x-button>
        </form>

        <div class="flex flex-col gap-3 rounded-2xl border border-line bg-white px-5 py-4 text-sm text-muted">
            <div class="font-semibold text-ink">Where is my code?</div>
            <p class="m-0 flex gap-2.5"><x-lucide-message-circle class="mt-0.5 size-4 flex-none text-naija" aria-hidden="true" /> In the WhatsApp message or email from the school, under this link.</p>
            <p class="m-0 flex gap-2.5"><x-lucide-school class="mt-0.5 size-4 flex-none text-brand-600" aria-hidden="true" /> Writing at the school? The teacher in the exam room has it.</p>
            <p class="m-0 flex gap-2.5"><x-lucide-phone class="mt-0.5 size-4 flex-none text-muted" aria-hidden="true" /> Lost it? Call {{ $school->phone ? \App\Models\User::displayPhone($school->phone) : 'the school' }} for a new one.</p>
        </div>
    </div>
</x-layouts.school-public>
