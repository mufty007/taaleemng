<?php

namespace App\Support\Finance\Payroll\Filing;

use Illuminate\Support\Str;

/**
 * Stands in for a real partner until one is signed. It checks the file the way a partner
 * would and gives a made-up reference. It sends nothing and moves no money.
 */
final class PracticePartner implements FilingPartner
{
    public function name(): string
    {
        return 'Practice partner';
    }

    public function submit(RemittanceFile $file): FilingResult
    {
        $problems = $file->problems();

        return $problems === []
            ? new FilingResult(true, 'PRACTICE-'.Str::upper(Str::random(8)))
            : new FilingResult(false, null, $problems);
    }
}
