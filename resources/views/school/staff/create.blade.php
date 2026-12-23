<x-layouts.app title="Add staff">
    <x-page-header kicker="People" title="Add a member of staff" description="They get a login for this school. If they already use Ta’aleem at another school, we link the same account." />

    <form method="POST" action="{{ route('school.staff.store') }}" class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
        @csrf

        <x-card class="flex flex-col gap-4">
            <h2 class="m-0 text-lg font-semibold">Personal details</h2>
            <div class="grid grid-cols-[96px_minmax(0,1fr)_minmax(0,1fr)] gap-3">
                <x-field label="Title" name="title" placeholder="Mr." />
                <x-field label="First name" name="first_name" required />
                <x-field label="Surname" name="last_name" required />
            </div>
            <x-select-field label="Gender" name="gender" :options="$genderOptions" placeholder="Choose" required />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-field label="Email" name="email" type="email" hint="We send a set-password link here." />
                <x-field label="Phone number" name="phone" type="tel" placeholder="0803 123 4567" />
            </div>
            <x-field label="Highest qualification" name="qualification" placeholder="B.Ed Mathematics" />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-field label="NIN" name="nin" inputmode="numeric" maxlength="11" placeholder="11 digits" hint="National Identification Number." />
                <x-select-field label="State of residence" name="state_of_residence" :options="$states" placeholder="Choose a state" hint="PAYE goes to this state’s tax office." />
            </div>
        </x-card>

        <div class="flex flex-col gap-6">
            <x-card class="flex flex-col gap-4">
                <h2 class="m-0 text-lg font-semibold">Job</h2>
                <x-field label="Job title" name="designation" placeholder="Mathematics Teacher" required />
                <x-field label="Department" name="department" placeholder="Sciences" />
                <x-select-field label="Employment" name="employment_type" :options="$employmentOptions" value="full_time" required />
                <x-field label="Date employed" name="date_employed" type="date" />
                <x-select-field label="What they can do in Ta’aleem" name="role" :options="$roleOptions" value="teacher" required />
            </x-card>
            @if ($canEditPay)
                @include('school.staff._pay')
            @endif
            <div class="flex flex-wrap gap-2">
                <x-button variant="brand" size="lg" icon="check">Add staff member</x-button>
                <x-button variant="ghost" size="lg" :href="route('school.staff.index')">Cancel</x-button>
            </div>
        </div>
    </form>
</x-layouts.app>
