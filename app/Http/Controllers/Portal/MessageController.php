<?php

namespace App\Http\Controllers\Portal;

use App\Enums\InboxTopic;
use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\InboxMessage;
use App\Models\InboxThread;
use App\Support\Inbox\Inbox;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Messages, parent side: write to the school about a child (or anything else), and read
 * the school's replies. The right person at the school sees it (see Inbox).
 */
class MessageController extends Controller
{
    public function __construct(private Inbox $inbox) {}

    public function index(Request $request): View
    {
        $guardian = $this->guardian($request);

        return view('portal.messages.index', [
            'threads' => InboxThread::query()->with(['student', 'messages' => fn ($query) => $query->latest('id')->limit(1)])
                ->where('guardian_id', $guardian->id)->latest('last_message_at')->get(),
            'children' => $guardian->students()->orderBy('first_name')->get(),
            'topics' => InboxTopic::options(),
            'preselected' => (string) $request->query('child'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $guardian = $this->guardian($request);
        $children = $guardian->students()->pluck('students.id', 'students.ulid');

        $data = $request->validateWithBag('message', [
            'topic' => ['required', Rule::enum(InboxTopic::class)],
            'child' => ['nullable', Rule::in($children->keys()->all())],
            'subject' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:'.InboxMessage::MAX_LENGTH],
        ], ['subject.required' => 'Say in a few words what it is about.', 'body.required' => 'Write your message.']);

        $thread = InboxThread::query()->create([
            'guardian_id' => $guardian->id,
            'user_id' => $request->user()->id,
            'student_id' => filled($data['child'] ?? null) ? $children[$data['child']] : null,
            'topic' => $data['topic'],
            'subject' => trim($data['subject']),
        ]);

        $this->inbox->post($thread, $request->user(), $data['body'], fromSchool: false);

        return to_route('school.portal.messages.show', $thread)->with('status', 'Message sent. You’ll get a reply here'.(filled($guardian->email) ? ' and by email.' : '.'));
    }

    public function show(Request $request, InboxThread $thread): View
    {
        $this->own($request, $thread);
        $thread->update(['family_read_at' => now()]);

        return view('portal.messages.show', [
            'thread' => $thread->load('student'),
            'messages' => $thread->messages()->with('user')->orderBy('id')->get(),
        ]);
    }

    public function feed(Request $request, InboxThread $thread): View
    {
        $this->own($request, $thread);
        $thread->update(['family_read_at' => now()]);

        return view('inbox._messages', ['messages' => $thread->messages()->with('user')->orderBy('id')->get(), 'viewerIsSchool' => false]);
    }

    public function reply(Request $request, InboxThread $thread): RedirectResponse
    {
        $this->own($request, $thread);
        $data = $request->validateWithBag('reply', ['body' => ['required', 'string', 'max:'.InboxMessage::MAX_LENGTH]], ['body.required' => 'Write your message.']);

        $this->inbox->post($thread, $request->user(), $data['body'], fromSchool: false);

        return to_route('school.portal.messages.show', $thread)->with('status', 'Message sent.');
    }

    private function guardian(Request $request): Guardian
    {
        return $request->user()->guardianRecord() ?? abort(404);
    }

    private function own(Request $request, InboxThread $thread): void
    {
        abort_unless($thread->guardian_id === $this->guardian($request)->id, 404);
    }
}
