<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Your child has been offered admission": a link to read and accept the admission letter.
 *
 * Plain values only, so the queue worker needs no school context to send it.
 */
class AdmissionLetterNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $schoolName,
        public string $childName,
        public string $className,
        public string $sessionName,
        public string $acceptBy,
        public ?string $fees,
        public string $link,
        public ?string $parentName = null,
        public ?string $schoolEmail = null,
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
            ->subject("Offer of admission for {$this->childName}: {$this->schoolName}")
            ->greeting($this->parentName ? "Dear {$this->parentName}," : 'Dear Parent,')
            ->line("Congratulations! {$this->childName} has been offered admission into {$this->className} for the {$this->sessionName} session at {$this->schoolName}.")
            ->action('Read the admission letter', $this->link)
            ->line("Please accept the offer by {$this->acceptBy}. You can accept it from the letter’s page.".($this->fees ? " The first term’s fees come to {$this->fees}; the letter lists each item." : ''))
            ->salutation("{$this->schoolName} admissions");

        // Every school sends through the platform's one email account; replies go to the school.
        if (filled($this->schoolEmail)) {
            $mail->replyTo((string) $this->schoolEmail, $this->schoolName);
        }

        return $mail;
    }
}
