<?php

namespace App\Actions\Fees;

use App\Enums\InvoiceStatus;
use App\Models\FeeConcession;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Illuminate\Support\Facades\DB;

/**
 * Takes a student's standing discounts and scholarships off one invoice, as negative lines.
 * Each concession is applied once per invoice, and together they never take the invoice
 * below zero. Payments are not rebalanced here; callers do that when money is already on it.
 */
class ApplyConcessions
{
    /**
     * @return int how many concessions were added to the invoice
     */
    public function handle(Invoice $invoice, ?FeeConcession $only = null): int
    {
        if ($invoice->status === InvoiceStatus::Void) {
            return 0;
        }

        $invoice->loadMissing('term');
        $lines = $invoice->lines()->get();
        $applied = $lines->pluck('fee_concession_id')->filter()->flip();

        $concessions = $only
            ? collect([$only->loadMissing('feeItem')])->filter(fn (FeeConcession $concession) => $concession->student_id === $invoice->student_id && $concession->isActive())
            : FeeConcession::query()->where('student_id', $invoice->student_id)->activeOn($invoice->term?->starts_on)->with('feeItem')->orderBy('id')->get();

        $added = 0;

        DB::transaction(function () use ($invoice, $lines, $applied, $concessions, &$added): void {
            $total = (int) $lines->sum('amount');

            foreach ($concessions as $concession) {
                if ($applied->has($concession->id)) {
                    continue;
                }

                $discount = $concession->discountOn($lines, $total);

                if ($discount <= 0) {
                    continue;
                }

                $lines->push($invoice->lines()->create([
                    'fee_item_id' => $concession->fee_item_id,
                    'fee_concession_id' => $concession->id,
                    'description' => $concession->lineDescription(),
                    'amount' => -$discount,
                ]));
                $total -= $discount;
                $added++;
            }

            if ($added > 0) {
                $invoice->update(['total' => (int) $lines->sum(fn (InvoiceLine $line) => $line->amount)]);
            }
        });

        return $added;
    }
}
