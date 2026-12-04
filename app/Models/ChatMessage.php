<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One chat message, or a reply in a message's thread (parent_id).
 *
 * @property Carbon|null $edited_at
 * @property Carbon|null $last_reply_at
 */
#[Fillable(['chat_conversation_id', 'user_id', 'parent_id', 'body', 'edited_at', 'reply_count', 'last_reply_at'])]
class ChatMessage extends Model
{
    use BelongsToSchool, HasUlids, SoftDeletes;

    /** Longest message, in characters. */
    public const MAX_LENGTH = 4000;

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
            'edited_at' => 'datetime',
            'last_reply_at' => 'datetime',
            'reply_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ChatConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'chat_conversation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<ChatMessage, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<ChatAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(ChatAttachment::class);
    }

    /**
     * @return HasMany<ChatReaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(ChatReaction::class);
    }
}
