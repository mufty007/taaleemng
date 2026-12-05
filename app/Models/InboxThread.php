<?php

namespace App\Models;

use App\Enums\InboxTopic;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A parent's conversation with the school about one question.
 *
 * @property InboxTopic $topic
 * @property Carbon|null $last_message_at
 * @property Carbon|null $family_read_at
 * @property Carbon|null $closed_at
 */
#[Fillable(['guardian_id', 'user_id', 'student_id', 'topic', 'subject', 'last_message_at', 'last_from_school', 'family_read_at', 'closed_at', 'closed_by'])]
class InboxThread extends Model
{
    use BelongsToSchool, HasUlids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'topic' => InboxTopic::class,
            'last_message_at' => 'datetime',
            'last_from_school' => 'boolean',
            'family_read_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Guardian, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return HasMany<InboxMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(InboxMessage::class);
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /**
     * The parent has a reply from the school they haven't opened.
     */
    public function unreadByFamily(): bool
    {
        return $this->last_from_school && ($this->family_read_at === null || $this->family_read_at->lt($this->last_message_at));
    }

    /**
     * The family wrote last and the thread is still open: the school owes a reply.
     */
    public function awaitingSchool(): bool
    {
        return ! $this->last_from_school && ! $this->isClosed();
    }
}
