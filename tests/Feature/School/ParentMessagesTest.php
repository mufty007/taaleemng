<?php

use App\Enums\AttendanceStatus;
use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\Invoice;
use App\Models\MessageLog;
use App\Models\SchoolSetting;
use App\Models\Term;
use App\Notifications\ParentMessageMail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->bursar = memberOf($this->school, SchoolRole::Bursar);
    $this->aisha = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'], ['email' => 'amina@family.test', 'first_name' => 'Amina', 'phone' => '+2348021234567'])->student;

    inSchool($this->school, function () {
        $this->arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $this->term = Term::current();
        Invoice::query()->create([
            'invoice_no' => 'INV-1', 'student_id' => $this->aisha->id, 'enrolment_id' => $this->aisha->currentEnrolment->id, 'term_id' => $this->term->id,
            'total' => 100_000_00, 'amount_paid' => 0, 'status' => 'unpaid', 'issued_at' => now(),
        ]);
    });

    $this->messages = fn () => inSchool($this->school, fn () => MessageLog::query()->orderBy('id')->get());
});

it('emails the parent a receipt with the balance when the bursar records a payment', function () {
    $this->actingAs($this->bursar)->post(route('school.payments.store', [$this->school, $this->aisha]), [
        'amount' => '40,000', 'method' => 'cash', 'paid_at' => today()->toDateString(),
    ])->assertSessionHasNoErrors();

    $message = ($this->messages)()->sole();

    expect($message->kind)->toBe(MessageKind::PaymentReceipt)
        ->and($message->channel)->toBe(MessageChannel::Email)
        ->and($message->recipient)->toBe('amina@family.test')
        ->and($message->status)->toBe(MessageStatus::Sent)
        ->and($message->body)->toContain('₦40,000')->toContain('The balance still owed is ₦60,000.');

    Notification::assertSentOnDemand(ParentMessageMail::class, fn (ParentMessageMail $mail) => $mail->subject === 'Payment received: ₦40,000 for Aisha Bello' && $mail->actionText === 'View the receipt');
});

it('sends nothing the school has switched off', function () {
    inSchool($this->school, fn () => SchoolSetting::store('notify_payment_receipts', false));

    $this->actingAs($this->bursar)->post(route('school.payments.store', [$this->school, $this->aisha]), ['amount' => '40,000', 'method' => 'cash', 'paid_at' => today()->toDateString()]);

    expect(($this->messages)())->toBeEmpty();
});

it('texts as well when the school turns SMS on and the platform has an SMS account', function () {
    config(['services.sms' => ['provider' => 'termii', 'api_key' => 'TLtest', 'sender_id' => 'Greenfield', 'username' => null]]);
    Http::fake(['api.ng.termii.com/*' => Http::response(['message_id' => '3017544054459', 'message' => 'Successfully Sent'])]);
    inSchool($this->school, fn () => SchoolSetting::store('notify_sms', true));

    $this->actingAs($this->bursar)->post(route('school.payments.store', [$this->school, $this->aisha]), ['amount' => '40,000', 'method' => 'cash', 'paid_at' => today()->toDateString()]);

    $sms = ($this->messages)()->firstWhere('channel', MessageChannel::Sms);

    expect($sms->recipient)->toBe('2348021234567')
        ->and($sms->status)->toBe(MessageStatus::Sent)
        ->and($sms->provider_reference)->toBe('3017544054459')
        ->and($sms->units)->toBe(1)
        ->and($sms->body)->toContain('received N40,000 for Aisha')->not->toContain('₦');

    Http::assertSent(fn ($request) => $request['to'] === '2348021234567' && $request['from'] === 'Greenfield' && $request['channel'] === 'dnd');
});

it('records a failed SMS without retrying', function () {
    config(['services.sms' => ['provider' => 'termii', 'api_key' => 'TLtest', 'sender_id' => 'Greenfield', 'username' => null]]);
    Http::fake(['api.ng.termii.com/*' => Http::response(['message' => 'Insufficient balance'], 400)]);
    inSchool($this->school, fn () => SchoolSetting::store('notify_sms', true));

    $this->actingAs($this->bursar)->post(route('school.payments.store', [$this->school, $this->aisha]), ['amount' => '40,000', 'method' => 'cash', 'paid_at' => today()->toDateString()]);

    expect(($this->messages)()->firstWhere('channel', MessageChannel::Sms))
        ->status->toBe(MessageStatus::Failed)
        ->error->toBe('Termii: Insufficient balance');
});

it('opens a shared report card link only for someone who gives the parent’s phone number', function () {
    $principal = memberOf($this->school, SchoolRole::Principal);
    $this->actingAs($principal)->post(route('school.results.publish', [$this->school, $this->arm, 'term' => $this->term->id]));
    $link = ($this->messages)()->sole()->action_url;
    auth()->logout();

    $this->get($link)->assertOk()->assertSee('confirm you are the parent')->assertDontSee('Class teacher');
    $this->post($link, ['phone' => '0803 000 0000'])->assertSessionHasErrors('phone');
    $this->get($link)->assertSee('confirm you are the parent');

    $this->post($link, ['phone' => '0802 123 4567'])->assertRedirect($link);
    $this->get($link)->assertOk()->assertDontSee('confirm you are the parent')->assertSee('Aisha');
});

it('marks logged texts as not sent when SMS is not set up', function () {
    config(['services.sms.provider' => null]);

    inSchool($this->school, fn () => MessageLog::query()->create([
        'kind' => MessageKind::PaymentReceipt,
        'channel' => MessageChannel::Sms,
        'student_id' => $this->aisha->id,
        'recipient' => '2348021234567',
        'recipient_name' => 'Amina Bello',
        'body' => 'Payment received.',
        'status' => MessageStatus::Sent,
        'sent_at' => now(),
    ]));

    $this->artisan('taaleem:reconcile-message-log')->assertSuccessful();

    expect(inSchool($this->school, fn () => MessageLog::query()->where('channel', MessageChannel::Sms)->sole()))
        ->status->toBe(MessageStatus::Failed)
        ->error->toBe('SMS is not set up on the platform.');
});

it('does not mark an email as sent when the mailer only writes to the log', function () {
    config(['mail.default' => 'log']);

    $this->actingAs($this->bursar)->post(route('school.payments.store', [$this->school, $this->aisha]), [
        'amount' => '40,000', 'method' => 'cash', 'paid_at' => today()->toDateString(),
    ])->assertSessionHasNoErrors();

    $message = ($this->messages)()->sole();

    expect($message->status)->toBe(MessageStatus::Failed)
        ->and($message->plainError())->toBe('Email is not set up on this server, so the message was not sent.');
});

it('shows the plain reason a message failed, not the provider’s words', function () {
    $log = new MessageLog(['channel' => MessageChannel::Sms, 'error' => 'Termii: Insufficient balance']);
    $email = new MessageLog(['channel' => MessageChannel::Email, 'error' => 'Expected response code "250" but got code "550", with message "550 5.1.1 User unknown"']);

    expect($log->plainError())->toBe('The SMS account is out of credit. Ta’aleem support needs to top it up.')
        ->and($email->plainError())->toBe('This email address does not exist. Check it on the parent’s record.')
        ->and((new MessageLog(['channel' => MessageChannel::Email, 'error' => 'Termii: Insufficient balance']))->plainError())->toBe('The email could not be sent. Try again later, or contact Ta’aleem support if it keeps happening.')
        ->and((new MessageLog(['channel' => MessageChannel::Email]))->plainError())->toBeNull();
});

it('rewrites a failed email that still carries an SMS error when mail only goes to the log', function () {
    config(['mail.default' => 'log']);

    inSchool($this->school, fn () => MessageLog::query()->create([
        'kind' => MessageKind::AbsenceAlert,
        'channel' => MessageChannel::Email,
        'student_id' => $this->aisha->id,
        'recipient' => 'amina@family.test',
        'recipient_name' => 'Amina Bello',
        'body' => 'Absent today.',
        'status' => MessageStatus::Failed,
        'error' => 'Termii: Insufficient balance',
    ]));

    $this->artisan('taaleem:reconcile-message-log')->assertSuccessful();

    expect(inSchool($this->school, fn () => MessageLog::query()->where('channel', MessageChannel::Email)->sole()))
        ->status->toBe(MessageStatus::Failed)
        ->error->toBe('Email is not set up on this server, so the message was not sent.');
});

it('adds the report-card link to a results message that was logged without one', function () {
    $principal = memberOf($this->school, SchoolRole::Principal);
    $this->actingAs($principal)->post(route('school.results.publish', [$this->school, $this->arm, 'term' => $this->term->id]));

    inSchool($this->school, fn () => MessageLog::query()->update(['action_url' => null, 'action_text' => null]));

    $this->artisan('taaleem:reconcile-message-log')->assertSuccessful();

    expect(($this->messages)()->sole()->action_url)->toContain('/report/greenfield/');
});

it('tells parents when results are published, with a link to the report card', function () {
    $principal = memberOf($this->school, SchoolRole::Principal);

    $this->actingAs($principal)->post(route('school.results.publish', [$this->school, $this->arm, 'term' => $this->term->id]))
        ->assertSessionHas('status', fn (string $status) => str_contains($status, '1 message to parents is on the way'));

    $message = ($this->messages)()->sole();
    expect($message->kind)->toBe(MessageKind::ResultsPublished)->and($message->action_url)->toContain('/report/greenfield/');

    // Publishing again (after withdrawing) doesn't send it twice.
    $this->actingAs($principal)->post(route('school.results.publish', [$this->school, $this->arm, 'term' => $this->term->id]));
    $this->actingAs($principal)->post(route('school.results.publish', [$this->school, $this->arm, 'term' => $this->term->id]));
    expect(($this->messages)())->toHaveCount(1);
});

it('alerts the parent when a child is marked absent on today’s register, once', function () {
    $teacher = staffOf($this->school);
    inSchool($this->school, fn () => $this->arm->update(['form_teacher_id' => $teacher->id]));
    $this->travelTo($this->term->starts_on->copy()->next(Carbon::TUESDAY)->setTime(8, 30));
    $save = fn (string $status) => $this->actingAs($teacher->user)->putJson(route('school.attendance.save', [$this->school, $this->arm]), [
        'date' => today()->toDateString(),
        'records' => [['enrolment' => $this->aisha->currentEnrolment->id, 'status' => $status]],
    ])->assertOk();

    $save(AttendanceStatus::Absent->value);
    $save(AttendanceStatus::Absent->value);

    $message = ($this->messages)()->sole();
    expect($message->kind)->toBe(MessageKind::AbsenceAlert)->and($message->subject)->toBe('Aisha was marked absent today');
});

it('cancels an absence alert if the register is corrected before it goes', function () {
    $this->travelTo($this->term->starts_on->copy()->next(Carbon::TUESDAY)->setTime(8, 30));
    config(['queue.default' => 'database']);
    $teacher = staffOf($this->school);
    inSchool($this->school, fn () => $this->arm->update(['form_teacher_id' => $teacher->id]));
    $save = fn (string $status) => $this->actingAs($teacher->user)->putJson(route('school.attendance.save', [$this->school, $this->arm]), [
        'date' => today()->toDateString(),
        'records' => [['enrolment' => $this->aisha->currentEnrolment->id, 'status' => $status]],
    ]);

    $save(AttendanceStatus::Absent->value);
    $save(AttendanceStatus::Present->value);
    $this->travel(11)->minutes();
    $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true]);

    expect(($this->messages)()->sole()->status)->toBe(MessageStatus::Cancelled);
});

it('sends an SMS fee reminder with the pay link when SMS is set up', function () {
    config(['services.sms' => ['provider' => 'log', 'api_key' => null, 'sender_id' => null, 'username' => null]]);

    $this->actingAs($this->bursar)->postJson(route('school.fee-reminders.store', [$this->school, $this->aisha]), ['channel' => 'sms'])
        ->assertOk()->assertJson(['message' => 'SMS reminder sent to Aisha Bello’s parent.']);

    $sms = ($this->messages)()->sole();
    expect($sms->kind)->toBe(MessageKind::FeeReminder)->and($sms->body)->toContain('N100,000')->toContain('/pay/greenfield/');
});
