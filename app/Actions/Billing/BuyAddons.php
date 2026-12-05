<?php

namespace App\Actions\Billing;

use App\Enums\SchoolInvoiceStatus;
use App\Models\School;
use App\Models\SchoolInvoice;
use App\Models\User;
use App\Support\Billing\InvoiceLines;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A school admin picks add-ons and how many months to pay for: the invoice to pay.
 * The add-ons switch on once it is paid (online, or recorded by Ta'aleem).
 */
class BuyAddons
{
    public function __construct(private IssueSchoolInvoice $issueInvoice) {}

    /**
     * @param  list<string>  $modules
     */
    public function handle(School $school, array $modules, int $months, User $buyer): SchoolInvoice
    {
        $lines = InvoiceLines::addons($school, $modules, $months);

        if ($lines === []) {
            throw ValidationException::withMessages(['addons' => 'These add-ons have no price yet. Contact Ta’aleem to add them.']);
        }

        $amount = InvoiceLines::total($lines);

        return DB::transaction(function () use ($school, $lines, $amount, $months, $buyer): SchoolInvoice {
            // Earlier add-on orders from Settings that were never paid make way for this one.
            $unpaid = SchoolInvoice::query()
                ->where('school_id', $school->id)
                ->where('status', SchoolInvoiceStatus::Sent)
                ->whereNull('plan')
                ->whereNotNull('lines')
                ->where('notes', 'like', '%add-ons in Settings%')
                ->lockForUpdate()
                ->get();

            $same = $unpaid->first(fn (SchoolInvoice $invoice): bool => $invoice->lines === $lines);

            if ($same) {
                return $same;
            }

            $unpaid->each(fn (SchoolInvoice $invoice) => $invoice->update(['status' => SchoolInvoiceStatus::Void]));

            return $this->issueInvoice->handle([
                'school_id' => $school->id,
                'period' => 'Add-ons · '.$months.' '.str('month')->plural($months).' from '.today()->format('j M Y'),
                'billing_model' => $school->billing_model?->value,
                'billing_cycle' => $school->billing_cycle,
                'students' => 0,
                'unit_price' => $amount,
                'amount' => $amount,
                'lines' => $lines,
                'status' => SchoolInvoiceStatus::Sent,
                'due_on' => today()->addWeek(),
                'notes' => 'Chosen by '.$buyer->name.' (add-ons in Settings).',
                'created_by' => $buyer->id,
            ]);
        });
    }
}
