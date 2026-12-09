<?php

namespace App\Support\Finance\Payroll;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Support\Reports\CsvDownload;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The files a bursar needs after preparing payroll: a bank payment file for the salaries,
 * and the schedules that go with each remittance (PAYE to the state tax office, pension
 * to each administrator, NHF to the Federal Mortgage Bank).
 */
final class PayrollExports
{
    public const SCHEDULES = ['paye', 'pension', 'nhf'];

    /**
     * Net pay to each person with a bank account on file, for the bank's bulk-payment upload.
     */
    public static function bankFile(PayrollRun $run, string $schoolCode): StreamedResponse
    {
        $lines = self::lines($run)->filter(fn (PayrollLine $line) => filled($line->bank_account_number) && $line->net_pay > 0)->values();
        $narration = Str::limit('Salary '.$run->label().' '.$schoolCode, 30, '');

        $rows = $lines->map(fn (PayrollLine $line, int $index) => [
            $index + 1,
            $line->bank_account_name ?: $line->staff_name,
            $line->bank_account_number,
            $line->bank_name,
            $line->bank_code,
            self::amount($line->net_pay),
            $narration,
        ])->all();
        $rows[] = ['', 'Total', '', '', '', self::amount((int) $lines->sum('net_pay')), ''];

        return CsvDownload::make(
            self::filename($run, 'bank-payments'),
            ['S/N', 'Beneficiary name', 'Account number', 'Bank', 'Bank code', 'Amount (NGN)', 'Narration'],
            $rows,
        );
    }

    public static function schedule(PayrollRun $run, string $schedule): StreamedResponse
    {
        return match ($schedule) {
            'paye' => self::payeSchedule($run),
            'pension' => self::pensionSchedule($run),
            'nhf' => self::nhfSchedule($run),
        };
    }

    /**
     * Staff on the run who are missing something a file needs.
     *
     * @return array{bank: int, tax_id: int, pension_pin: int, nhf_number: int}
     */
    public static function gaps(PayrollRun $run): array
    {
        $lines = $run->relationLoaded('lines') ? $run->lines : self::lines($run);

        return [
            'bank' => $lines->filter(fn (PayrollLine $line) => blank($line->bank_account_number) || blank($line->bank_code))->count(),
            'tax_id' => $lines->filter(fn (PayrollLine $line) => $line->paye > 0 && blank($line->tax_id))->count(),
            'pension_pin' => $lines->filter(fn (PayrollLine $line) => $line->pension_employee > 0 && blank($line->pension_pin))->count(),
            'nhf_number' => $lines->filter(fn (PayrollLine $line) => $line->nhf > 0 && blank($line->nhf_number))->count(),
        ];
    }

    private static function payeSchedule(PayrollRun $run): StreamedResponse
    {
        $lines = self::lines($run)->filter(fn (PayrollLine $line) => $line->paye > 0)->values();

        $rows = $lines->map(fn (PayrollLine $line, int $index) => [
            $index + 1,
            $line->staff_no,
            $line->staff_name,
            $line->tax_id,
            self::amount($line->gross()),
            self::amount($line->pension_employee),
            self::amount($line->nhf),
            self::amount($line->rent_relief),
            self::amount($line->taxable_pay),
            self::amount($line->paye),
        ])->all();
        $rows[] = ['', '', 'Total', '', self::amount((int) $lines->sum(fn (PayrollLine $line) => $line->gross())), self::amount((int) $lines->sum('pension_employee')), self::amount((int) $lines->sum('nhf')), self::amount((int) $lines->sum('rent_relief')), self::amount((int) $lines->sum('taxable_pay')), self::amount((int) $lines->sum('paye'))];

        return CsvDownload::make(
            self::filename($run, 'paye-schedule'),
            ['S/N', 'Staff no.', 'Name', 'Tax ID', 'Gross pay', 'Pension', 'NHF', 'Rent relief', 'Taxable pay', 'PAYE'],
            $rows,
        );
    }

    private static function pensionSchedule(PayrollRun $run): StreamedResponse
    {
        $lines = self::lines($run)->filter(fn (PayrollLine $line) => $line->pension_employee > 0 || $line->pension_employer > 0)
            ->sortBy([fn (PayrollLine $a, PayrollLine $b) => strcmp((string) $a->pension_administrator, (string) $b->pension_administrator), fn (PayrollLine $a, PayrollLine $b) => strcmp($a->staff_name, $b->staff_name)])
            ->values();

        $rows = $lines->map(fn (PayrollLine $line, int $index) => [
            $index + 1,
            $line->staff_name,
            $line->pension_pin,
            $line->pension_administrator,
            self::amount($line->pensionable()),
            self::amount($line->pension_employee),
            self::amount($line->pension_employer),
            self::amount($line->pension_employee + $line->pension_employer),
        ])->all();
        $rows[] = ['', 'Total', '', '', self::amount((int) $lines->sum(fn (PayrollLine $line) => $line->pensionable())), self::amount((int) $lines->sum('pension_employee')), self::amount((int) $lines->sum('pension_employer')), self::amount((int) $lines->sum(fn (PayrollLine $line) => $line->pension_employee + $line->pension_employer))];

        return CsvDownload::make(
            self::filename($run, 'pension-schedule'),
            ['S/N', 'Name', 'RSA PIN', 'Pension administrator', 'Pensionable pay', 'Employee', 'Employer', 'Total'],
            $rows,
        );
    }

    private static function nhfSchedule(PayrollRun $run): StreamedResponse
    {
        $lines = self::lines($run)->filter(fn (PayrollLine $line) => $line->nhf > 0)->values();

        $rows = $lines->map(fn (PayrollLine $line, int $index) => [
            $index + 1,
            $line->staff_name,
            $line->nhf_number,
            self::amount($line->basic_salary),
            self::amount($line->nhf),
        ])->all();
        $rows[] = ['', 'Total', '', self::amount((int) $lines->sum('basic_salary')), self::amount((int) $lines->sum('nhf'))];

        return CsvDownload::make(
            self::filename($run, 'nhf-schedule'),
            ['S/N', 'Name', 'NHF number', 'Basic salary', 'NHF (2.5%)'],
            $rows,
        );
    }

    /**
     * @return Collection<int, PayrollLine>
     */
    private static function lines(PayrollRun $run): Collection
    {
        return $run->lines()->orderBy('staff_name')->get();
    }

    /**
     * Naira with two decimals and no thousands separator, as bank and tax uploads expect.
     */
    private static function amount(int $kobo): string
    {
        return number_format($kobo / 100, 2, '.', '');
    }

    private static function filename(PayrollRun $run, string $kind): string
    {
        return sprintf('%s-%04d-%02d.csv', $kind, $run->year, $run->month);
    }
}
