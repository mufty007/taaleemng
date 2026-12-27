<?php

namespace App\Support\Finance\Payroll\Filing;

/**
 * A company that files and pays PAYE, pension or NHF for a school. Add a class for each
 * real partner and choose it in FilingPartners.
 */
interface FilingPartner
{
    public function name(): string;

    public function submit(RemittanceFile $file): FilingResult;
}
