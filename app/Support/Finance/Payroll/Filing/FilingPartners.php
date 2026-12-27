<?php

namespace App\Support\Finance\Payroll\Filing;

/**
 * The filing partner in use (config taaleem.filing.partner). Only the practice one exists;
 * a real partner needs its own class here, and its results must not be saved as practice.
 */
final class FilingPartners
{
    public static function practice(): ?PracticePartner
    {
        return config('taaleem.filing.partner') === 'practice' ? new PracticePartner : null;
    }

    /**
     * PenCom-approved pension payment providers, by name.
     *
     * @return array<string, string|null>
     */
    public static function pensionProviders(): array
    {
        return config('taaleem.filing.pension_providers', []);
    }
}
