<?php

namespace App\Support\Messaging;

use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Models\AttendanceRecord;
use App\Models\ClassArm;
use App\Models\Enrolment;
use App\Models\Payment;
use App\Models\School;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\Finance\FeeStatement;
use App\Support\Money;
use App\Support\Results\ReportCard;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;

/**
 * The automatic messages to parents, worded once for email and once for SMS. SMS text
 * keeps to plain characters (N for naira, straight quotes) so a message fits one page.
 */
final class ParentMessages
{
    public function __construct(private ParentMessenger $messenger, private CurrentSchool $currentSchool) {}

    /**
     * "Payment received": after the bursar records money, or a parent pays online.
     */
    public function paymentReceived(Payment $payment, ?User $by = null): int
    {
        $school = $this->school();
        $student = $payment->student;
        $balance = FeeStatement::for($student)->owed();
        $amount = Money::format($payment->amount);

        return $this->messenger->send($student, MessageKind::PaymentReceipt, new ParentMessage(
            subject: "Payment received: {$amount} for {$student->fullName()}",
            paragraphs: [
                "{$school->name} has received {$amount} for {$student->fullName()}’s school fees, paid on {$payment->paid_at?->format('l j F Y')}. Receipt number {$payment->receipt_no}.",
                $balance > 0 ? 'The balance still owed is '.Money::format($balance).'.' : 'All invoices issued so far are paid in full. Thank you.',
            ],
            sms: $this->short("{$school->name}: received ".self::smsMoney($payment->amount)." for {$student->first_name}, receipt {$payment->receipt_no}. ".($balance > 0 ? 'Balance: '.self::smsMoney($balance).'.' : 'Fees fully paid. Thank you.')),
            actionText: 'View the receipt',
            actionUrl: route('school.payments.receipt', ['school' => $school->slug, 'payment' => $payment]),
        ), $payment, $by);
    }

    /**
     * "Results are out": when a class's results are published, with a link to the report card.
     */
    public function resultsPublished(ClassArm $classArm, Term $term, ?User $by = null): int
    {
        $school = $this->school();
        $queued = 0;

        $enrolments = Enrolment::query()
            ->with('student')
            ->where('class_arm_id', $classArm->id)
            ->where('academic_session_id', $term->academic_session_id)
            ->whereHas('student')
            ->get();

        foreach ($enrolments as $enrolment) {
            $student = $enrolment->student;
            $link = ReportCard::link($school, $student, $term);

            $queued += $this->messenger->send($student, MessageKind::ResultsPublished, new ParentMessage(
                subject: "{$student->first_name}’s {$term->name} results are out",
                paragraphs: [
                    "{$student->fullName()}’s {$term->name} report card ({$classArm->displayName()}, {$term->academicSession->name} session) is ready.",
                    'The link works without signing in for '.ReportCard::LINK_DAYS.' days. You can print it or save it as a PDF.',
                ],
                sms: $this->short("{$school->name}: {$student->first_name}'s {$term->name} report card is ready. View: {$link}"),
                actionText: 'Open the report card',
                actionUrl: $link,
            ), $enrolment, $by);
        }

        return $queued;
    }

    /**
     * "Your child is absent today": sent a few minutes after the register is saved, and only if
     * the child is still marked absent then.
     */
    public function absent(AttendanceRecord $record, Student $student, ?User $by = null): int
    {
        $school = $this->school();
        $day = Carbon::parse($record->date)->format('l j F');

        return $this->messenger->send($student, MessageKind::AbsenceAlert, new ParentMessage(
            subject: "{$student->first_name} was marked absent today",
            paragraphs: [
                "{$student->fullName()} was marked absent from school on {$day}.",
                'If you know why, please let the school know. If this is a mistake, the class teacher can correct the register.',
            ],
            sms: $this->short("{$school->name}: {$student->first_name} was marked absent today ({$day}). Please contact the school if you know why."),
        ), $record, $by, delayMinutes: 10);
    }

    /**
     * A fee reminder by SMS, with the pay link.
     */
    public function feeReminder(Student $student, FeeStatement $statement, User $by): int
    {
        $school = $this->school();

        return $this->messenger->send($student, MessageKind::FeeReminder, new ParentMessage(
            subject: "School fees reminder: {$student->fullName()}",
            paragraphs: ["{$student->fullName()}’s school fees of ".Money::format($statement->owed()).' are outstanding.'],
            sms: $this->short("{$school->name}: {$student->first_name}'s fees of ".self::smsMoney($statement->owed()).' are outstanding. Pay: '.$statement->payLink()),
        ), by: $by, channels: [MessageChannel::Sms]);
    }

    /**
     * Naira for SMS: "N45,000" (the ₦ sign would make the message cost double).
     */
    public static function smsMoney(int $kobo): string
    {
        return 'N'.number_format(intdiv(abs($kobo), 100));
    }

    private function short(string $text): string
    {
        return str_replace(['’', '‘', '“', '”', '—', '–'], ["'", "'", '"', '"', '-', '-'], $text);
    }

    private function school(): School
    {
        return $this->currentSchool->getOrFail();
    }
}
