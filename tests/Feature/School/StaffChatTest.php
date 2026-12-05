<?php

use App\Enums\SchoolRole;
use App\Events\LivePing;
use App\Models\ChatConversation;
use App\Models\ChatMention;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\Chat\Chat;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->funke = staffOf($this->school, SchoolRole::Principal, ['first_name' => 'Funke', 'last_name' => 'Adebayo'])->user;
    $this->emeka = staffOf($this->school, SchoolRole::Teacher, ['first_name' => 'Emeka', 'last_name' => 'Okonkwo'])->user;
    $this->grace = staffOf($this->school, SchoolRole::Bursar, ['first_name' => 'Grace', 'last_name' => 'Udo'])->user;

    $this->general = function (User $user) {
        $this->actingAs($user)->get(route('school.chat.index', $this->school))->assertRedirect();

        return inSchool($this->school, fn () => ChatConversation::query()->where('is_default', true)->sole());
    };
    $this->post = fn (User $user, ChatConversation $conversation, array $data) => $this->actingAs($user)->post(route('school.chat.messages.store', [$this->school, $conversation]), $data, ['Accept' => 'application/json']);
});

it('puts every member of staff in #general, and they can talk there', function () {
    $general = ($this->general)($this->emeka);
    ($this->general)($this->funke);

    ($this->post)($this->emeka, $general, ['body' => 'Good morning **all**'])->assertCreated()->assertJsonPath('message.html', 'Good morning <strong>all</strong>');

    $this->actingAs($this->funke)->get(route('school.chat.show', [$this->school, $general]))->assertOk()->assertSee('#general');
    $this->actingAs($this->funke)->getJson(route('school.chat.messages', [$this->school, $general, 'after' => 0]))
        ->assertOk()->assertJsonPath('messages.0.body', 'Good morning **all**')->assertJsonPath('messages.0.mine', false);
});

it('counts unread messages until they are read, and records @mentions', function () {
    $general = ($this->general)($this->emeka);
    ($this->general)($this->grace);

    ($this->post)($this->emeka, $general, ['body' => '@Grace Udo please check the fees report']);

    inSchool($this->school, fn () => expect(app(Chat::class)->unreadTotal($this->grace))->toBe(1)
        ->and(ChatMention::query()->sole()->user_id)->toBe($this->grace->id));

    $this->actingAs($this->grace)->get(route('school.chat.show', [$this->school, $general]))->assertOk();

    inSchool($this->school, fn () => expect(app(Chat::class)->unreadTotal($this->grace))->toBe(0)
        ->and(ChatMention::query()->sole()->read_at)->not->toBeNull());
});

it('opens one direct message per group of people, private to them', function () {
    $this->actingAs($this->emeka)->post(route('school.chat.direct', $this->school), ['users' => [$this->grace->id]])->assertRedirect();
    $this->actingAs($this->grace)->post(route('school.chat.direct', $this->school), ['users' => [$this->emeka->id]])->assertRedirect();

    $direct = inSchool($this->school, fn () => ChatConversation::query()->where('kind', 'direct')->sole());

    ($this->post)($this->emeka, $direct, ['body' => 'Private note'])->assertCreated();
    $this->actingAs($this->funke)->get(route('school.chat.show', [$this->school, $direct]))->assertNotFound();
    $this->actingAs($this->funke)->getJson(route('school.chat.search', [$this->school, 'q' => 'Private']))->assertJsonCount(0, 'results');
    $this->actingAs($this->grace)->getJson(route('school.chat.search', [$this->school, 'q' => 'Private']))->assertJsonCount(1, 'results');
});

it('threads replies, reacts, edits and deletes', function () {
    $general = ($this->general)($this->emeka);
    ($this->general)($this->funke);
    $parent = ($this->post)($this->emeka, $general, ['body' => 'Who has the JSS 3 register?'])->json('message');

    ($this->post)($this->funke, $general, ['body' => 'I do', 'parent' => $parent['ulid']])->assertCreated();
    $this->actingAs($this->emeka)->getJson(route('school.chat.messages.thread', [$this->school, $parent['ulid']]))
        ->assertJsonPath('parent.replies', 1)->assertJsonPath('replies.0.body', 'I do');

    $this->actingAs($this->funke)->postJson(route('school.chat.messages.react', [$this->school, $parent['ulid']]), ['emoji' => '👍'])
        ->assertJsonPath('message.reactions.0.count', 1);

    $this->actingAs($this->funke)->patchJson(route('school.chat.messages.update', [$this->school, $parent['ulid']]), ['body' => 'Hijack'])->assertForbidden();
    $this->actingAs($this->emeka)->patchJson(route('school.chat.messages.update', [$this->school, $parent['ulid']]), ['body' => 'Who has the JSS 3B register?'])->assertJsonPath('message.edited', true);

    // The principal (chat.manage) can remove anyone's message; a teacher only their own.
    $reply = inSchool($this->school, fn () => ChatMessage::query()->whereNotNull('parent_id')->sole());
    $this->actingAs($this->emeka)->deleteJson(route('school.chat.messages.destroy', [$this->school, $reply]))->assertForbidden();
    $this->actingAs($this->funke)->deleteJson(route('school.chat.messages.destroy', [$this->school, $parent['ulid']]))->assertJsonPath('message.deleted', true);
});

it('stores files and serves them only to people in the conversation', function () {
    $this->actingAs($this->emeka)->post(route('school.chat.direct', $this->school), ['users' => [$this->grace->id]]);
    $direct = inSchool($this->school, fn () => ChatConversation::query()->where('kind', 'direct')->sole());

    $message = ($this->post)($this->emeka, $direct, ['files' => [UploadedFile::fake()->create('timetable.pdf', 120, 'application/pdf')]])->assertCreated()->json('message');

    expect($message['files'][0]['name'])->toBe('timetable.pdf');
    $this->actingAs($this->grace)->get($message['files'][0]['url'])->assertOk();
    $this->actingAs($this->funke)->get($message['files'][0]['url'])->assertNotFound();
});

it('keeps chat to staff, and out of reach of super admins', function () {
    $parent = enrol($this->school, 'JSS 1', 'A')->guardian->user;
    $superAdmin = User::factory()->platformAdmin()->create();

    $this->actingAs($parent)->get(route('school.chat.index', $this->school))->assertForbidden();
    $this->actingAs($superAdmin)->get(route('school.chat.index', $this->school))->assertForbidden();
});

it('pings everyone in the conversation over Reverb when a message is posted', function () {
    config(['broadcasting.default' => 'reverb']);
    Event::fake([LivePing::class]);
    $this->actingAs($this->emeka)->post(route('school.chat.direct', $this->school), ['users' => [$this->grace->id]]);
    $direct = inSchool($this->school, fn () => ChatConversation::query()->where('kind', 'direct')->sole());

    ($this->post)($this->emeka, $direct, ['body' => 'Private note'])->assertCreated();

    Event::assertDispatched(LivePing::class, fn ($ping) => $ping->kind === 'chat'
        && $ping->broadcastAs() === 'chat.activity'
        && collect($ping->userIds)->sort()->values()->all() === collect([$this->emeka->id, $this->grace->id])->sort()->values()->all());
});
