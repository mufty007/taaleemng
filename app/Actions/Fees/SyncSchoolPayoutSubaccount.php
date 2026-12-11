<?php

namespace App\Actions\Fees;

use App\Models\School;
use App\Models\SchoolSetting;
use App\Support\Payments\NigerianBanks;
use App\Support\Payments\Paystack;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Save the school's bank account and, when the platform Paystack keys are set, create or
 * refresh its Paystack subaccount so fee settlements land in that account.
 *
 * Without the platform keys the account is still saved: parents see it as the account to
 * pay into by transfer, and saving again once Paystack is on connects online payouts.
 */
final class SyncSchoolPayoutSubaccount
{
    public function __construct(private Paystack $paystack) {}

    /**
     * @return string|null the subaccount code, or null when online payment is not on yet
     */
    public function handle(School $school, string $bankCode, string $accountNumber, string $accountName): ?string
    {
        $bankName = NigerianBanks::name($bankCode);

        if ($bankName === null) {
            throw ValidationException::withMessages(['payout_bank_code' => 'Choose a supported Nigerian bank.']);
        }

        if (! $this->paystack->isConfigured()) {
            $this->storeAccount($bankCode, $bankName, $accountNumber, $accountName);

            return null;
        }

        $existing = SchoolSetting::valueFor('paystack_subaccount');

        try {
            $data = filled($existing)
                ? $this->paystack->updateSubaccount((string) $existing, $school->name, $bankCode, $accountNumber)
                : $this->paystack->createSubaccount($school->name, $bankCode, $accountNumber);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'payout_account_number' => 'Paystack could not verify that bank account. Check the number and try again.',
            ]);
        }

        $code = (string) ($data['subaccount_code'] ?? $existing);

        if ($code === '') {
            throw ValidationException::withMessages([
                'payout_account_number' => 'Paystack did not return a subaccount. Try again or contact support.',
            ]);
        }

        $this->storeAccount($bankCode, $bankName, $accountNumber, $accountName);
        SchoolSetting::store('paystack_subaccount', $code);

        return $code;
    }

    private function storeAccount(string $bankCode, string $bankName, string $accountNumber, string $accountName): void
    {
        SchoolSetting::store('payout_bank_code', $bankCode);
        SchoolSetting::store('payout_bank_name', $bankName);
        SchoolSetting::store('payout_account_number', $accountNumber);
        SchoolSetting::store('payout_account_name', $accountName);
    }
}
