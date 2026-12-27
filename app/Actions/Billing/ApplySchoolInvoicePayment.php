<?php

namespace App\Actions\Billing;

use App\Enums\SchoolStatus;
use App\Models\SchoolInvoice;
use Illuminate\Support\Carbon;

/**
 * What a paid subscription invoice gives the school, however it was paid (Paystack, or a
 * transfer the platform records by hand): any add-ons on it switch on and, if it covers the
 * plan, the paid-up date moves on, a trial school becomes active, and a plan the school chose
 * itself takes over.
 */
class ApplySchoolInvoicePayment
{
    public function __construct(private ActivateInvoiceAddons $activateAddons) {}

    public function handle(SchoolInvoice $invoice, Carbon $paidAt): void
    {
        $school = $invoice->school;
        $this->activateAddons->handle($invoice);

        // An invoice for add-ons only leaves the plan as it is.
        if (! $invoice->coversPlan()) {
            return;
        }

        $cycle = $invoice->billing_cycle ?? $school->billing_cycle;

        // Paying early adds to the time already paid for, instead of losing it.
        $from = $school->paid_until?->isAfter($paidAt) ? $school->paid_until->copy() : $paidAt->copy();
        $paidUntil = $cycle === 'annual' ? $from->addYear() : $from->addMonths(4);

        $changes = [
            'paid_until' => $paidUntil,
            'status' => $school->status === SchoolStatus::Trial ? SchoolStatus::Active : $school->status,
        ];

        // The school chose this plan itself: switch to it now that it is paid for.
        if ($invoice->plan !== null) {
            $samePlan = $invoice->plan === $school->plan;
            $changes += [
                'plan' => $invoice->plan,
                'billing_model' => $invoice->billing_model ?? $school->billing_model,
                'billing_cycle' => $cycle,
                // A price agreed for one plan doesn't follow the school to another.
                'price_per_student' => $samePlan ? $school->price_per_student : null,
                // On another plan, a hand-set seat cap only survives if it is more generous than that plan's.
                'max_students' => $samePlan ? $school->max_students : ($school->max_students !== null && $school->max_students > ($invoice->plan->maxStudents() ?? PHP_INT_MAX) ? $school->max_students : null),
                'max_staff' => $samePlan ? $school->max_staff : ($school->max_staff !== null && $school->max_staff > ($invoice->plan->maxStaff() ?? PHP_INT_MAX) ? $school->max_staff : null),
            ];
        }

        $school->update($changes);
    }
}
