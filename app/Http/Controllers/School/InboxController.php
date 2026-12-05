<?php

namespace App\Http\Controllers\School;

use App\Enums\InboxTopic;
use App\Http\Controllers\Controller;
use App\Models\InboxMessage;
use App\Models\InboxThread;
use App\Support\Inbox\Inbox;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Parent messages, staff side: what families have written to the school, and the replies.
 * Each member of staff sees the messages that are theirs to answer (see Inbox).
 */
class InboxController extends Controller
{
    public const FILTERS = ['waiting' => 'Waiting for a reply', 'open' => 'Open', 'closed' => 'Closed', 'all' => 'All'];

    public function __construct(private Inbox $inbox) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filter = array_key_exists((string) $request->query('show'), self::FILTERS) ? (string) $request->query('show') : 'waiting';
        $topic = InboxTopic::tryFrom((string) $request->query('topic'));

        $threads = $this->inbox->visibleTo($user)
            ->with(['guardian', 'student.currentEnrolment.classArm.level', 'messages' => fn ($query) => $query->latest('id')->limit(1)])
            ->when($filter === 'waiting', fn (Builder $query) => $query->whereNull('closed_at')->where('last_from_school', false))
            ->when($filter === 'open', fn (Builder $query) => $query->whereNull('closed_at'))
            ->when($filter === 'closed', fn (Builder $query) => $query->whereNotNull('closed_at'))
            ->when($topic, fn (Builder $query) => $query->where('topic', $topic))
            ->latest('last_message_at')
            ->paginate(30)
            ->withQueryString();

        return view('school.inbox.index', [
            'threads' => $threads,
            'filter' => $filter,
            'filters' => self::FILTERS,
            'topic' => $topic,
            'topics' => InboxTopic::options(),
            'waiting' => $this->inbox->awaiting($user),
            'seesAll' => $user->can('inbox.manage'),
        ]);
    }

    public function show(Request $request, InboxThread $thread): View
    {
        abort_unless($this->inbox->canSee($thread, $request->user()), 404);

        $thread->load(['guardian.students.currentEnrolment.classArm.level', 'student.currentEnrolment.classArm.level']);

        return view('school.inbox.show', [
            'thread' => $thread,
            'messages' => $this->messages($thread),
        ]);
    }

    /**
     * The conversation, re-drawn when it changes (live update or the page's check).
     */
    public function feed(Request $request, InboxThread $thread): View
    {
        abort_unless($this->inbox->canSee($thread, $request->user()), 404);

        return view('inbox._messages', ['messages' => $this->messages($thread), 'viewerIsSchool' => true]);
    }

    public function reply(Request $request, InboxThread $thread): RedirectResponse
    {
        abort_unless($this->inbox->canSee($thread, $request->user()), 404);

        $data = $request->validateWithBag('reply', [
            'body' => ['required', 'string', 'max:'.InboxMessage::MAX_LENGTH],
            'close' => ['boolean'],
        ], ['body.required' => 'Write your reply.']);

        $this->inbox->post($thread, $request->user(), $data['body'], fromSchool: true);

        if ($data['close'] ?? false) {
            $thread->update(['closed_at' => now(), 'closed_by' => $request->user()->id]);
        }

        activity('people')->performedOn($thread)->log("replied to {$thread->guardian->fullName()}’s message “{$thread->subject}”");

        return to_route('school.inbox.show', $thread)->with('status', 'Reply sent.'.(filled($thread->guardian->email) ? ' The parent gets it by email too.' : ''));
    }

    /**
     * Close a conversation that needs nothing more, or open it again.
     */
    public function close(Request $request, InboxThread $thread): RedirectResponse
    {
        abort_unless($this->inbox->canSee($thread, $request->user()), 404);

        $thread->update($thread->isClosed() ? ['closed_at' => null, 'closed_by' => null] : ['closed_at' => now(), 'closed_by' => $request->user()->id]);
        $this->inbox->ping($thread);

        return back()->with('status', $thread->isClosed() ? 'Conversation closed. It opens again if the parent writes.' : 'Conversation reopened.');
    }

    /**
     * @return Collection<int, InboxMessage>
     */
    private function messages(InboxThread $thread): Collection
    {
        return $thread->messages()->with('user')->orderBy('id')->get();
    }
}
