<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\School;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Spatie\Activitylog\Models\Activity;

/**
 * Demo seeds turn activity logging off while they write payments. This puts those
 * payments, reversals and expenses back on the Finance activity log.
 */
#[Signature('taaleem:backfill-finance-log')]
#[Description('Write missing Finance activity rows from payments, reversals and expenses')]
class BackfillFinanceLog extends Command
{
    public function handle(CurrentSchool $currentSchool): int
    {
        $written = 0;

        foreach (School::query()->cursor() as $school) {
            $currentSchool->run($school, function () use ($school, &$written): void {
                if (Activity::query()->where('school_id', $school->id)->where('log_name', 'fees')->exists()) {
                    return;
                }

                foreach (Payment::query()->with(['student', 'recorder'])->whereNotNull('receipt_no')->cursor() as $payment) {
                    $payment->loadMissing(['student', 'recorder']);
                    activity('fees')->performedOn($payment)->causedBy($payment->recorder)
                        ->createdAt($payment->paid_at ?? $payment->created_at)
                        ->log('recorded '.Money::format($payment->amount).' ('.$payment->method->label().') for '.$payment->student->fullName().', receipt '.$payment->receipt_no);
                    $written++;

                    if ($payment->status === PaymentStatus::Reversed) {
                        $reason = (string) (($payment->meta ?? [])['reversal_reason'] ?? 'reversed');
                        activity('fees')->performedOn($payment)->causedBy($payment->recorder)
                            ->createdAt($payment->updated_at)
                            ->log('reversed receipt '.$payment->receipt_no.' ('.Money::format($payment->amount)."): {$reason}");
                        $written++;
                    }
                }

                foreach (Expense::query()->with('recorder')->cursor() as $expense) {
                    $expense->loadMissing('recorder');
                    activity('finance')->performedOn($expense)->causedBy($expense->recorder)
                        ->createdAt($expense->created_at)
                        ->log('recorded '.Money::format($expense->amount).' spent on '.$expense->description);
                    $written++;
                }
            });
        }

        $this->info($written === 0 ? 'Finance activity is already on the log.' : "Wrote {$written} Finance activity rows.");

        return self::SUCCESS;
    }
}
