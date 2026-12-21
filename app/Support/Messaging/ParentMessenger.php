<?php

namespace App\Support\Messaging;

use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Jobs\DeliverMessage;
use App\Models\Guardian;
use App\Models\MessageLog;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\User;
use App\Support\Messaging\Sms\Sms;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Sends a student's parent a message by email and, where the school has turned it on, SMS.
 * Each message is logged, then delivered by the queue. Automatic messages (receipts, results,
 * absence alerts) follow the school's message settings; a message about the same thing
 * (the same payment, the same day's register) is only sent once per channel.
 */
final class ParentMessenger
{
    /** While true (seeding demo data), nothing is queued. */
    private static bool $muted = false;

    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function muted(callable $callback): mixed
    {
        $before = self::$muted;
        self::$muted = true;

        try {
            return $callback();
        } finally {
            self::$muted = $before;
        }
    }

    public static function isMuted(): bool
    {
        return self::$muted;
    }

    /**
     * Whether the school sends this kind of message automatically.
     */
    public static function wants(MessageKind $kind): bool
    {
        $setting = $kind->setting();

        return $setting === null || (bool) SchoolSetting::valueFor($setting);
    }

    /**
     * The channels the school sends automatic messages on.
     *
     * @return list<MessageChannel>
     */
    public static function channels(): array
    {
        return array_values(array_filter([
            (bool) SchoolSetting::valueFor('notify_email') ? MessageChannel::Email : null,
            (bool) SchoolSetting::valueFor('notify_sms') && Sms::configured() ? MessageChannel::Sms : null,
        ]));
    }

    /**
     * Queue the message to the student's parent. Returns how many messages were queued.
     *
     * @param  list<MessageChannel>|null  $channels  null: the school's own choice (for automatic messages)
     * @param  bool  $once  skip it if a message about $related already went out on that channel
     */
    public function send(Student $student, MessageKind $kind, ParentMessage $message, ?Model $related = null, ?User $by = null, ?array $channels = null, int $delayMinutes = 0, bool $once = true): int
    {
        if (self::$muted || ($channels === null && ! self::wants($kind))) {
            return 0;
        }

        $guardians = $this->guardians($student);
        $queued = 0;

        foreach ($channels ?? self::channels() as $channel) {
            $guardian = $channel === MessageChannel::Email
                ? $guardians->first(fn (Guardian $guardian) => filled($guardian->email))
                : $guardians->first(fn (Guardian $guardian) => Sms::number($guardian->phone) !== null);

            if ($guardian === null || ($once && $related !== null && $this->alreadySent($kind, $channel, $related))) {
                continue;
            }

            $log = MessageLog::query()->create([
                'kind' => $kind,
                'channel' => $channel,
                'student_id' => $student->id,
                'guardian_id' => $guardian->id,
                'recipient' => $channel === MessageChannel::Email ? (string) $guardian->email : (string) Sms::number($guardian->phone),
                'recipient_name' => $guardian->fullName(),
                'subject' => $channel === MessageChannel::Email ? $message->subject : null,
                'body' => $channel === MessageChannel::Email ? implode("\n\n", $message->paragraphs) : $message->sms,
                'action_text' => $channel === MessageChannel::Email ? $message->actionText : null,
                'action_url' => $channel === MessageChannel::Email ? $message->actionUrl : null,
                'related_type' => $related?->getMorphClass(),
                'related_id' => $related?->getKey(),
                'status' => MessageStatus::Queued,
                'units' => $channel === MessageChannel::Sms ? Sms::pages($message->sms) : null,
                'sent_by' => $by?->id,
            ]);

            $job = new DeliverMessage($log->id, $this->currentSchool->getOrFail()->id);
            dispatch($delayMinutes > 0 ? $job->delay(now()->addMinutes($delayMinutes)) : $job);
            $queued++;
        }

        return $queued;
    }

    /**
     * Primary guardian first.
     *
     * @return Collection<int, Guardian>
     */
    private function guardians(Student $student): Collection
    {
        return $student->guardians()->orderByDesc('guardian_student.is_primary')->orderBy('guardians.id')->get();
    }

    private function alreadySent(MessageKind $kind, MessageChannel $channel, Model $related): bool
    {
        return MessageLog::query()
            ->where('kind', $kind)
            ->where('channel', $channel)
            ->where('related_type', $related->getMorphClass())
            ->where('related_id', $related->getKey())
            ->whereIn('status', [MessageStatus::Queued, MessageStatus::Sent])
            ->exists();
    }
}
