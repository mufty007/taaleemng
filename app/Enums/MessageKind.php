<?php

namespace App\Enums;

/**
 * Why Ta'aleem sent a parent a message.
 */
enum MessageKind: string
{
    case PaymentReceipt = 'payment_receipt';
    case PaymentReversed = 'payment_reversed';
    case ResultsPublished = 'results_published';
    case AbsenceAlert = 'absence_alert';
    case FeeReminder = 'fee_reminder';
    case Behaviour = 'behaviour';
    case LibraryOverdue = 'library_overdue';

    public function label(): string
    {
        return match ($this) {
            self::PaymentReceipt => 'Payment receipt',
            self::PaymentReversed => 'Payment reversed',
            self::ResultsPublished => 'Results are out',
            self::AbsenceAlert => 'Absence alert',
            self::FeeReminder => 'Fee reminder',
            self::Behaviour => 'Behaviour note',
            self::LibraryOverdue => 'Library book overdue',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::PaymentReceipt => 'receipt-text',
            self::PaymentReversed => 'receipt-text',
            self::ResultsPublished => 'file-text',
            self::AbsenceAlert => 'user-x',
            self::FeeReminder => 'hand-coins',
            self::Behaviour => 'shield-check',
            self::LibraryOverdue => 'book-x',
        };
    }

    /**
     * The school setting that switches this kind of automatic message on, if any.
     */
    public function setting(): ?string
    {
        return match ($this) {
            self::PaymentReceipt, self::PaymentReversed => 'notify_payment_receipts',
            self::ResultsPublished => 'notify_results',
            self::AbsenceAlert => 'notify_absence',
            self::Behaviour => 'notify_behaviour',
            self::FeeReminder, self::LibraryOverdue => null,
        };
    }
}
