<?php

namespace App\Support\Finance;

use App\Enums\InvoiceStatus;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Support\Money;
use App\Support\Payments\Paystack;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\URL;

/**
 * What a student owes, the link a parent can pay it from without signing in,
 * and the reminder message that carries that link.
 */
final class FeeStatement
{
    /** How long a pay link in a reminder keeps working. */
    public const LINK_DAYS = 30;

    /**
     * @param  Collection<int, Invoice>  $invoices
     */
    private function __construct(
        public readonly Student $student,
        public readonly Collection $invoices,
    ) {}

    public static function for(Student $student): self
    {
        return new self($student, Invoice::query()
            ->where('student_id', $student->id)
            ->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::PartPaid])
            ->with(['term.academicSession', 'lines'])
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (Invoice $invoice): string => $invoice->term->starts_on->toDateString())
            ->values());
    }

    public function owed(): int
    {
        return (int) $this->invoices->sum(fn (Invoice $invoice): int => $invoice->balance());
    }

    /**
     * A signed link to this student's fees page: works for whoever the school sends it to, for 30 days.
     */
    public function payLink(): string
    {
        return self::linkFor($this->student);
    }

    public static function linkFor(Student $student): string
    {
        return URL::temporarySignedRoute('pay.show', now()->addDays(self::LINK_DAYS), [
            'school' => app(CurrentSchool::class)->getOrFail()->slug,
            'student' => $student->ulid,
        ]);
    }

    /**
     * Whether parents can pay this school online (platform Paystack plus the school's payout account).
     */
    public static function canPayOnline(): bool
    {
        $paystack = app(Paystack::class);

        if (! (app(CurrentSchool::class)->get()?->hasModule('online-payments') ?? true)) {
            return false;
        }

        return $paystack->isConfigured()
            && (filled(SchoolSetting::valueFor('paystack_subaccount')) || ! $paystack->requiresSubaccount());
    }

    /**
     * Public pages and printed invoices may say parents pay online only when live Paystack
     * keys can take real money. Test keys stay on Health as a warning.
     */
    public static function offersLiveOnlinePayment(): bool
    {
        return self::canPayOnline() && app(Paystack::class)->isLive();
    }

    /**
     * The school's bank account for parents who pay by transfer, from Settings > Payouts.
     * Saved even before online payment is switched on, so parents always have somewhere to pay.
     *
     * @return array{bank: string, number: string, name: string}|null
     */
    public static function transferDetails(): ?array
    {
        $bank = SchoolSetting::valueFor('payout_bank_name');
        $number = SchoolSetting::valueFor('payout_account_number');
        $name = SchoolSetting::valueFor('payout_account_name');

        return filled($bank) && filled($number) && filled($name)
            ? ['bank' => (string) $bank, 'number' => (string) $number, 'name' => (string) $name]
            : null;
    }

    /**
     * The words of a reminder, for email or WhatsApp.
     */
    public function message(School $school, ?Guardian $guardian, string $link): string
    {
        return self::messageFor($school, $this->student, $guardian, $this->owed(), $link);
    }

    public static function messageFor(School $school, Student $student, ?Guardian $guardian, int $owed, string $link, ?bool $online = null): string
    {
        $greeting = $guardian ? 'Dear '.trim(($guardian->title ? $guardian->title.' ' : '').$guardian->last_name).',' : 'Dear Parent,';
        $action = ($online ?? self::canPayOnline()) ? 'Pay securely online here' : 'See the details here';

        return "{$greeting} this is a reminder from {$school->name} that {$student->fullName()}’s school fees of "
            .Money::format($owed)." are outstanding. {$action}: {$link} Thank you.";
    }
}
