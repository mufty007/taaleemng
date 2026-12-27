<?php

namespace App\Console\Commands;

use App\Actions\Billing\RenewSchoolSubscription;
use App\Actions\Billing\SendSchoolInvoice;
use App\Enums\SchoolStatus;
use App\Models\School;
use App\Models\SchoolInvoice;
use App\Support\Money;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Invoice each active school shortly before its paid time ends. Schools that ran out more
 * than a week ago are left for Ta'aleem to follow up by hand.
 */
#[Signature('taaleem:renew-subscriptions {--dry-run : List the schools without billing or emailing anyone}')]
#[Description('Issue and email renewal invoices to schools whose paid time is ending')]
class RenewSubscriptions extends Command
{
    public function handle(RenewSchoolSubscription $renew, SendSchoolInvoice $send): int
    {
        $days = (int) config('taaleem.renewal_days');

        if ($days < 1) {
            $this->warn('Automatic renewals are switched off (TAALEEM_RENEWAL_DAYS).');

            return self::SUCCESS;
        }

        $schools = School::query()
            ->where('status', SchoolStatus::Active)
            ->where('auto_renew', true)
            ->whereDate('paid_until', '>=', today()->subWeek())
            ->whereDate('paid_until', '<=', today()->addDays($days))
            ->orderBy('paid_until')
            ->get();
        $failed = false;

        foreach ($schools as $school) {
            if ($this->option('dry-run')) {
                $this->line("{$school->name}: paid up to {$school->paid_until?->format('j M Y')}");

                continue;
            }

            try {
                $result = $renew->handle($school);

                if ($result instanceof SchoolInvoice) {
                    $send->handle($result);
                    activity('platform')->performedOn($school)->tap(fn ($activity) => $activity->school_id = $school->id)
                        ->log("sent renewal invoice {$result->number} for ".Money::format($result->amount));
                    $result = "sent {$result->number}";
                }

                $this->line("{$school->name}: {$result}");
            } catch (Throwable $exception) {
                // One school's problem must not stop the rest from being billed.
                report($exception);
                $failed = true;
                $this->error("{$school->name}: {$exception->getMessage()}");
            }
        }

        $this->info($schools->count().' '.str('school')->plural($schools->count()).' checked.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
