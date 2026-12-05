<?php

namespace App\Jobs;

use App\Models\PayrollLine;
use App\Notifications\PayslipMail;
use App\Support\Finance\Payslips;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolAware;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Emails one payslip, as a PDF, to the member of staff it belongs to.
 */
class EmailPayslip implements ShouldQueue
{
    use Queueable, SchoolAware;

    public int $tries = 2;

    public function __construct(public int $payrollLineId, int $schoolId)
    {
        $this->schoolId = $schoolId;
    }

    public function handle(CurrentSchool $currentSchool): void
    {
        $line = PayrollLine::query()->with(['run', 'staff.user'])->find($this->payrollLineId);
        $email = $line?->staff?->email ?: $line?->staff?->user?->email;

        if ($line === null || $line->run->isVoid() || blank($email)) {
            return;
        }

        $school = $currentSchool->getOrFail();

        Notification::route('mail', [$email => $line->staff_name])->notifyNow(new PayslipMail(
            schoolName: $school->name,
            schoolEmail: $school->email,
            staffName: $line->staff_name,
            month: $line->run->label(),
            netPay: Money::format($line->net_pay),
            pdf: Payslips::pdf($school, $line->run, collect([$line])),
            filename: Payslips::filename($line->run, $line),
            portalUrl: $line->staff?->user_id ? route('school.my-payslips.index', ['school' => $school->slug]) : null,
        ));

        $line->update(['emailed_at' => now()]);
    }
}
