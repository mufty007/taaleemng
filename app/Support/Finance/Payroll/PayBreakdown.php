<?php

namespace App\Support\Finance\Payroll;

/**
 * One person's pay for one month, in kobo: what they earn, what is deducted and why,
 * and what the school pays on top (its pension share).
 */
final readonly class PayBreakdown
{
    public function __construct(
        public int $basic,
        public int $housing,
        public int $transport,
        public int $otherAllowances,
        public int $pensionEmployee,
        public int $pensionEmployer,
        public int $nhf,
        public int $rentRelief,
        public int $taxablePay,
        public int $paye,
        public int $otherDeductions,
    ) {}

    public function allowances(): int
    {
        return $this->housing + $this->transport + $this->otherAllowances;
    }

    public function gross(): int
    {
        return $this->basic + $this->allowances();
    }

    /**
     * Basic, housing and transport: what pension is worked out on.
     */
    public function pensionable(): int
    {
        return $this->basic + $this->housing + $this->transport;
    }

    public function statutoryDeductions(): int
    {
        return $this->paye + $this->pensionEmployee + $this->nhf;
    }

    public function deductions(): int
    {
        return $this->statutoryDeductions() + $this->otherDeductions;
    }

    public function net(): int
    {
        return max(0, $this->gross() - $this->deductions());
    }

    /**
     * What the person costs the school this month: gross pay plus its pension share.
     */
    public function employerCost(): int
    {
        return $this->gross() + $this->pensionEmployer;
    }

    /**
     * The amounts a payroll line snaps.
     *
     * @return array{basic_salary: int, housing_allowance: int, transport_allowance: int, allowances: int, deductions: int, paye: int, taxable_pay: int, rent_relief: int, pension_employee: int, pension_employer: int, nhf: int, other_deductions: int, net_pay: int}
     */
    public function toLineAttributes(): array
    {
        return [
            'basic_salary' => $this->basic,
            'housing_allowance' => $this->housing,
            'transport_allowance' => $this->transport,
            'allowances' => $this->allowances(),
            'deductions' => $this->deductions(),
            'paye' => $this->paye,
            'taxable_pay' => $this->taxablePay,
            'rent_relief' => $this->rentRelief,
            'pension_employee' => $this->pensionEmployee,
            'pension_employer' => $this->pensionEmployer,
            'nhf' => $this->nhf,
            'other_deductions' => $this->otherDeductions,
            'net_pay' => $this->net(),
        ];
    }
}
