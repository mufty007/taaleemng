<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person’s pay on a payroll run. Amounts are in kobo, snapped when prepared.
 * `allowances` and `deductions` are totals; the parts sit beside them.
 *
 * @property Carbon|null $paid_at
 * @property Carbon|null $emailed_at
 */
#[Fillable([
    'payroll_run_id', 'staff_id', 'staff_name', 'staff_no', 'designation',
    'basic_salary', 'housing_allowance', 'transport_allowance', 'allowances', 'deductions',
    'paye', 'taxable_pay', 'rent_relief', 'pension_employee', 'pension_employer', 'nhf', 'other_deductions', 'net_pay',
    'tax_id', 'nin', 'state_of_residence', 'pension_pin', 'pension_administrator', 'nhf_number',
    'bank_name', 'bank_code', 'bank_account_name', 'bank_account_number', 'paid_at', 'emailed_at',
])]
class PayrollLine extends Model
{
    use BelongsToSchool, HasUlids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'basic_salary' => 'integer',
            'housing_allowance' => 'integer',
            'transport_allowance' => 'integer',
            'allowances' => 'integer',
            'deductions' => 'integer',
            'paye' => 'integer',
            'taxable_pay' => 'integer',
            'rent_relief' => 'integer',
            'pension_employee' => 'integer',
            'pension_employer' => 'integer',
            'nhf' => 'integer',
            'other_deductions' => 'integer',
            'net_pay' => 'integer',
            'paid_at' => 'datetime',
            'emailed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function gross(): int
    {
        return $this->basic_salary + $this->allowances;
    }

    /**
     * Allowances other than housing and transport.
     */
    public function otherAllowances(): int
    {
        return max(0, $this->allowances - $this->housing_allowance - $this->transport_allowance);
    }

    public function pensionable(): int
    {
        return $this->basic_salary + $this->housing_allowance + $this->transport_allowance;
    }

    /**
     * Earnings and deductions as labelled rows, for payslips. Empty rows are left out.
     *
     * @return array{earnings: array<string, int>, deductions: array<string, int>}
     */
    public function payslipRows(): array
    {
        return [
            'earnings' => array_filter([
                'Basic salary' => $this->basic_salary,
                'Housing allowance' => $this->housing_allowance,
                'Transport allowance' => $this->transport_allowance,
                'Other allowances' => $this->otherAllowances(),
            ], fn (int $amount, string $label) => $amount > 0 || $label === 'Basic salary', ARRAY_FILTER_USE_BOTH),
            'deductions' => array_filter([
                'PAYE tax' => $this->paye,
                'Pension (employee)' => $this->pension_employee,
                'National Housing Fund' => $this->nhf,
                'Other deductions' => $this->other_deductions,
            ], fn (int $amount) => $amount > 0),
        ];
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }
}
