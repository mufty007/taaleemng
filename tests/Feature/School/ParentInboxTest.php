<?php

use App\Enums\SchoolRole;
use App\Events\LivePing;
use App\Models\ClassArm;
use App\Models\InboxThread;
use App\Notifications\InboxReplyMail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->principal = staffOf($this->school, SchoolRole::Principal)->user;
    $this->bursar = staffOf($this->school, SchoolRole::Bursar)->user;
    $formTeacher = staffOf($this->school, SchoolRole::Teacher);
    $this->formTeacher = $formTeacher->user;
    $this->otherTeacher = staffOf($this->school, SchoolRole::Teacher)->user;

    inSchool($this->school, fn () => ClassArm::query()->where('name', 'A')->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->sole()->update(['form_teacher_id' => $formTeacher->id]));

    $family = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha'], ['first_name' => 'Amina', 'last_name' => 'Bello', 'email' => 'amina@family.test']);
    $this->aisha = $family->student;
    $this->parent = $family->guardian->user;

    $this->write = fn (array $data) => $this->actingAs($this->parent)->post(route('school.portal.messages.store', $this->school), [
        'topic' => 'class', 'child' => $this->aisha->ulid, 'subject' => 'Homework', 'body' => 'Aisha could not find the maths homework.', ...$data,
    ]);
    $this->thread = fn () => inSchool($this->school, fn () => InboxThread::query()->latest('id')->firstOrFail());
});

it('lets a parent write to the school and the form teacher reply', function () {
    Notification::fake();

    ($this->write)([])->assertRedirect();
    $thread = ($this->thread)();

    $this->actingAs($this->formTeacher)->get(route('school.inbox.index', $this->school))->assertOk()->assertSee('Homework')->assertSee('Needs a reply');
    $this->actingAs($this->formTeacher)->post(route('school.inbox.reply', [$this->school, $thread]), ['body' => 'It is on page 42.'])->assertRedirect();

    Notification::assertSentOnDemand(InboxReplyMail::class, fn (InboxReplyMail $mail, array $channels, $notifiable) => array_key_exists('amina@family.test', $notifiable->routes['mail']) && $mail->body === 'It is on page 42.');

    $this->actingAs($this->parent)->get(route('school.portal.messages.index', $this->school))->assertOk()->assertSee('New reply');
    $this->actingAs($this->parent)->get(route('school.portal.messages.show', [$this->school, $thread]))->assertOk()->assertSee('It is on page 42.');
    $this->actingAs($this->parent)->get(route('school.portal.messages.index', $this->school))->assertDontSee('New reply');
    $this->actingAs($this->parent)->get(route('school.portal.messages.feed', [$this->school, $thread]))->assertOk()->assertSee('page 42');
});

it('shows each message only to the staff who should answer it', function () {
    ($this->write)([]);
    $classThread = ($this->thread)();
    ($this->write)(['topic' => 'fees', 'child' => '', 'subject' => 'Second term invoice']);
    $feesThread = ($this->thread)();

    $this->actingAs($this->principal)->get(route('school.inbox.show', [$this->school, $feesThread]))->assertOk();
    $this->actingAs($this->bursar)->get(route('school.inbox.show', [$this->school, $feesThread]))->assertOk();
    $this->actingAs($this->bursar)->get(route('school.inbox.show', [$this->school, $classThread]))->assertNotFound();
    $this->actingAs($this->formTeacher)->get(route('school.inbox.show', [$this->school, $feesThread]))->assertNotFound();
    $this->actingAs($this->otherTeacher)->get(route('school.inbox.index', $this->school))->assertForbidden();

    // Another family can't open it either.
    $other = enrol($this->school, 'JSS 2', 'A')->guardian->user;
    $this->actingAs($other)->get(route('school.portal.messages.show', [$this->school, $classThread]))->assertNotFound();
});

it('closes a conversation, and a new message from the parent reopens it', function () {
    ($this->write)([]);
    $thread = ($this->thread)();

    $this->actingAs($this->principal)->post(route('school.inbox.close', [$this->school, $thread]));
    expect(($this->thread)()->isClosed())->toBeTrue();

    $this->actingAs($this->parent)->post(route('school.portal.messages.reply', [$this->school, $thread]), ['body' => 'One more thing']);
    expect(($this->thread)()->isClosed())->toBeFalse()->and(($this->thread)()->awaitingSchool())->toBeTrue();
});

it('pushes a live ping to the parent and the staff who can see it, without the message text', function () {
    config(['broadcasting.default' => 'reverb']);
    Event::fake([LivePing::class]);

    ($this->write)([]);

    Event::assertDispatched(LivePing::class, fn (LivePing $ping) => $ping->kind === 'inbox'
        && in_array($this->parent->id, $ping->userIds, true)
        && in_array($this->formTeacher->id, $ping->userIds, true)
        && in_array($this->principal->id, $ping->userIds, true)
        && ! in_array($this->otherTeacher->id, $ping->userIds, true)
        && ! str_contains(json_encode($ping->broadcastWith()), 'homework'));
});
