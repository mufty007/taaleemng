<form method="POST" action="{{ $action }}" class="flex flex-col gap-4" id="{{ $formId }}">
    @csrf
    @if ($hostel) @method('PATCH') @endif
    <x-field label="Name" name="name" bag="hostel" :value="$hostel?->name" placeholder="e.g. Aminu Kano House" required />
    <div class="grid grid-cols-2 gap-4">
        <x-select-field label="For" name="gender" :options="$genders" :value="$hostel?->gender->value" bag="hostel" required />
        <x-field label="Fee per term (₦)" name="fee" bag="hostel" :value="$hostel?->fee ? \App\Support\Money::toNaira($hostel->fee) : null" inputmode="decimal" placeholder="Optional" />
    </div>
    <x-select-field label="House master or mistress" name="warden_id" :options="$wardens" :value="$hostel?->warden_id" placeholder="None" bag="hostel" />
    @if ($hostel)
        <div class="flex flex-col gap-1.5">
            <label for="hostel-notes" class="text-sm font-semibold">Notes</label>
            <textarea id="hostel-notes" name="notes" rows="3" class="field resize-y" placeholder="Lights out, visiting days, matron’s phone…">{{ old('notes', $hostel->notes) }}</textarea>
        </div>
    @else
        <div class="grid grid-cols-2 gap-4">
            <x-field label="Rooms" name="rooms" type="number" min="1" max="200" value="10" bag="hostel" required />
            <x-field label="Beds per room" name="beds" type="number" min="1" max="40" value="4" bag="hostel" required />
        </div>
        <p class="m-0 text-sm text-muted">Rooms are named Room 1, Room 2… Rename them, change their beds or add more later.</p>
    @endif
</form>
