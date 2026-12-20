<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One email or SMS to a parent: queued when the school does something (records a payment,
 * publishes results, marks a child absent), then sent by the queue.
 *
 * @property MessageKind $kind
 * @property MessageChannel $channel
 * @property MessageStatus $status
 * @property Carbon|null $sent_at
 */
#[Fillable([
    'kind', 'channel', 'student_id', 'guardian_id', 'recipient', 'recipient_name', 'subject', 'body', 'action_text', 'action_url',
    'related_type', 'related_id', 'status', 'error', 'provider_reference', 'units', 'sent_by', 'sent_at',
])]
class MessageLog extends Model
{
    use BelongsToSchool;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MessageKind::class,
            'channel' => MessageChannel::class,
            'status' => MessageStatus::class,
            'units' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Why it was not sent, in words a school can act on. The provider's own message stays in
     * `error` for support; schools never see it.
     */
    public function plainError(): ?string
    {
        if (blank($this->error)) {
            return null;
        }

        $error = Str::lower((string) $this->error);

        return match (true) {
            // Ta'aleem's own reasons are already plain.
            in_array($this->error, ['No longer true when it was due to go out.', 'SMS is not set up on the platform.', 'Email is not set up on this server, so the message was not sent.'], true) => (string) $this->error,
            $this->channel === MessageChannel::Sms && Str::contains($error, ['insufficient', 'balance', 'credit']) => 'The SMS account is out of credit. Ta’aleem support needs to top it up.',
            Str::contains($error, ['does not exist', 'user unknown', 'no such user', 'mailbox unavailable', '550']) => 'This email address does not exist. Check it on the parent’s record.',
            Str::contains($error, ['invalid', 'not a valid']) && Str::contains($error, ['number', 'phone', 'msisdn', 'recipient']) => 'This phone number is not valid. Check it on the parent’s record.',
            Str::contains($error, ['dnd', 'do not disturb', 'blacklist']) => 'This number blocks promotional texts (DND). Ask the parent to use email or WhatsApp.',
            $this->channel === MessageChannel::Email => 'The email could not be sent. Try again later, or contact Ta’aleem support if it keeps happening.',
            default => 'The text could not be sent. Try again later, or contact Ta’aleem support if it keeps happening.',
        };
    }

    /**
     * The email's paragraphs (they are stored one blank line apart).
     *
     * @return list<string>
     */
    public function paragraphs(): array
    {
        return array_values(array_filter(preg_split('/\R{2,}/', $this->body) ?: []));
    }
}
