<?php

namespace App\Support\Messaging;

use App\Enums\BehaviourKind;
use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Models\AttendanceRecord;
use App\Models\BehaviourRecord;
use App\Models\ClassArm;
use App\Models\Enrolment;
use App\Models\LibraryLoan;
use App\Models\MessageLog;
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
    public function __construct(private ParentMessenger $messenger, private ParentAlerts $alerts, private CurrentSchool $currentSchool) {}

    /**
     * "Payment received": after the bursar records money, or a parent pays online.
     */
    public function paymentReceived(Payment $payment, ?User $by = null): int
    {
        $school = $this->school();
        $student = $payment->student;
        $balance = FeeStatement::for($student)->owed();
        $amount = Money::format($payment->amount);

        $this->alerts->send(
            $student,
            "Payment received: {$amount} for {$student->fullName()}",
            "{$school->name} has received {$amount} for {$student->fullName()}’s school fees. Receipt number {$payment->receipt_no}. ".($balance > 0 ? 'The balance still owed is '.Money::format($balance).'.' : 'All invoices issued so far are paid in full.'),
        );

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
     * "Payment reversed": when an admin undoes a receipt. Always shown in the notice bell.
     */
    public function paymentReversed(Payment $payment, string $reason, ?User $by = null): int
    {
        $school = $this->school();
        $student = $payment->student;
        $balance = FeeStatement::for($student)->owed();
        $amount = Money::format($payment->amount);

        $this->alerts->send(
            $student,
            "Payment reversed: receipt {$payment->receipt_no}",
            "{$school->name} reversed receipt {$payment->receipt_no} for {$amount}. Reason: {$reason}. The amount now owed is ".Money::format($balance).'.',
        );

        return $this->messenger->send($student, MessageKind::PaymentReversed, new ParentMessage(
            subject: "Payment reversed: receipt {$payment->receipt_no}",
            paragraphs: [
                "{$school->name} has reversed receipt {$payment->receipt_no} for {$amount}, paid for {$student->fullName()}.",
                "Reason: {$reason}.",
                'The amount now owed is '.Money::format($balance).'.',
            ],
            sms: $this->short("{$school->name}: receipt {$payment->receipt_no} for ".self::smsMoney($payment->amount)." was reversed. Reason: {$reason}. Now owed: ".self::smsMoney($balance).'.'),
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

            $this->alerts->send(
                $student,
                "{$student->first_name}’s {$term->name} results are out",
                "{$student->fullName()}’s {$term->name} report card ({$classArm->displayName()}) is ready. Open it from the child’s page. The link asks for the phone number you gave the school.",
            );

            $queued += $this->messenger->send($student, MessageKind::ResultsPublished, new ParentMessage(
                subject: "{$student->first_name}’s {$term->name} results are out",
                paragraphs: [
                    "{$student->fullName()}’s {$term->name} report card ({$classArm->displayName()}, {$term->academicSession->name} session) is ready.",
                    'The link works for '.ReportCard::LINK_DAYS.' days. To keep results private, it asks for the phone number you gave the school before it opens. You can print the report card or save it as a PDF.',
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

        $this->alerts->send(
            $student,
            "{$student->first_name} was marked absent today",
            "{$student->fullName()} was marked absent from school on {$day}. If you know why, please let the school know.",
        );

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
     * A merit or an incident the teacher chose to share with the parents.
     */
    public function behaviour(BehaviourRecord $record, ?User $by = null): int
    {
        $school = $this->school();
        $student = $record->student;
        $merit = $record->kind === BehaviourKind::Merit;
        $what = $record->category->label();
        $action = $record->action ? ' Action taken: '.$record->action->label().($record->action_until ? ' until '.$record->action_until->format('l j F') : '').'.' : '';

        return $this->messenger->send($student, MessageKind::Behaviour, new ParentMessage(
            subject: $merit ? "A merit for {$student->first_name}: {$what}" : "A note about {$student->first_name}’s behaviour",
            paragraphs: array_values(array_filter([
                ($merit ? "We are pleased to tell you that {$student->fullName()} earned a merit for " : "We need to let you know about {$student->fullName()}: ").mb_strtolower($what).' on '.$record->occurred_on->format('l j F').'.',
                $record->description.$action,
                $merit ? 'Well done, and thank you for your support at home.' : 'Please talk with your child about it, and contact the school if you would like to discuss it.',
            ])),
            sms: $this->short("{$school->name}: ".($merit ? "{$student->first_name} earned a merit for ".mb_strtolower($what).'. Well done!' : "a note about {$student->first_name}: ".mb_strtolower($what).'.'.$action.' Please contact the school.')),
        ), $record, $by);
    }

    /**
     * A library book is overdue. Sent at most once a week per loan.
     */
    public function libraryOverdue(LibraryLoan $loan, ?User $by = null): int
    {
        $school = $this->school();
        $student = $loan->student;

        if ($student === null || MessageLog::query()->where('kind', MessageKind::LibraryOverdue)->where('related_type', $loan->getMorphClass())->where('related_id', $loan->id)->where('created_at', '>=', now()->subWeek())->exists()) {
            return 0;
        }

        $title = $loan->book->title;

        return $this->messenger->send($student, MessageKind::LibraryOverdue, new ParentMessage(
            subject: "Library book overdue: {$student->first_name}",
            paragraphs: [
                "{$student->fullName()} borrowed “{$title}” from the school library and it was due back on {$loan->due_on->format('l j F')}.",
                'Please remind them to return it as soon as possible.',
            ],
            sms: $this->short("{$school->name} library: {$student->first_name} should have returned \"{$title}\" on {$loan->due_on->format('j M')}. Please remind them."),
        ), $loan, $by, self::channelsFor(), once: false);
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

    /**
     * The school's channels, as a list for messages sent on staff request.
     *
     * @return list<MessageChannel>
     */
    private static function channelsFor(): array
    {
        return ParentMessenger::channels() ?: [MessageChannel::Email];
    }

    private function school(): School
    {
        return $this->currentSchool->getOrFail();
    }
}
