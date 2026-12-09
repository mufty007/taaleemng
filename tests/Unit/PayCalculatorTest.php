<?php

use App\Support\Finance\Payroll\PayCalculator;
use App\Support\Finance\Payroll\PayrollSettings;

it('taxes a year’s income on the Nigeria Tax Act 2025 bands', function (int $naira, int $tax) {
    expect(PayCalculator::annualTax($naira * 100))->toBe($tax * 100);
})->with([
    'tax-free first ₦800,000' => [800_000, 0],
    'top of the 15% band' => [3_000_000, 330_000],
    'top of the 18% band' => [12_000_000, 1_950_000],
    'top of the 21% band' => [25_000_000, 4_680_000],
    'top of the 23% band' => [50_000_000, 10_430_000],
    '25% above ₦50m' => [60_000_000, 12_930_000],
    'nothing to tax' => [0, 0],
]);

it('works out a teacher’s PAYE, pension and net pay for the month', function () {
    $pay = PayCalculator::calculate(
        new PayrollSettings,
        basic: 150_000_00,
        housing: 60_000_00,
        transport: 30_000_00,
        otherAllowances: 10_000_00,
        annualRent: 600_000_00,
    );

    expect($pay->gross())->toBe(250_000_00)
        ->and($pay->pensionable())->toBe(240_000_00)
        ->and($pay->pensionEmployee)->toBe(19_200_00)
        ->and($pay->pensionEmployer)->toBe(24_000_00)
        ->and($pay->rentRelief)->toBe(10_000_00)
        ->and($pay->taxablePay)->toBe(220_800_00)
        ->and($pay->paye)->toBe(23_120_00)
        ->and($pay->nhf)->toBe(0)
        ->and($pay->net())->toBe(207_680_00)
        ->and($pay->employerCost())->toBe(274_000_00);
});

it('taxes a ₦1m salary in the 18% band', function () {
    $pay = PayCalculator::calculate(new PayrollSettings, basic: 600_000_00, housing: 250_000_00, transport: 100_000_00, otherAllowances: 50_000_00);

    expect($pay->pensionEmployee)->toBe(76_000_00)
        ->and($pay->paye)->toBe(148_820_00)
        ->and($pay->net())->toBe(775_180_00);
});

it('charges no PAYE to staff on the minimum wage or less', function () {
    $pay = PayCalculator::calculate(new PayrollSettings, basic: 70_000_00);

    expect($pay->paye)->toBe(0)
        ->and($pay->pensionEmployee)->toBe(5_600_00)
        ->and($pay->net())->toBe(64_400_00);
});

it('caps rent relief at ₦500,000 a year', function () {
    $capped = PayCalculator::calculate(new PayrollSettings, basic: 500_000_00, annualRent: 5_000_000_00);
    $atCap = PayCalculator::calculate(new PayrollSettings, basic: 500_000_00, annualRent: 2_500_000_00);

    expect($capped->rentRelief)->toBe((int) round(500_000_00 / 12))
        ->and($capped->paye)->toBe($atCap->paye);
});

it('deducts NHF only from staff who contribute, at 2.5% of basic', function () {
    $contributes = PayCalculator::calculate(new PayrollSettings, basic: 200_000_00, housing: 50_000_00, paysNhf: true);
    $doesNot = PayCalculator::calculate(new PayrollSettings, basic: 200_000_00, housing: 50_000_00);

    expect($contributes->nhf)->toBe(5_000_00)
        ->and($doesNot->nhf)->toBe(0)
        ->and($contributes->paye)->toBeLessThan($doesNot->paye);
});

it('follows the school’s settings and each person’s pension choice', function () {
    $noPaye = PayCalculator::calculate(new PayrollSettings(deductPaye: false), basic: 300_000_00);
    $noPension = PayCalculator::calculate(new PayrollSettings(deductPension: false), basic: 300_000_00);
    $optedOut = PayCalculator::calculate(new PayrollSettings, basic: 300_000_00, paysPension: false);
    $higherRates = PayCalculator::calculate(new PayrollSettings(pensionEmployeeRate: 10, pensionEmployerRate: 12.5), basic: 300_000_00);

    expect($noPaye->paye)->toBe(0)
        ->and($noPaye->pensionEmployee)->toBe(24_000_00)
        ->and($noPension->pensionEmployee)->toBe(0)
        ->and($noPension->pensionEmployer)->toBe(0)
        ->and($optedOut->pensionEmployee)->toBe(0)
        ->and($higherRates->pensionEmployee)->toBe(30_000_00)
        ->and($higherRates->pensionEmployer)->toBe(37_500_00);
});

it('keeps other deductions out of the tax sum and never pays below zero', function () {
    $pay = PayCalculator::calculate(new PayrollSettings, basic: 100_000_00, otherDeductions: 500_000_00);
    $withoutLoan = PayCalculator::calculate(new PayrollSettings, basic: 100_000_00);

    expect($pay->paye)->toBe($withoutLoan->paye)
        ->and($pay->net())->toBe(0);
});
