<?php

namespace App\Actions\Billing;

use App\Models\SchoolAddon;
use App\Models\SchoolInvoice;

/**
 * A paid invoice switches on (or extends) each add-on it carries, for the months paid.
 * Call it once, when the invoice becomes paid.
 */
class ActivateInvoiceAddons
{
    public function handle(SchoolInvoice $invoice): void
    {
        foreach ($invoice->addonLines() as $line) {
            $addon = SchoolAddon::query()->firstOrCreate(
                ['school_id' => $invoice->school_id, 'module' => $line['module']],
                ['renews' => true],
            );

            $addon->extendBy((int) $line['months']);
        }
    }
}
