{{--
    Record a merit or an incident. Pass $student (a Student) to record for one student,
    or $studentOptions (class => [ulid => name]) to choose.
--}}
<form method="POST" action="{{ route('school.behaviour.store') }}" class="flex flex-col gap-4" id="{{ $formId ?? 'behaviour-form' }}"
    x-data="{ kind: @js(old('kind', 'merit')), merits: @js($meritCategories), incidents: @js($incidentCategories) }">
    @csrf
    @isset($student)
        <input type="hidden" name="student" value="{{ $student->ulid }}">
    @else
        <div class="flex flex-col gap-1.5">
            <label for="behaviour-student" class="text-sm font-semibold">Student</label>
            <select id="behaviour-student" name="student" class="field" required>
                <option value="">Choose a student</option>
                @foreach ($studentOptions as $class => $students)
                    <optgroup label="{{ $class }}">
                        @foreach ($students as $ulid => $name)<option value="{{ $ulid }}" @selected(old('student') === $ulid)>{{ $name }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
            @error('student', 'behaviour')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
        </div>
    @endisset

    <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Merit or incident">
        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2.5 font-semibold has-checked:border-naija has-checked:bg-naija-50"><input type="radio" name="kind" value="merit" x-model="kind" class="accent-naija"> <x-lucide-award class="size-4 text-naija" aria-hidden="true" /> Merit</label>
        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2.5 font-semibold has-checked:border-danger has-checked:bg-danger-50"><input type="radio" name="kind" value="incident" x-model="kind" class="accent-danger"> <x-lucide-shield-alert class="size-4 text-danger" aria-hidden="true" /> Incident</label>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="flex flex-col gap-1.5 sm:col-span-2">
            <label for="behaviour-category" class="text-sm font-semibold">For</label>
            <select id="behaviour-category" name="category" class="field" required>
                <template x-for="(label, value) in (kind === 'merit' ? merits : incidents)" :key="value"><option :value="value" x-text="label"></option></template>
            </select>
        </div>
        <x-field label="Points" name="points" type="number" min="0" max="20" bag="behaviour" hint="Blank: the usual." />
    </div>

    <div class="flex flex-col gap-1.5">
        <label for="behaviour-description" class="text-sm font-semibold">What happened</label>
        <textarea id="behaviour-description" name="description" rows="3" class="field resize-y" required>{{ old('description') }}</textarea>
        @error('description', 'behaviour')<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
    </div>

    <x-field label="Date" name="occurred_on" type="date" :value="old('occurred_on', today()->toDateString())" bag="behaviour" required />

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2" x-show="kind === 'incident'" x-cloak>
        <x-select-field label="Action taken" name="action" :options="$actions" placeholder="None yet" bag="behaviour" />
        <x-field label="Until (suspensions, detentions)" name="action_until" type="date" bag="behaviour" />
    </div>

    <label class="flex items-start gap-3 rounded-xl border border-line bg-canvas px-4 py-3">
        <input type="hidden" name="share_with_parents" value="0">
        <input type="checkbox" name="share_with_parents" value="1" class="mt-1 size-4 accent-brand-600" @checked(old('share_with_parents'))>
        <span><span class="block text-sm font-semibold">Tell the parents</span><span class="block text-sm text-muted">It shows on their portal, and they get a message if the school sends behaviour notes.</span></span>
    </label>
</form>
