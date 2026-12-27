<?php

namespace App\Support\Finance\Payroll;

use App\Enums\RemittanceKind;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\SchoolSetting;
use App\Support\Finance\Payroll\Filing\RemittanceFile;
use App\Support\Reports\CsvDownload;
use Illuminate\Support\Carbon;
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

    public const UNKNOWN_STATE = 'Unknown';

    private const STAFF_IDS = ['tax_id', 'nin', 'state_of_residence', 'pension_pin', 'pension_administrator', 'nhf_number'];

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

    public static function schedule(PayrollRun $run, string $schedule, ?string $state = null, ?string $administrator = null, ?string $fallbackState = null): StreamedResponse
    {
        return match ($schedule) {
            'paye' => self::payeSchedule($run, $state, $fallbackState),
            'pension' => self::pensionSchedule($run, $administrator),
            'nhf' => self::nhfSchedule($run),
        };
    }

    /**
     * Staff on the run who are missing something a file needs.
     *
     * @return array{bank: int, tax_id: int, nin: int, state: int, pension_pin: int, nhf_number: int}
     */
    public static function gaps(PayrollRun $run): array
    {
        $named = self::namedGaps($run);

        return [
            'bank' => count($named['bank']),
            'tax_id' => count($named['tax_id']),
            'nin' => count($named['nin']),
            'state' => count($named['state']),
            'pension_pin' => count($named['pension_pin']),
            'nhf_number' => count($named['nhf_number']),
        ];
    }

    /**
     * Names of staff missing each payroll field.
     *
     * @return array{bank: list<string>, tax_id: list<string>, nin: list<string>, state: list<string>, pension_pin: list<string>, nhf_number: list<string>}
     */
    public static function namedGaps(PayrollRun $run): array
    {
        $lines = self::lines($run);

        return [
            'bank' => $lines->filter(fn (PayrollLine $line) => blank($line->bank_account_number) || blank($line->bank_code))->pluck('staff_name')->values()->all(),
            'tax_id' => $lines->filter(fn (PayrollLine $line) => $line->paye > 0 && blank($line->tax_id))->pluck('staff_name')->values()->all(),
            'nin' => $lines->filter(fn (PayrollLine $line) => $line->paye > 0 && blank($line->nin))->pluck('staff_name')->values()->all(),
            'state' => $lines->filter(fn (PayrollLine $line) => $line->paye > 0 && blank($line->state_of_residence))->pluck('staff_name')->values()->all(),
            'pension_pin' => $lines->filter(fn (PayrollLine $line) => $line->pension_employee > 0 && blank($line->pension_pin))->pluck('staff_name')->values()->all(),
            'nhf_number' => $lines->filter(fn (PayrollLine $line) => $line->nhf > 0 && blank($line->nhf_number))->pluck('staff_name')->values()->all(),
        ];
    }

    /**
     * Everything to file and pay for the month: PAYE for each state, one pension schedule
     * for all administrators, and NHF.
     *
     * @return list<RemittanceFile>
     */
    public static function remittances(PayrollRun $run, ?string $fallbackState = null): array
    {
        $lines = self::lines($run);
        $due = array_map(fn (string $date) => Carbon::parse($date), self::dueDates($run));
        $files = [];

        $states = $lines->filter(fn (PayrollLine $line) => $line->paye > 0)
            ->groupBy(fn (PayrollLine $line) => $line->state_of_residence ?: ($fallbackState ?: self::UNKNOWN_STATE))
            ->sortKeys();

        foreach ($states as $state => $people) {
            $files[] = new RemittanceFile($run, RemittanceKind::Paye, (string) $state, $people->values(), (int) $people->sum('paye'), $due['paye'], null);
        }

        $pension = $lines->filter(fn (PayrollLine $line) => $line->pension_employee > 0 || $line->pension_employer > 0)->values();

        if ($pension->isNotEmpty()) {
            $files[] = new RemittanceFile($run, RemittanceKind::Pension, RemittanceFile::PENSION_PAYEE, $pension, (int) $pension->sum(fn (PayrollLine $line) => $line->pension_employee + $line->pension_employer), $due['pension'], SchoolSetting::valueFor('payroll_pencom_code'));
        }

        $nhf = $lines->filter(fn (PayrollLine $line) => $line->nhf > 0)->values();

        if ($nhf->isNotEmpty()) {
            $files[] = new RemittanceFile($run, RemittanceKind::Nhf, RemittanceFile::NHF_PAYEE, $nhf, (int) $nhf->sum('nhf'), $due['nhf'], null);
        }

        return $files;
    }

    /**
     * PAYE totals by the state each person lives in.
     *
     * @return list<array{state: string, office: string, amount: int, staff: int}>
     */
    public static function payeByState(PayrollRun $run, ?string $fallbackState = null): array
    {
        return self::lines($run)
            ->filter(fn (PayrollLine $line) => $line->paye > 0)
            ->groupBy(fn (PayrollLine $line) => $line->state_of_residence ?: ($fallbackState ?: 'Unknown'))
            ->map(fn ($lines, string $state) => [
                'state' => $state,
                'office' => self::taxOffice($state),
                'amount' => (int) $lines->sum('paye'),
                'staff' => $lines->count(),
            ])
            ->sortBy('state')
            ->values()
            ->all();
    }

    /**
     * Pension totals for each administrator on the run.
     *
     * @return list<array{administrator: string, amount: int, staff: int}>
     */
    public static function pensionByAdministrator(PayrollRun $run): array
    {
        return self::lines($run)
            ->filter(fn (PayrollLine $line) => $line->pension_employee > 0 || $line->pension_employer > 0)
            ->groupBy(fn (PayrollLine $line) => $line->pension_administrator ?: 'No administrator named')
            ->map(fn ($lines, string $administrator) => [
                'administrator' => $administrator,
                'amount' => (int) $lines->sum(fn (PayrollLine $line) => $line->pension_employee + $line->pension_employer),
                'staff' => $lines->count(),
            ])
            ->sortBy('administrator')
            ->values()
            ->all();
    }

    public static function taxOffice(?string $state): string
    {
        return match (true) {
            blank($state) || $state === 'Unknown' => 'your State Internal Revenue Service',
            $state === 'FCT' => 'the FCT Internal Revenue Service',
            default => $state.' State Internal Revenue Service',
        };
    }

    /**
     * Dates the bursar must pay each remittance after this month’s salaries.
     *
     * @return array{paye: string, pension: string, nhf: string}
     */
    public static function dueDates(PayrollRun $run): array
    {
        $monthEnd = Carbon::createFromDate($run->year, $run->month, 1)->endOfMonth()->startOfDay();
        $paidOn = $run->paid_at?->copy()->startOfDay() ?? $monthEnd;

        return [
            'paye' => Carbon::createFromDate($run->year, $run->month, 1)->addMonth()->day(10)->format('j M Y'),
            'pension' => self::addWorkingDays($paidOn, 7)->format('j M Y'),
            'nhf' => $monthEnd->copy()->addMonthNoOverflow()->format('j M Y'),
        ];
    }

    public static function payeScheduleForState(PayrollRun $run, string $state, ?string $fallbackState = null): StreamedResponse
    {
        return self::payeSchedule($run, $state, $fallbackState);
    }

    public static function pensionScheduleForAdministrator(PayrollRun $run, string $administrator): StreamedResponse
    {
        return self::pensionSchedule($run, $administrator);
    }

    /**
     * One row a person for the year, with what section 14 of the Nigeria Tax Administration
     * Act 2025 asks for: gross pay, total deductions, net pay and tax deducted.
     */
    public static function annualPayeReturn(int $year): StreamedResponse
    {
        $runs = PayrollRun::query()->counted()->where('year', $year)->orderBy('month')->get();
        $staff = [];

        foreach ($runs as $run) {
            foreach (self::lines($run) as $line) {
                $key = (string) ($line->staff_id ?: $line->staff_name);
                $staff[$key] ??= [
                    'staff_no' => $line->staff_no,
                    'name' => $line->staff_name,
                    'nin' => $line->nin,
                    'tax_id' => $line->tax_id,
                    'state' => $line->state_of_residence,
                    'gross' => 0,
                    'deductions' => 0,
                    'net' => 0,
                    'paye' => 0,
                ];
                $staff[$key]['gross'] += $line->gross();
                $staff[$key]['deductions'] += $line->gross() - $line->net_pay;
                $staff[$key]['net'] += $line->net_pay;
                $staff[$key]['paye'] += $line->paye;
                $staff[$key]['nin'] = $line->nin ?: $staff[$key]['nin'];
                $staff[$key]['tax_id'] = $line->tax_id ?: $staff[$key]['tax_id'];
                $staff[$key]['state'] = $line->state_of_residence ?: $staff[$key]['state'];
            }
        }

        $rows = collect($staff)->sortBy('name')->values()->map(fn (array $row, int $index) => [
            $index + 1,
            $row['staff_no'],
            $row['name'],
            $row['nin'],
            $row['tax_id'],
            $row['state'],
            self::amount($row['gross']),
            self::amount($row['deductions']),
            self::amount($row['net']),
            self::amount($row['paye']),
        ])->all();
        $rows[] = ['', '', 'Total', '', '', '', self::amount((int) collect($staff)->sum('gross')), self::amount((int) collect($staff)->sum('deductions')), self::amount((int) collect($staff)->sum('net')), self::amount((int) collect($staff)->sum('paye'))];

        return CsvDownload::make(
            'annual-paye-'.$year.'.csv',
            ['S/N', 'Staff no.', 'Name', 'NIN', 'Tax ID', 'State of residence', 'Gross pay', 'Total deductions', 'Net pay', 'PAYE'],
            $rows,
        );
    }

    private static function payeSchedule(PayrollRun $run, ?string $state = null, ?string $fallbackState = null): StreamedResponse
    {
        $lines = self::lines($run)->filter(fn (PayrollLine $line) => $line->paye > 0);
        if (filled($state)) {
            $lines = $lines->filter(fn (PayrollLine $line) => ($line->state_of_residence ?: ($fallbackState ?: 'Unknown')) === $state);
        }
        $lines = $lines->values();

        $rows = $lines->map(fn (PayrollLine $line, int $index) => [
            $index + 1,
            $line->staff_no,
            $line->staff_name,
            $line->nin,
            $line->tax_id,
            $line->state_of_residence,
            self::amount($line->gross()),
            self::amount($line->pension_employee),
            self::amount($line->nhf),
            self::amount($line->rent_relief),
            self::amount($line->taxable_pay),
            self::amount($line->paye),
        ])->all();
        $rows[] = ['', '', 'Total', '', '', '', self::amount((int) $lines->sum(fn (PayrollLine $line) => $line->gross())), self::amount((int) $lines->sum('pension_employee')), self::amount((int) $lines->sum('nhf')), self::amount((int) $lines->sum('rent_relief')), self::amount((int) $lines->sum('taxable_pay')), self::amount((int) $lines->sum('paye'))];

        return CsvDownload::make(
            self::filename($run, filled($state) ? 'paye-'.Str::slug($state) : 'paye-schedule'),
            ['S/N', 'Staff no.', 'Name', 'NIN', 'Tax ID', 'State of residence', 'Gross pay', 'Pension', 'NHF', 'Rent relief', 'Taxable pay', 'PAYE'],
            $rows,
        );
    }

    private static function pensionSchedule(PayrollRun $run, ?string $administrator = null): StreamedResponse
    {
        $lines = self::lines($run)->filter(fn (PayrollLine $line) => $line->pension_employee > 0 || $line->pension_employer > 0);
        if (filled($administrator)) {
            $lines = $lines->filter(fn (PayrollLine $line) => ($line->pension_administrator ?: 'No administrator named') === $administrator);
        }
        $lines = $lines
            ->sortBy([fn (PayrollLine $a, PayrollLine $b) => strcmp((string) $a->pension_administrator, (string) $b->pension_administrator), fn (PayrollLine $a, PayrollLine $b) => strcmp($a->staff_name, $b->staff_name)])
            ->values();
        $employerCode = (string) SchoolSetting::valueFor('payroll_pencom_code');

        $rows = $lines->map(fn (PayrollLine $line, int $index) => [
            $index + 1,
            $line->staff_name,
            $line->pension_pin,
            $line->pension_administrator,
            self::amount($line->pensionable()),
            self::amount($line->pension_employee),
            self::amount($line->pension_employer),
            self::amount(0),
            self::amount($line->pension_employee + $line->pension_employer),
            $employerCode,
        ])->all();
        $rows[] = ['', 'Total', '', '', self::amount((int) $lines->sum(fn (PayrollLine $line) => $line->pensionable())), self::amount((int) $lines->sum('pension_employee')), self::amount((int) $lines->sum('pension_employer')), self::amount(0), self::amount((int) $lines->sum(fn (PayrollLine $line) => $line->pension_employee + $line->pension_employer)), ''];

        return CsvDownload::make(
            self::filename($run, filled($administrator) ? 'pension-'.Str::slug($administrator) : 'pension-schedule'),
            ['S/N', 'Name', 'RSA PIN', 'Pension administrator', 'Pensionable pay', 'Employee', 'Employer', 'Voluntary', 'Total', 'Employer code'],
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
     * The run's lines. IDs that were missing when the payroll was prepared are read from the
     * staff record, so a tax ID added later reaches that month's schedules and the annual
     * return. IDs already on the line, and all amounts, stay as they were prepared.
     *
     * @return Collection<int, PayrollLine>
     */
    private static function lines(PayrollRun $run): Collection
    {
        return $run->lines()
            ->with(['staff' => fn ($query) => $query->withTrashed()])
            ->orderBy('staff_name')
            ->get()
            ->each(function (PayrollLine $line): void {
                foreach (self::STAFF_IDS as $field) {
                    if (blank($line->{$field}) && filled($line->staff?->{$field})) {
                        $line->setAttribute($field, $line->staff->{$field});
                    }
                }
            });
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

    private static function addWorkingDays(Carbon $from, int $days): Carbon
    {
        $date = $from->copy();
        $added = 0;

        while ($added < $days) {
            $date->addDay();
            if ($date->isWeekday()) {
                $added++;
            }
        }

        return $date;
    }
}
