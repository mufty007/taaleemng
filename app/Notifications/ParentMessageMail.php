<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email for any logged parent message (receipt, results, absence alert…). Sent from
 * the DeliverMessage job, so it is not queued again.
 */
class ParentMessageMail extends Notification
{
    /**
     * @param  list<string>  $paragraphs
     */
    public function __construct(
        public string $schoolName,
        public ?string $schoolEmail,
        public string $subject,
        public ?string $parentName,
        public array $paragraphs,
        public ?string $actionText = null,
        public ?string $actionUrl = null,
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
            ->subject($this->subject)
            ->greeting($this->parentName ? "Dear {$this->parentName}," : 'Dear Parent,');

        foreach ($this->paragraphs as $index => $paragraph) {
            $mail->line($paragraph);

            // The button goes after the first paragraph, where the news is.
            if ($index === 0 && $this->actionText && $this->actionUrl) {
                $mail->action($this->actionText, $this->actionUrl);
            }
        }

        $mail->salutation($this->schoolName);

        // Every school sends through the platform's one email account; replies go to the school.
        if (filled($this->schoolEmail)) {
            $mail->replyTo((string) $this->schoolEmail, $this->schoolName);
        }

        return $mail;
    }
}
