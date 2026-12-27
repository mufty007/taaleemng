<?php

namespace App\Support\Finance\Payroll\Filing;

/**
 * A filing partner's answer: a reference when it took the file, or the reasons it did not.
 */
final readonly class FilingResult
{
    /**
     * @param  list<string>  $problems
     */
    public function __construct(public bool $accepted, public ?string $reference, public array $problems = []) {}
}
