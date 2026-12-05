<?php

namespace App\Support\Chat;

use App\Enums\StaffStatus;
use App\Models\ChatAttachment;
use App\Models\ChatConversation;
use App\Models\ChatMember;
use App\Models\ChatMention;
use App\Models\ChatMessage;
use App\Models\ChatReaction;
use App\Models\Staff;
use App\Models\User;
use App\Support\Files\StoredFiles;
use App\Support\Realtime\Live;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type RailItem array{ulid: string, title: string, private: bool, url: string, unread: int, active: bool, last: string|null, initials: string}
 *
 * Staff chat for the school in context: who can chat, the conversations someone can see,
 * posting (with files and @mentions), unread counts, and messages shaped for the page.
 */
final class Chat
{
    /** Reactions offered under every message. */
    public const EMOJIS = ['👍', '❤️', '😂', '🎉', '🙏', '👀'];

    /** @var array<int, string>|null */
    private ?array $people = null;

    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * Staff who can chat, by user id: their display names (for @mentions and new messages).
     *
     * @return array<int, string>
     */
    public function people(): array
    {
        return $this->people ??= User::query()
            ->whereIn('id', Staff::query()->where('status', StaffStatus::Active)->whereNotNull('user_id')->select('user_id'))
            ->permission('chat.use')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * #general: every member of staff is in it. Made the first time anyone opens chat.
     */
    public function general(User $user): ChatConversation
    {
        $general = ChatConversation::query()->where('is_default', true)->first() ?? ChatConversation::query()->create([
            'kind' => ChatConversation::CHANNEL,
            'name' => 'general',
            'topic' => 'Everyone on the staff',
            'is_default' => true,
            'created_by' => $user->id,
        ]);

        $this->join($general, $user);

        return $general;
    }

    public function join(ChatConversation $conversation, User $user, string $role = 'member'): void
    {
        ChatMember::query()->firstOrCreate(
            ['chat_conversation_id' => $conversation->id, 'user_id' => $user->id],
            ['role' => $role, 'last_read_message_id' => (int) $conversation->messages()->max('id')],
        );
    }

    public function isMember(ChatConversation $conversation, User $user): bool
    {
        return ChatMember::query()->where('chat_conversation_id', $conversation->id)->where('user_id', $user->id)->exists();
    }

    /**
     * Public channels are open to all staff; private channels and direct messages to their members.
     */
    public function canSee(ChatConversation $conversation, User $user): bool
    {
        return (! $conversation->isDirect() && ! $conversation->is_private) || $this->isMember($conversation, $user);
    }

    /**
     * The direct message between these people (made if new).
     *
     * @param  list<int>  $userIds  everyone in it, including the person opening it
     */
    public function direct(array $userIds, User $by): ChatConversation
    {
        $key = ChatConversation::directKey($userIds);

        return DB::transaction(function () use ($key, $userIds, $by): ChatConversation {
            $conversation = ChatConversation::query()->firstOrCreate(['direct_key' => $key], ['kind' => ChatConversation::DIRECT, 'created_by' => $by->id]);

            foreach (array_unique($userIds) as $id) {
                ChatMember::query()->firstOrCreate(['chat_conversation_id' => $conversation->id, 'user_id' => $id], ['last_read_message_id' => 0]);
            }

            return $conversation;
        });
    }

    /**
     * Post a message (or a reply in a thread), with files and @mentions.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function post(ChatConversation $conversation, User $user, string $body, ?ChatMessage $parent = null, array $files = []): ChatMessage
    {
        $school = $this->currentSchool->getOrFail();

        $message = DB::transaction(function () use ($conversation, $user, $body, $parent, $files, $school): ChatMessage {
            $message = $conversation->messages()->create([
                'user_id' => $user->id,
                'parent_id' => $parent?->id,
                'body' => trim($body),
            ]);

            foreach (StoredFiles::store($files, "schools/{$school->id}/chat/{$conversation->id}") as $file) {
                $message->attachments()->create($file);
            }

            $mentioned = array_diff(MessageFormatter::mentions($body, $this->people()), [$user->id]);

            foreach ($mentioned as $id) {
                ChatMention::query()->create(['chat_message_id' => $message->id, 'user_id' => $id]);
            }

            if ($parent !== null) {
                $parent->update(['reply_count' => $parent->reply_count + 1, 'last_reply_at' => now()]);
            }

            $conversation->update(['last_message_at' => now()]);
            ChatMember::query()->where('chat_conversation_id', $conversation->id)->where('user_id', $user->id)->update(['last_read_message_id' => $message->id]);

            return $message;
        });

        $this->changed($conversation);

        return $message;
    }

    /**
     * Tell everyone who can see the conversation that it changed, so open chat pages fetch
     * it now (over Reverb, when it runs). Public channels go to all staff, for unread counts.
     */
    public function changed(ChatConversation $conversation): void
    {
        $ids = (! $conversation->isDirect() && ! $conversation->is_private)
            ? array_keys($this->people())
            : ChatMember::query()->where('chat_conversation_id', $conversation->id)->pluck('user_id')->all();

        Live::ping('chat', $ids, ['school' => $this->currentSchool->getOrFail()->id, 'conversation' => $conversation->ulid]);
    }

    public function toggleReaction(ChatMessage $message, User $user, string $emoji): void
    {
        $existing = ChatReaction::query()->where('chat_message_id', $message->id)->where('user_id', $user->id)->where('emoji', $emoji)->first();

        $existing ? $existing->delete() : ChatReaction::query()->create(['chat_message_id' => $message->id, 'user_id' => $user->id, 'emoji' => $emoji]);

        // So the change shows on everyone's next check for updates.
        $message->touch();
        $this->changed($message->conversation);
    }

    public function markRead(ChatConversation $conversation, User $user): void
    {
        $last = (int) $conversation->messages()->max('id');

        ChatMember::query()->where('chat_conversation_id', $conversation->id)->where('user_id', $user->id)->where('last_read_message_id', '<', $last)->update(['last_read_message_id' => $last]);
        ChatMention::query()->where('user_id', $user->id)->whereNull('read_at')
            ->whereIn('chat_message_id', $conversation->messages()->withTrashed()->select('id'))
            ->update(['read_at' => now()]);
    }

    /**
     * Unread messages from others, by conversation id.
     *
     * @return array<int, int>
     */
    public function unread(User $user): array
    {
        return ChatMessage::query()
            ->join('chat_members', fn ($join) => $join->on('chat_members.chat_conversation_id', '=', 'chat_messages.chat_conversation_id')->where('chat_members.user_id', $user->id))
            ->whereColumn('chat_messages.id', '>', 'chat_members.last_read_message_id')
            ->whereNull('chat_messages.parent_id')
            ->where(fn ($query) => $query->whereNull('chat_messages.user_id')->orWhere('chat_messages.user_id', '!=', $user->id))
            ->selectRaw('chat_messages.chat_conversation_id as conversation_id, count(*) as total')
            ->groupBy('chat_messages.chat_conversation_id')
            ->pluck('total', 'conversation_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Channels and direct messages for the side rail, with unread counts.
     *
     * @return array{channels: Collection<int, RailItem>, directs: Collection<int, RailItem>, browse: Collection<int, RailItem>, mentions: int}
     */
    public function rail(User $user, ?ChatConversation $current = null): array
    {
        $memberOf = ChatMember::query()->where('user_id', $user->id)->pluck('chat_conversation_id')->flip();
        $unread = $this->unread($user);

        $conversations = ChatConversation::query()
            ->with('users:id,name')
            ->whereNull('archived_at')
            ->where(fn ($query) => $query->whereIn('id', $memberOf->keys())->orWhere(fn ($query) => $query->where('kind', ChatConversation::CHANNEL)->where('is_private', false)))
            ->orderByDesc('is_default')
            ->get();

        $item = fn (ChatConversation $conversation): array => [
            'ulid' => $conversation->ulid,
            'title' => $conversation->title($user),
            'private' => $conversation->is_private,
            'url' => route('school.chat.show', $conversation),
            'unread' => $unread[$conversation->id] ?? 0,
            'active' => $current?->is($conversation) ?? false,
            'last' => $conversation->last_message_at?->toIso8601String(),
            'initials' => $conversation->isDirect() ? collect(explode(' ', $conversation->title($user)))->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->join('') : '#',
        ];

        return [
            'channels' => $conversations->filter(fn ($conversation) => ! $conversation->isDirect() && $memberOf->has($conversation->id))->sortBy([['is_default', 'desc'], ['name', 'asc']])->map($item)->values(),
            'directs' => $conversations->filter(fn ($conversation) => $conversation->isDirect())->sortByDesc('last_message_at')->map($item)->values(),
            'browse' => $conversations->filter(fn ($conversation) => ! $conversation->isDirect() && ! $memberOf->has($conversation->id))->map($item)->values(),
            'mentions' => ChatMention::query()->where('user_id', $user->id)->whereNull('read_at')->count(),
        ];
    }

    /**
     * Total unread for the sidebar badge.
     */
    public function unreadTotal(User $user): int
    {
        return array_sum($this->unread($user));
    }

    /**
     * A message as the chat page shows it.
     *
     * @return array<string, mixed>
     */
    public function present(ChatMessage $message, User $viewer, bool $canModerate = false): array
    {
        $message->loadMissing(['user', 'attachments', 'reactions']);
        $deleted = $message->trashed();
        $reactions = $message->reactions;

        return [
            'id' => $message->id,
            'ulid' => $message->ulid,
            'parent' => $message->parent_id,
            'user' => ['id' => $message->user_id, 'name' => $message->user->name ?? 'Former staff', 'initials' => $message->user?->initials() ?? '?'],
            'mine' => $message->user_id === $viewer->id,
            'html' => $deleted ? '' : MessageFormatter::html($message->body, array_values($this->people())),
            'body' => $deleted ? '' : $message->body,
            'deleted' => $deleted,
            'edited' => $message->edited_at !== null,
            'at' => $message->created_at->toIso8601String(),
            'time' => $message->created_at->format('g:ia'),
            'day' => $message->created_at->isToday() ? 'Today' : ($message->created_at->isYesterday() ? 'Yesterday' : $message->created_at->format('l j F')),
            'replies' => $message->reply_count,
            'canEdit' => ! $deleted && $message->user_id === $viewer->id,
            'canDelete' => ! $deleted && ($message->user_id === $viewer->id || $canModerate),
            'reactions' => $deleted ? [] : $reactions->groupBy('emoji')->map(fn (Collection $group, string $emoji) => [
                'emoji' => $emoji,
                'count' => $group->count(),
                'mine' => $group->contains('user_id', $viewer->id),
            ])->values()->all(),
            'files' => $deleted ? [] : $message->attachments->map(fn (ChatAttachment $file) => [
                'name' => $file->name,
                'url' => route('school.chat.files', $file),
                'image' => $file->isImage(),
                'size' => $file->size,
            ])->values()->all(),
        ];
    }
}
