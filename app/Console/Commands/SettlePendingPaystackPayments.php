<?php

namespace App\Console\Commands;

use App\Actions\Fees\ConfirmOnlinePayment;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\School;
use App\Support\Messaging\ParentAlerts;
use App\Support\Money;
use App\Support\Payments\Paystack;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolScope;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Check Paystack payments that are still waiting, confirm the ones that paid,
 * and close any that Paystack never confirmed within 24 hours.
 */
#[Signature('taaleem:settle-pending-payments')]
#[Description('Confirm or close Paystack fee payments that are still waiting')]
class SettlePendingPaystackPayments extends Command
{
    public function handle(Paystack $paystack, ConfirmOnlinePayment $confirm, CurrentSchool $currentSchool, ParentAlerts $alerts): int
    {
        if (! $paystack->isConfigured()) {
            $this->warn('Paystack is not set up, so waiting payments were left alone.');

            return self::SUCCESS;
        }

        $confirmed = 0;
        $closed = 0;
        $waiting = 0;

        $payments = Payment::query()
            ->withoutGlobalScope(SchoolScope::class)
            ->with('student')
            ->where('method', PaymentMethod::Paystack)
            ->where('status', PaymentStatus::Pending)
            ->whereNotNull('reference')
            ->orderBy('id')
            ->get();

        foreach ($payments as $payment) {
            $school = School::query()->find($payment->school_id);

            if ($school === null) {
                continue;
            }

            $currentSchool->run($school, function () use ($payment, $paystack, $confirm, $alerts, &$confirmed, &$closed, &$waiting): void {
                $payment = Payment::query()->with('student')->find($payment->id);

                if ($payment === null || $payment->status !== PaymentStatus::Pending) {
                    return;
                }

                try {
                    $transaction = $paystack->verify((string) $payment->reference);
                    $settled = $confirm->handle((string) $payment->reference, $transaction);
                } catch (Throwable) {
                    $settled = $payment;
                }

                if ($settled?->status === PaymentStatus::Confirmed) {
                    $confirmed++;

                    return;
                }

                if ($settled?->status === PaymentStatus::Failed) {
                    $closed++;
                    $this->tellParent($alerts, $settled, 'did not go through');

                    return;
                }

                if ($payment->created_at?->lte(now()->subDay())) {
                    $payment->update([
                        'status' => PaymentStatus::Failed,
                        'meta' => [...($payment->meta ?? []), 'closed_reason' => 'Paystack did not confirm this payment within 24 hours.'],
                    ]);
                    $closed++;
                    $this->tellParent($alerts, $payment->fresh(['student']), 'was not confirmed');

                    return;
                }

                $waiting++;
            });
        }

        $this->info("Confirmed {$confirmed}, closed {$closed}, still waiting {$waiting}.");

        return self::SUCCESS;
    }

    private function tellParent(ParentAlerts $alerts, Payment $payment, string $what): void
    {
        if ($payment->student === null) {
            return;
        }

        $alerts->send(
            $payment->student,
            'Online payment '.$what,
            Money::format($payment->amount).' for '.$payment->student->fullName().' '.$what.'. Nothing was taken. You can try again from the fees page.',
        );
    }
}
