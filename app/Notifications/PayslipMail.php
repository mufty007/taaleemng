<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A member of staff's payslip, attached as a PDF. Sent from the EmailPayslip job,
 * so it is not queued again.
 */
class PayslipMail extends Notification
{
    public function __construct(
        public string $schoolName,
        public ?string $schoolEmail,
        public string $staffName,
        public string $month,
        public string $netPay,
        public string $pdf,
        public string $filename,
        public ?string $portalUrl = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Your payslip for {$this->month}")
            ->greeting("Dear {$this->staffName},")
            ->line("Your {$this->month} payslip from {$this->schoolName} is attached as a PDF. Net pay: {$this->netPay}.");

        if ($this->portalUrl) {
            $mail->action('See all my payslips', $this->portalUrl);
        }

        $mail->line('If anything on it looks wrong, please speak to the bursary.')
            ->salutation("{$this->schoolName} bursary")
            ->attachData($this->pdf, $this->filename, ['mime' => 'application/pdf']);

        if (filled($this->schoolEmail)) {
            $mail->replyTo((string) $this->schoolEmail, $this->schoolName);
        }

        return $mail;
    }
}
