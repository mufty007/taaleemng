<?php

namespace App\Notifications;

use App\Models\SchoolInvoice;
use App\Support\Marketing\CompanyDetails;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Ta'aleem's subscription invoice, emailed to a school's admins.
 */
class SchoolInvoiceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SchoolInvoice $invoice) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $invoice = $this->invoice->loadMissing('school');

        $mail = (new MailMessage)
            ->subject("Ta’aleem invoice {$invoice->number} for {$invoice->school->name}")
            ->greeting('Hello,')
            ->line("Here is Ta’aleem’s invoice for {$invoice->school->name}: {$invoice->period}.");

        foreach ($invoice->items() as $line) {
            $mail->line($line['description'].': '.Money::format((int) $line['amount']));
        }

        return $mail
            ->line('Total **'.Money::format($invoice->amount).'**, due by '.$invoice->due_on->format('j F Y').'.')
            ->action('See it in Settings', route('school.settings.edit', ['school' => $invoice->school->slug]))
            ->line(CompanyDetails::transferInstructions().' Call us if you have any questions. Thank you for using Ta’aleem.');
    }
}
