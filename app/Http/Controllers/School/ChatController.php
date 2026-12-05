<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\ChatAttachment;
use App\Models\ChatConversation;
use App\Models\ChatMember;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\Chat\Chat;
use App\Support\Files\StoredFiles;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff chat: channels and direct messages, threads, files, reactions, @mentions and
 * search. The page checks for new messages every few seconds.
 */
class ChatController extends Controller
{
    /** Messages per page when scrolling back. */
    private const PAGE = 40;

    public function __construct(private Chat $chat) {}

    public function index(Request $request): RedirectResponse
    {
        $general = $this->chat->general($request->user());
        $last = ChatConversation::query()
            ->whereIn('id', ChatMember::query()->where('user_id', $request->user()->id)->select('chat_conversation_id'))
            ->whereNull('archived_at')
            ->latest('last_message_at')
            ->first();

        return to_route('school.chat.show', $last ?? $general);
    }

    public function show(Request $request, ChatConversation $conversation): View
    {
        $user = $request->user();
        $this->chat->general($user);
        abort_unless($this->chat->canSee($conversation, $user), 404);

        $conversation->load('users:id,name');
        $isMember = $this->chat->isMember($conversation, $user);
        $messages = $this->page($conversation);

        if ($isMember) {
            $this->chat->markRead($conversation, $user);
        }

        return view('school.chat.show', [
            'conversation' => $conversation,
            'title' => $conversation->title($user),
            'isMember' => $isMember,
            'rail' => $this->chat->rail($user, $conversation),
            'messages' => $messages->map(fn (ChatMessage $message) => $this->chat->present($message, $user, $user->can('chat.manage')))->values(),
            'hasOlder' => $messages->count() === self::PAGE,
            'people' => collect($this->chat->people())->except([$user->id])->map(fn (string $name, int $id) => ['id' => $id, 'name' => $name])->values(),
            'members' => $conversation->users->sortBy('name')->values(),
            'emojis' => Chat::EMOJIS,
        ]);
    }

    /**
     * Older messages (scrolling up), or what is new and what changed since the last check.
     */
    public function messages(Request $request, ChatConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->chat->canSee($conversation, $user), 404);
        $moderate = $user->can('chat.manage');

        if ($request->filled('before')) {
            $older = $this->page($conversation, before: $request->integer('before'));

            return response()->json([
                'messages' => $older->map(fn (ChatMessage $message) => $this->chat->present($message, $user, $moderate))->values(),
                'hasOlder' => $older->count() === self::PAGE,
            ]);
        }

        $since = $request->date('since') ?? now()->subMinute();
        $after = $request->integer('after');

        $changed = ChatMessage::withTrashed()
            ->with(['user', 'attachments', 'reactions'])
            ->where('chat_conversation_id', $conversation->id)
            ->whereNull('parent_id')
            ->where(fn (Builder $query) => $query->where('id', '>', $after)->orWhere('updated_at', '>=', $since)->orWhere('deleted_at', '>=', $since))
            ->orderBy('id')
            ->limit(200)
            ->get();

        if ($changed->isNotEmpty() && $this->chat->isMember($conversation, $user)) {
            $this->chat->markRead($conversation, $user);
        }

        return response()->json([
            'now' => now()->toIso8601String(),
            'messages' => $changed->map(fn (ChatMessage $message) => $this->chat->present($message, $user, $moderate))->values(),
            'rail' => $this->chat->rail($user, $conversation),
        ]);
    }

    public function store(Request $request, ChatConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->chat->isMember($conversation, $user), 403, 'Join the channel to post in it.');

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:'.ChatMessage::MAX_LENGTH, 'required_without:files'],
            'parent' => ['nullable', 'string'],
            ...StoredFiles::rules('files'),
        ], ['body.required_without' => 'Write a message or attach a file.']);

        $parent = filled($data['parent'] ?? null)
            ? ChatMessage::query()->where('chat_conversation_id', $conversation->id)->whereNull('parent_id')->where('ulid', $data['parent'])->firstOrFail()
            : null;

        $message = $this->chat->post($conversation, $user, (string) ($data['body'] ?? ''), $parent, $request->file('files', []));

        return response()->json(['message' => $this->chat->present($message->load(['user', 'attachments', 'reactions']), $user, $user->can('chat.manage'))], 201);
    }

    public function update(Request $request, ChatMessage $message): JsonResponse
    {
        abort_unless($message->user_id === $request->user()->id, 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:'.ChatMessage::MAX_LENGTH]]);

        $message->update(['body' => trim($data['body']), 'edited_at' => now()]);
        $this->chat->changed($message->conversation);

        return response()->json(['message' => $this->chat->present($message, $request->user(), $request->user()->can('chat.manage'))]);
    }

    public function destroy(Request $request, ChatMessage $message): JsonResponse
    {
        $user = $request->user();
        abort_unless($message->user_id === $user->id || ($user->can('chat.manage') && $this->chat->canSee($message->conversation, $user)), 403);

        $message->delete();

        if ($message->parent_id) {
            ChatMessage::query()->whereKey($message->parent_id)->where('reply_count', '>', 0)->decrement('reply_count');
        }

        $this->chat->changed($message->conversation);

        return response()->json(['message' => $this->chat->present($message, $user, $user->can('chat.manage'))]);
    }

    public function react(Request $request, ChatMessage $message): JsonResponse
    {
        abort_unless($this->chat->isMember($message->conversation, $request->user()), 403);
        $data = $request->validate(['emoji' => ['required', Rule::in(Chat::EMOJIS)]]);

        $this->chat->toggleReaction($message, $request->user(), $data['emoji']);

        return response()->json(['message' => $this->chat->present($message->fresh(['user', 'attachments', 'reactions']), $request->user(), $request->user()->can('chat.manage'))]);
    }

    /**
     * A message and its replies, for the thread panel.
     */
    public function thread(Request $request, ChatMessage $message): JsonResponse
    {
        $user = $request->user();
        abort_unless($message->parent_id === null && $this->chat->canSee($message->conversation, $user), 404);
        $moderate = $user->can('chat.manage');

        $replies = ChatMessage::withTrashed()->with(['user', 'attachments', 'reactions'])->where('parent_id', $message->id)->orderBy('id')->get();

        return response()->json([
            'parent' => $this->chat->present($message->load(['user', 'attachments', 'reactions']), $user, $moderate),
            'replies' => $replies->map(fn (ChatMessage $reply) => $this->chat->present($reply, $user, $moderate))->values(),
        ]);
    }

    public function storeChannel(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validateWithBag('channel', [
            'name' => ['required', 'string', 'max:40', 'regex:/^[\pL\pN][\pL\pN\s_-]*$/u'],
            'topic' => ['nullable', 'string', 'max:200'],
            'is_private' => ['boolean'],
            'members' => ['nullable', 'array', 'max:200'],
            'members.*' => ['integer', Rule::in(array_keys($this->chat->people()))],
        ], ['name.regex' => 'Use letters, numbers, spaces and dashes.']);

        $name = Str::of($data['name'])->lower()->replaceMatches('/\s+/', '-')->toString();

        if (ChatConversation::query()->where('kind', ChatConversation::CHANNEL)->where('name', $name)->exists()) {
            return back()->withErrors(['name' => "There is already a #{$name} channel."], 'channel')->withInput();
        }

        $channel = ChatConversation::query()->create([
            'kind' => ChatConversation::CHANNEL,
            'name' => $name,
            'topic' => $data['topic'] ?? null,
            'is_private' => (bool) ($data['is_private'] ?? false),
            'created_by' => $user->id,
        ]);

        $this->chat->join($channel, $user, 'owner');

        foreach ($data['members'] ?? [] as $id) {
            $this->chat->join($channel, User::query()->findOrFail($id));
        }

        return to_route('school.chat.show', $channel)->with('status', "#{$name} is ready.");
    }

    public function join(Request $request, ChatConversation $conversation): RedirectResponse
    {
        abort_unless(! $conversation->isDirect() && ! $conversation->is_private, 404);
        $this->chat->join($conversation, $request->user());

        return to_route('school.chat.show', $conversation);
    }

    public function leave(Request $request, ChatConversation $conversation): RedirectResponse
    {
        abort_if($conversation->is_default || $conversation->isDirect(), 409, 'You can’t leave this conversation.');
        ChatMember::query()->where('chat_conversation_id', $conversation->id)->where('user_id', $request->user()->id)->delete();

        return to_route('school.chat.index')->with('status', "You left {$conversation->title()}.");
    }

    /**
     * Open (or start) a direct message with one or more colleagues.
     */
    public function direct(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('direct', [
            'users' => ['required', 'array', 'min:1', 'max:'.(ChatConversation::MAX_DIRECT - 1)],
            'users.*' => ['integer', Rule::in(array_keys($this->chat->people()))],
        ], ['users.required' => 'Choose who to message.', 'users.max' => 'A direct message is for up to '.ChatConversation::MAX_DIRECT.' people. Make a private channel instead.']);

        return to_route('school.chat.show', $this->chat->direct([...$data['users'], $request->user()->id], $request->user()));
    }

    public function read(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->chat->markRead($conversation, $request->user());

        return response()->json(['read' => true]);
    }

    /**
     * Search messages in the conversations the user can see.
     */
    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = trim((string) $request->query('q'));

        if (mb_strlen($query) < 2) {
            return response()->json(['results' => []]);
        }

        $visible = ChatConversation::query()
            ->with('users:id,name')
            ->where(fn (Builder $builder) => $builder
                ->whereIn('id', ChatMember::query()->where('user_id', $user->id)->select('chat_conversation_id'))
                ->orWhere(fn (Builder $builder) => $builder->where('kind', ChatConversation::CHANNEL)->where('is_private', false)))
            ->get()
            ->keyBy('id');

        $results = ChatMessage::query()
            ->with('user')
            ->whereIn('chat_conversation_id', $visible->keys())
            ->where('body', 'like', '%'.addcslashes($query, '%_\\').'%')
            ->latest('id')
            ->limit(30)
            ->get();

        return response()->json(['results' => $results->map(fn (ChatMessage $message) => [
            'conversation' => $visible[$message->chat_conversation_id]->title($user),
            'url' => route('school.chat.show', $visible[$message->chat_conversation_id]).'#m-'.$message->ulid,
            'user' => $message->user->name ?? 'Former staff',
            'excerpt' => Str::limit($message->body, 160),
            'when' => $message->created_at->diffForHumans(),
        ])->values()]);
    }

    public function file(Request $request, ChatAttachment $attachment): StreamedResponse
    {
        abort_unless($this->chat->canSee($attachment->message->conversation, $request->user()), 404);

        return StoredFiles::respond(['path' => $attachment->path, 'name' => $attachment->name, 'mime' => $attachment->mime]);
    }

    /**
     * The newest page of a conversation's top-level messages, oldest first.
     *
     * @return Collection<int, ChatMessage>
     */
    private function page(ChatConversation $conversation, ?int $before = null): Collection
    {
        return ChatMessage::withTrashed()
            ->with(['user', 'attachments', 'reactions'])
            ->where('chat_conversation_id', $conversation->id)
            ->whereNull('parent_id')
            ->when($before, fn (Builder $query) => $query->where('id', '<', $before))
            ->latest('id')
            ->limit(self::PAGE)
            ->get()
            ->reverse()
            ->values();
    }
}
