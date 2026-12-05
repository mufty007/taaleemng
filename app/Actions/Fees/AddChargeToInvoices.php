<?php

namespace App\Actions\Fees;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Term;
use Illuminate\Support\Facades\DB;

/**
 * Add one charge (a bus fee, a boarding fee) to each student's invoice for a term, once:
 * an invoice that already has a line with the same description is left alone.
 */
class AddChargeToInvoices
{
    public function __construct(private AllocatePayments $allocate) {}

    /**
     * @param  iterable<int>  $studentIds
     * @return array{billed: int, noInvoice: int}
     */
    public function handle(iterable $studentIds, Term $term, string $description, int $amount): array
    {
        $billed = 0;
        $noInvoice = 0;

        foreach ($studentIds as $studentId) {
            $invoice = Invoice::query()->where('student_id', $studentId)->where('term_id', $term->id)->where('status', '!=', InvoiceStatus::Void)->first();

            if ($invoice === null) {
                $noInvoice++;

                continue;
            }

            if ($invoice->lines()->where('description', $description)->exists()) {
                continue;
            }

            DB::transaction(function () use ($invoice, $description, $amount): void {
                $invoice->lines()->create(['description' => $description, 'amount' => $amount]);
                $invoice->update(['total' => (int) $invoice->lines()->sum('amount')]);
            });
            $this->allocate->rebalance($invoice->fresh());
            $billed++;
        }

        return ['billed' => $billed, 'noInvoice' => $noInvoice];
    }
}
