<?php

namespace App\Support\Finance\Payroll;

use App\Models\Staff;

/**
 * Nigerian monthly pay: PAYE under the Nigeria Tax Act 2025 (in force from 1 January 2026),
 * contributory pension under the Pension Reform Act 2014 and the National Housing Fund.
 *
 * PAYE is worked out on the year: twelve months of gross pay, less the person's pension and
 * NHF contributions and rent relief, taxed on the bands below, then shared over twelve months.
 * All amounts are kobo.
 */
final class PayCalculator
{
    /**
     * Annual tax bands: the width of each band in kobo (null for "everything above") and its rate in percent.
     *
     * @var list<array{0: int|null, 1: int}>
     */
    public const TAX_BANDS = [
        [800_000_00, 0],
        [2_200_000_00, 15],
        [9_000_000_00, 18],
        [13_000_000_00, 21],
        [25_000_000_00, 23],
        [null, 25],
    ];

    /** The national minimum wage per month. Anyone paid this or less pays no PAYE. */
    public const MINIMUM_WAGE = 70_000_00;

    /** Rent relief: 20% of the rent a person pays in a year, up to ₦500,000. */
    public const RENT_RELIEF_RATE = 20;

    public const RENT_RELIEF_CAP = 500_000_00;

    /** National Housing Fund: 2.5% of basic salary. */
    public const NHF_RATE = 2.5;

    /**
     * The pay of a member of staff from the figures on their record, or null when no basic salary is set.
     */
    public static function forStaff(Staff $staff, PayrollSettings $settings): ?PayBreakdown
    {
        if ($staff->basic_salary === null || $staff->basic_salary <= 0) {
            return null;
        }

        return self::calculate(
            settings: $settings,
            basic: (int) $staff->basic_salary,
            housing: (int) $staff->housing_allowance,
            transport: (int) $staff->transport_allowance,
            otherAllowances: (int) $staff->allowances,
            otherDeductions: (int) $staff->deductions,
            annualRent: (int) $staff->annual_rent,
            paysPension: (bool) $staff->pays_pension,
            paysNhf: (bool) $staff->pays_nhf,
        );
    }

    public static function calculate(
        PayrollSettings $settings,
        int $basic,
        int $housing = 0,
        int $transport = 0,
        int $otherAllowances = 0,
        int $otherDeductions = 0,
        int $annualRent = 0,
        bool $paysPension = true,
        bool $paysNhf = false,
    ): PayBreakdown {
        $gross = $basic + $housing + $transport + $otherAllowances;
        $pensionable = $basic + $housing + $transport;
        $withPension = $settings->deductPension && $paysPension;

        $pensionEmployee = $withPension ? self::percent($pensionable, $settings->pensionEmployeeRate) : 0;
        $pensionEmployer = $withPension ? self::percent($pensionable, $settings->pensionEmployerRate) : 0;
        $nhf = $paysNhf ? self::percent($basic, self::NHF_RATE) : 0;

        $annualRentRelief = min(self::percent($annualRent, self::RENT_RELIEF_RATE), self::RENT_RELIEF_CAP);
        $annualTaxable = max(0, ($gross - $pensionEmployee - $nhf) * 12 - $annualRentRelief);
        $paye = $settings->deductPaye && $gross > self::MINIMUM_WAGE
            ? (int) round(self::annualTax($annualTaxable) / 12)
            : 0;

        return new PayBreakdown(
            basic: $basic,
            housing: $housing,
            transport: $transport,
            otherAllowances: $otherAllowances,
            pensionEmployee: $pensionEmployee,
            pensionEmployer: $pensionEmployer,
            nhf: $nhf,
            rentRelief: (int) round($annualRentRelief / 12),
            taxablePay: (int) round($annualTaxable / 12),
            paye: $paye,
            otherDeductions: $otherDeductions,
        );
    }

    /**
     * Tax on a year's taxable income.
     */
    public static function annualTax(int $taxableIncome): int
    {
        $remaining = max(0, $taxableIncome);
        $tax = 0.0;

        foreach (self::TAX_BANDS as [$width, $rate]) {
            $inBand = $width === null ? $remaining : min($remaining, $width);
            $tax += $inBand * $rate / 100;
            $remaining -= $inBand;

            if ($remaining <= 0) {
                break;
            }
        }

        return (int) round($tax);
    }

    /**
     * The bands as "First ₦800,000 · 0%" lines, for the settings page.
     *
     * @return list<array{band: string, rate: int}>
     */
    public static function bandLabels(): array
    {
        $labels = [];
        $first = true;

        foreach (self::TAX_BANDS as [$width, $rate]) {
            $labels[] = [
                'band' => match (true) {
                    $width === null => 'Above that',
                    $first => 'First ₦'.number_format($width / 100),
                    default => 'Next ₦'.number_format($width / 100),
                },
                'rate' => $rate,
            ];
            $first = false;
        }

        return $labels;
    }

    private static function percent(int $amount, float $rate): int
    {
        return (int) round($amount * $rate / 100);
    }
}
