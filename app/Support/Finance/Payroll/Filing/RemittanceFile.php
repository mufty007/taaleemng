<?php

namespace App\Support\Finance\Payroll\Filing;

use App\Enums\RemittanceKind;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Support\Finance\Payroll\PayrollExports;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One thing to file and pay for a month: PAYE for one state, pension for everyone (PenCom
 * takes a single schedule whatever each person's administrator), or NHF. This is what a
 * filing partner receives.
 */
final readonly class RemittanceFile
{
    public const PENSION_PAYEE = 'PenCom';

    public const NHF_PAYEE = 'FMBN';

    /**
     * @param  Collection<int, PayrollLine>  $lines
     */
    public function __construct(
        public PayrollRun $run,
        public RemittanceKind $kind,
        public string $payee,
        public Collection $lines,
        public int $amount,
        public Carbon $dueOn,
        public ?string $employerCode,
    ) {}

    public function payeeLabel(): string
    {
        return match ($this->kind) {
            RemittanceKind::Paye => PayrollExports::taxOffice($this->payee),
            RemittanceKind::Pension => 'a PenCom-approved provider, for all administrators',
            RemittanceKind::Nhf => 'the Federal Mortgage Bank of Nigeria',
        };
    }

    /**
     * What would stop this being accepted, in words the bursar can act on.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $names = fn (callable $missing): string => $this->lines->filter($missing)->pluck('staff_name')->join(', ', ' and ');
        $pins = $this->lines->pluck('pension_pin')->filter();

        $problems = match ($this->kind) {
            RemittanceKind::Paye => [
                'No state of residence for' => $this->payee === PayrollExports::UNKNOWN_STATE ? $names(fn () => true) : '',
                // From 2026 a person's NIN serves as their tax ID, so either one will do.
                'No tax ID or NIN for' => $names(fn (PayrollLine $line) => blank($line->tax_id) && blank($line->nin)),
            ],
            RemittanceKind::Pension => [
                'No RSA PIN for' => $names(fn (PayrollLine $line) => blank($line->pension_pin)),
                'The RSA PIN should be PEN and 12 digits for' => $names(fn (PayrollLine $line) => filled($line->pension_pin) && preg_match('/^PEN\d{12}$/', $line->pension_pin) !== 1),
                'The same RSA PIN is used by' => $names(fn (PayrollLine $line) => $pins->filter(fn (string $pin) => $pin === $line->pension_pin)->count() > 1),
                'No pension administrator for' => $names(fn (PayrollLine $line) => blank($line->pension_administrator)),
            ],
            RemittanceKind::Nhf => [
                'No NHF number for' => $names(fn (PayrollLine $line) => blank($line->nhf_number)),
            ],
        };

        $list = [];

        if ($this->kind === RemittanceKind::Pension && blank($this->employerCode)) {
            $list[] = 'The school’s PenCom employer code is missing. Add it in Payroll, Deductions.';
        }

        foreach ($problems as $problem => $staff) {
            if ($staff !== '') {
                $list[] = "{$problem} {$staff}.";
            }
        }

        return $list;
    }
}
