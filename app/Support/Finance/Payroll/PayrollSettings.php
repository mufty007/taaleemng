<?php

namespace App\Support\Finance\Payroll;

use App\Models\SchoolSetting;

/**
 * How one school deducts statutory items from pay (Payroll > Deductions).
 *
 * PAYE and pension are on by default; NHF is chosen per member of staff because it
 * is voluntary for private-sector employees.
 */
final readonly class PayrollSettings
{
    /** The legal minimum pension rates (Pension Reform Act 2014), in percent. */
    public const MINIMUM_EMPLOYEE_RATE = 8.0;

    public const MINIMUM_EMPLOYER_RATE = 10.0;

    public function __construct(
        public bool $deductPaye = true,
        public bool $deductPension = true,
        public float $pensionEmployeeRate = self::MINIMUM_EMPLOYEE_RATE,
        public float $pensionEmployerRate = self::MINIMUM_EMPLOYER_RATE,
    ) {}

    /**
     * The settings of the school in context.
     */
    public static function current(): self
    {
        return new self(
            deductPaye: (bool) SchoolSetting::valueFor('payroll_paye'),
            deductPension: (bool) SchoolSetting::valueFor('payroll_pension'),
            pensionEmployeeRate: (float) SchoolSetting::valueFor('payroll_pension_employee_rate'),
            pensionEmployerRate: (float) SchoolSetting::valueFor('payroll_pension_employer_rate'),
        );
    }

    /**
     * A rate as people write it: 8%, 7.5%.
     */
    public static function percent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2), '0'), '.').'%';
    }

    /**
     * Save these settings for the school in context.
     */
    public function store(): void
    {
        SchoolSetting::store('payroll_paye', $this->deductPaye);
        SchoolSetting::store('payroll_pension', $this->deductPension);
        SchoolSetting::store('payroll_pension_employee_rate', $this->pensionEmployeeRate);
        SchoolSetting::store('payroll_pension_employer_rate', $this->pensionEmployerRate);
    }
}
