<?php

namespace App\Actions\Payroll;

use App\Enums\PayrollRunStatus;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Staff;
use App\Models\User;
use App\Support\Finance\CashflowPeriod;
use App\Support\Finance\Payroll\PayCalculator;
use App\Support\Finance\Payroll\PayrollExports;
use App\Support\Finance\Payroll\PayrollSettings;
use App\Support\Messaging\StaffAlerts;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Build a month’s payroll from active staff who have a basic salary set, with PAYE,
 * pension and NHF worked out from each person’s record and the school’s payroll settings.
 */
class PreparePayroll
{
    /**
     * @return array{run: PayrollRun, skipped: int}
     */
    public function handle(int $year, int $month, User $preparer): array
    {
        abort_unless($month >= 1 && $month <= 12, 422);
        abort_unless($year >= 2000 && $year <= 2100, 422);

        $existing = PayrollRun::query()
            ->counted()
            ->where('year', $year)
            ->where('month', $month)
            ->first();

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'month' => $existing->label().' payroll is already prepared. Open it, or void it first to start again.',
            ]);
        }

        $staff = Staff::query()
            ->active()
            ->withSalary()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        if ($staff->isEmpty()) {
            throw ValidationException::withMessages([
                'month' => 'No active staff have a basic salary yet. Set salaries on each staff record first.',
            ]);
        }

        $periodDay = Carbon::createFromDate($year, $month, 15)->startOfDay();
        $skipped = Staff::query()->active()->where(fn ($query) => $query->whereNull('basic_salary')->orWhere('basic_salary', '<=', 0))->count();

        $settings = PayrollSettings::current();

        return DB::transaction(function () use ($year, $month, $preparer, $staff, $periodDay, $skipped, $settings): array {
            $run = PayrollRun::query()->create([
                'year' => $year,
                'month' => $month,
                'term_id' => CashflowPeriod::termFor($periodDay)?->id,
                'status' => PayrollRunStatus::Prepared,
                'prepared_by' => $preparer->id,
            ]);

            $totals = ['gross_total' => 0, 'deductions_total' => 0, 'net_total' => 0, 'paye_total' => 0, 'pension_employee_total' => 0, 'pension_employer_total' => 0, 'nhf_total' => 0];

            foreach ($staff as $member) {
                $pay = PayCalculator::forStaff($member, $settings);

                PayrollLine::query()->create([
                    'payroll_run_id' => $run->id,
                    'staff_id' => $member->id,
                    'staff_name' => $member->fullName(),
                    'staff_no' => $member->staff_no,
                    'designation' => $member->designation,
                    ...$pay->toLineAttributes(),
                    'tax_id' => $member->tax_id,
                    'nin' => $member->nin,
                    'state_of_residence' => $member->state_of_residence,
                    'pension_pin' => $pay->pensionEmployee > 0 ? $member->pension_pin : null,
                    'pension_administrator' => $pay->pensionEmployee > 0 ? $member->pension_administrator : null,
                    'nhf_number' => $pay->nhf > 0 ? $member->nhf_number : null,
                    'bank_name' => $member->bank_name,
                    'bank_code' => $member->bank_code,
                    'bank_account_name' => $member->bank_account_name,
                    'bank_account_number' => $member->bank_account_number,
                ]);

                $totals['gross_total'] += $pay->gross();
                $totals['deductions_total'] += $pay->deductions();
                $totals['net_total'] += $pay->net();
                $totals['paye_total'] += $pay->paye;
                $totals['pension_employee_total'] += $pay->pensionEmployee;
                $totals['pension_employer_total'] += $pay->pensionEmployer;
                $totals['nhf_total'] += $pay->nhf;
            }

            $run->update($totals + ['headcount' => $staff->count()]);
            $run->load('lines');

            activity('finance')->performedOn($run)->log(
                'prepared payroll for '.$run->label().': '.$staff->count().' staff, '.Money::format($totals['net_total']).' net'
            );

            $named = PayrollExports::namedGaps($run);
            $notes = array_filter([
                $named['tax_id'] !== [] ? 'no tax ID: '.implode(', ', $named['tax_id']) : null,
                $named['nin'] !== [] ? 'no NIN: '.implode(', ', $named['nin']) : null,
                $named['state'] !== [] ? 'no state of residence: '.implode(', ', $named['state']) : null,
                $named['pension_pin'] !== [] ? 'no RSA PIN: '.implode(', ', $named['pension_pin']) : null,
                $named['nhf_number'] !== [] ? 'no NHF number: '.implode(', ', $named['nhf_number']) : null,
                $named['bank'] !== [] ? 'no bank account: '.implode(', ', $named['bank']) : null,
            ]);

            if ($notes !== []) {
                app(StaffAlerts::class)->notifySchoolAdmins(
                    'Payroll needs staff IDs',
                    $run->label().' payroll is missing details. '.implode('. ', $notes).'. Add them on each staff record. The bursar cannot open Staff.',
                );
            }

            return ['run' => $run->refresh(), 'skipped' => $skipped];
        });
    }
}
