<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "The school has answered your message": the reply, and a link to the conversation.
 *
 * Plain values only, so the queue worker needs no school context to send it.
 */
class InboxReplyMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $schoolName,
        public ?string $schoolEmail,
        public string $parentName,
        public string $subject,
        public string $staffName,
        public string $body,
        public string $url,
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
            ->subject("Re: {$this->subject}")
            ->greeting("Dear {$this->parentName},")
            ->line("{$this->staffName} at {$this->schoolName} has replied to your message:");

        foreach (preg_split('/\R{2,}/', trim($this->body)) ?: [] as $paragraph) {
            $mail->line('“'.trim($paragraph).'”');
        }

        return $mail->action('Open the conversation', $this->url)
            ->line('Reply from the portal so the right person at the school sees it.')
            ->salutation($this->schoolName);
    }
}
