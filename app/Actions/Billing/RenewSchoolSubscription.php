<?php

namespace App\Actions\Billing;

use App\Enums\BillingModel;
use App\Enums\SchoolInvoiceStatus;
use App\Models\School;
use App\Models\SchoolInvoice;
use App\Support\Billing\InvoiceLines;
use App\Support\Billing\PlanCatalog;
use App\Support\Billing\SeatLimits;
use Illuminate\Support\Facades\DB;

/**
 * Bill a school for its next term or year on the setup it already has: the same plan, flat or
 * per student, its agreed price, its cycle, and the add-ons it keeps renewing.
 * Each paid-up date is billed once, so a voided renewal does not come back the next day.
 */
class RenewSchoolSubscription
{
    public function __construct(private SeatLimits $seats, private IssueSchoolInvoice $issueInvoice) {}

    /**
     * The invoice to email, or why there is none.
     */
    public function handle(School $school): SchoolInvoice|string
    {
        return DB::transaction(function () use ($school): SchoolInvoice|string {
            // Read again under a lock: a payment may have just moved the paid-up date on.
            $school = School::query()->lockForUpdate()->findOrFail($school->id);
            $renewsFrom = $school->paid_until;

            if ($renewsFrom === null || ! $school->auto_renew) {
                return 'does not renew by itself';
            }

            $invoices = SchoolInvoice::query()->where('school_id', $school->id);

            if ((clone $invoices)->whereDate('renews_from', $renewsFrom)->exists()) {
                return 'already billed';
            }

            $open = (clone $invoices)->whereIn('status', [SchoolInvoiceStatus::Draft, SchoolInvoiceStatus::Sent])
                ->latest('id')->get()
                ->first(fn (SchoolInvoice $invoice): bool => $invoice->coversPlan());

            if ($open !== null) {
                // One the school started in Settings was never emailed, so it becomes the renewal.
                if ($open->plan === null) {
                    return "already has open invoice {$open->number}";
                }

                $open->update(['renews_from' => $renewsFrom]);

                return $open;
            }

            $model = $school->billing_model ?? BillingModel::Flat;
            $cycle = $school->billing_cycle ?: 'termly';
            $students = $this->seats->studentCount($school);
            $amount = PlanCatalog::invoiceAmount($school->plan, $model, $cycle, $students, $school->price_per_student);

            if (! $amount) {
                return $model === BillingModel::PerStudent && $students === 0 ? 'has no students to bill for' : 'has no plan price set';
            }

            $period = $school->plan->label().' plan · '.($cycle === 'annual' ? 'one year' : 'one term').' from '.$renewsFrom->format('j M Y');
            $lines = [
                InvoiceLines::plan($school->plan, $model, $students, $amount, $period),
                ...InvoiceLines::addons($school, InvoiceLines::renewing($school), InvoiceLines::monthsFor($cycle)),
            ];
            $weekAway = today()->addWeek();

            return $this->issueInvoice->handle([
                'school_id' => $school->id,
                'period' => $period,
                'plan' => $school->plan,
                'billing_model' => $model->value,
                'billing_cycle' => $cycle,
                'students' => $students,
                'unit_price' => $lines[0]['unit_price'],
                'amount' => InvoiceLines::total($lines),
                'lines' => $lines,
                'status' => SchoolInvoiceStatus::Sent,
                'due_on' => $renewsFrom->gt($weekAway) ? $renewsFrom : $weekAway,
                'renews_from' => $renewsFrom,
                'notes' => 'Automatic renewal.',
            ]);
        });
    }
}
