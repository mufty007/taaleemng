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
     * The email's paragraphs (they are stored one blank line apart).
     *
     * @return list<string>
     */
    public function paragraphs(): array
    {
        return array_values(array_filter(preg_split('/\R{2,}/', $this->body) ?: []));
    }
}
