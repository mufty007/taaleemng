<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A chat channel (#general, #exams) or a direct message between a few staff. A direct
 * message's direct_key is its members' user ids, sorted, so there is only ever one per group.
 *
 * @property Carbon|null $last_message_at
 * @property Carbon|null $archived_at
 */
#[Fillable(['kind', 'name', 'topic', 'is_private', 'is_default', 'direct_key', 'created_by', 'archived_at', 'last_message_at'])]
class ChatConversation extends Model
{
    use BelongsToSchool, HasUlids;

    public const CHANNEL = 'channel';

    public const DIRECT = 'direct';

    /** Most people in one direct message. */
    public const MAX_DIRECT = 8;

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
            'is_private' => 'boolean',
            'is_default' => 'boolean',
            'archived_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ChatMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(ChatMember::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_members')->withPivot(['role', 'last_read_message_id']);
    }

    /**
     * @return HasMany<ChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function isDirect(): bool
    {
        return $this->kind === self::DIRECT;
    }

    /**
     * "#exams", or the other people's names in a direct message.
     */
    public function title(?User $viewer = null): string
    {
        if (! $this->isDirect()) {
            return '#'.$this->name;
        }

        $others = $this->users->reject(fn (User $user) => $user->id === $viewer?->id)->pluck('name');

        return $others->isEmpty() ? ($viewer->name ?? 'Notes to self').' (you)' : $others->join(', ');
    }

    /**
     * @param  list<int>  $userIds
     */
    public static function directKey(array $userIds): string
    {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        sort($ids);

        return 'dm:'.implode('-', $ids);
    }
}
