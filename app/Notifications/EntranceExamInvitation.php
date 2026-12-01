<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Your child's entrance exam": the exam room link and the temporary code, to a parent's email.
 *
 * Plain values only, so the queue worker needs no school context to send it.
 */
class EntranceExamInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $schoolName,
        public string $childName,
        public string $examTitle,
        public ?string $examAt,
        public bool $online,
        public string $link,
        public string $code,
        public string $codeExpires,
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
            ->subject("Entrance exam for {$this->childName}: {$this->schoolName}")
            ->greeting($this->parentName ? "Dear {$this->parentName}," : 'Dear Parent,')
            ->line("{$this->childName} is booked for {$this->schoolName}’s entrance exam: {$this->examTitle}.".($this->examAt ? " It is on {$this->examAt}." : ''));

        if ($this->online) {
            $mail->line('The exam is taken on a computer or phone. Open the exam page and type this code:')
                ->line("**{$this->code}**")
                ->action('Open the exam page', $this->link)
                ->line("The code works until {$this->codeExpires} and can be used once. If the school asks {$this->childName} to sit it at the school, bring the code along.");
        } else {
            $mail->line("The exam is written on paper at the school. Please arrive a little early. {$this->childName}’s exam code is **{$this->code}**.");
        }

        $mail->salutation("{$this->schoolName} admissions");

        // Every school sends through the platform's one email account; replies go to the school.
        if (filled($this->schoolEmail)) {
            $mail->replyTo((string) $this->schoolEmail, $this->schoolName);
        }

        return $mail;
    }
}
