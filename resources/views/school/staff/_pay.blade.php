{{-- Pay, tax and bank fields on the add/edit staff forms. $staff is null when adding. --}}
@php
    use App\Support\Money;

    $staff ??= null;
    $naira = fn (string $field) => $staff && $staff->{$field} ? Money::toNaira((int) $staff->{$field}) : '';
@endphp

<x-card class="flex flex-col gap-4">
    <div>
        <h2 class="m-0 text-lg font-semibold">Pay</h2>
        <p class="m-0 mt-1 text-sm text-muted">Monthly amounts. PAYE, pension and NHF are worked out when the bursar prepares payroll. Leave basic salary blank if they are unpaid or paid outside Ta’aleem.</p>
    </div>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <x-field label="Basic salary (₦)" name="basic_salary" inputmode="decimal" :value="$naira('basic_salary')" placeholder="150,000" />
        <x-field label="Housing allowance (₦)" name="housing_allowance" inputmode="decimal" :value="$naira('housing_allowance')" placeholder="60,000" />
        <x-field label="Transport allowance (₦)" name="transport_allowance" inputmode="decimal" :value="$naira('transport_allowance')" placeholder="30,000" />
        <x-field label="Other allowances (₦)" name="allowances" inputmode="decimal" :value="$naira('allowances')" placeholder="10,000" />
    </div>
    <x-field label="Other deductions (₦)" name="deductions" inputmode="decimal" :value="$naira('deductions')" placeholder="0" hint="Loans, cooperative or salary advances. Leave out tax, pension and NHF." />

    <div class="border-t border-line pt-4">
        <h3 class="m-0 text-base font-semibold">Tax and pension</h3>
    </div>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <x-field label="Tax ID" name="tax_id" :value="$staff?->tax_id" placeholder="NIN or tax ID" hint="Goes on the PAYE schedule." />
        <x-field label="Rent paid a year (₦)" name="annual_rent" inputmode="decimal" :value="$naira('annual_rent')" placeholder="600,000" hint="20% of it, up to ₦500,000, is tax-free. Keep their receipt." />
    </div>

    <label class="flex items-start gap-3 rounded-xl border border-line bg-canvas px-4 py-3">
        <input type="hidden" name="pays_pension" value="0">
        <input type="checkbox" name="pays_pension" value="1" @checked(old('pays_pension', $staff?->pays_pension ?? true)) class="mt-1 size-4 rounded border-line accent-brand-600">
        <span>
            <span class="block text-sm font-semibold">Contributes to pension</span>
            <span class="block text-sm text-muted">A share of basic, housing and transport goes to their pension administrator, and the school adds its own share. Untick for staff not on the scheme, such as NYSC corps members.</span>
        </span>
    </label>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <x-field label="RSA PIN" name="pension_pin" :value="$staff?->pension_pin" placeholder="PEN100123456789" autocapitalize="characters" />
        <x-field label="Pension administrator" name="pension_administrator" :value="$staff?->pension_administrator" list="pension-administrators" placeholder="Choose or type" />
    </div>
    <datalist id="pension-administrators">
        @foreach ($pensionAdministrators as $administrator)
            <option value="{{ $administrator }}"></option>
        @endforeach
    </datalist>

    <label class="flex items-start gap-3 rounded-xl border border-line bg-canvas px-4 py-3">
        <input type="hidden" name="pays_nhf" value="0">
        <input type="checkbox" name="pays_nhf" value="1" @checked(old('pays_nhf', $staff?->pays_nhf ?? false)) class="mt-1 size-4 rounded border-line accent-brand-600">
        <span>
            <span class="block text-sm font-semibold">Contributes to the National Housing Fund</span>
            <span class="block text-sm text-muted">2.5% of basic salary. Optional for staff of private schools.</span>
        </span>
    </label>
    <x-field label="NHF number" name="nhf_number" :value="$staff?->nhf_number" />

    <div class="border-t border-line pt-4">
        <h3 class="m-0 text-base font-semibold">Bank account for salary</h3>
    </div>
    <x-select-field label="Bank" name="bank_code" :options="$banks" :value="$staff?->bank_code" placeholder="Choose bank" />
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <x-field label="Account number" name="bank_account_number" :value="$staff?->bank_account_number" inputmode="numeric" maxlength="10" placeholder="10 digits" />
        <x-field label="Account name" name="bank_account_name" :value="$staff?->bank_account_name" />
    </div>
</x-card>
