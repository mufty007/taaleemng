<?php

namespace App\Jobs;

use App\Console\Commands\ReconcileMessageLog;
use App\Enums\AttendanceStatus;
use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Models\AttendanceRecord;
use App\Models\MessageLog;
use App\Notifications\ParentMessageMail;
use App\Support\Messaging\Sms\Sms;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\SchoolAware;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one logged message to a parent, by email or SMS, and records how it went. A failed
 * send is recorded, not retried, so a parent never gets the same message twice.
 */
class DeliverMessage implements ShouldQueue
{
    use Queueable, SchoolAware;

    public int $tries = 1;

    public function __construct(public int $messageId, int $schoolId)
    {
        $this->schoolId = $schoolId;
    }

    public function handle(CurrentSchool $currentSchool): void
    {
        $message = MessageLog::query()->find($this->messageId);

        if ($message === null || $message->status !== MessageStatus::Queued) {
            return;
        }

        if (! $this->stillTrue($message)) {
            $message->update(['status' => MessageStatus::Cancelled, 'error' => 'No longer true when it was due to go out.']);

            return;
        }

        $school = $currentSchool->getOrFail();

        try {
            if ($message->channel === MessageChannel::Email) {
                if (ReconcileMessageLog::mailGoesNowhere()) {
                    $message->update(['status' => MessageStatus::Failed, 'error' => ReconcileMessageLog::NOT_SENT]);

                    return;
                }

                Notification::route('mail', [$message->recipient => $message->recipient_name])->notifyNow(new ParentMessageMail(
                    schoolName: $school->name,
                    schoolEmail: $school->email,
                    subject: (string) $message->subject,
                    parentName: $message->recipient_name,
                    paragraphs: $message->paragraphs(),
                    actionText: $message->action_text,
                    actionUrl: $message->action_url,
                ));
                $message->update(['status' => MessageStatus::Sent, 'sent_at' => now()]);

                return;
            }

            $gateway = Sms::gateway();

            if ($gateway === null) {
                $message->update(['status' => MessageStatus::Failed, 'error' => 'SMS is not set up on the platform.']);

                return;
            }

            $result = $gateway->send($message->recipient, $message->body);
            $message->update($result->sent
                ? ['status' => MessageStatus::Sent, 'sent_at' => now(), 'provider_reference' => $result->reference]
                : ['status' => MessageStatus::Failed, 'error' => $result->error]);
        } catch (Throwable $exception) {
            $message->update(['status' => MessageStatus::Failed, 'error' => Str::limit($exception->getMessage(), 480)]);
        }
    }

    /**
     * An absence alert waits a few minutes so a register marked in error can be fixed;
     * if the child is no longer absent, it is not sent.
     */
    private function stillTrue(MessageLog $message): bool
    {
        if ($message->kind !== MessageKind::AbsenceAlert || $message->related_type !== (new AttendanceRecord)->getMorphClass()) {
            return true;
        }

        return AttendanceRecord::query()->find($message->related_id)?->status === AttendanceStatus::Absent;
    }
}
