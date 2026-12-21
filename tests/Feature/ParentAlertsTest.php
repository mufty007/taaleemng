<?php

use App\Enums\AttendanceStatus;
use App\Enums\SchoolRole;
use App\Models\Announcement;
use App\Models\ClassArm;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SchoolSetting;
use App\Models\Term;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->enrolled = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'], ['email' => 'amina@family.test', 'first_name' => 'Amina']);
    $this->parent = $this->enrolled->guardian->user;
    $this->other = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Chidi', 'last_name' => 'Okafor'])->guardian->user;
    $this->admin = memberOf($this->school);

    inSchool($this->school, function () {
        $this->arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $this->term = Term::current();
        Invoice::query()->create([
            'invoice_no' => 'INV-1', 'student_id' => $this->enrolled->student->id, 'enrolment_id' => $this->enrolled->student->currentEnrolment->id, 'term_id' => $this->term->id,
            'total' => 100_000_00, 'amount_paid' => 0, 'status' => 'unpaid', 'issued_at' => now(),
        ]);
    });
});

it('shows a payment receipt in the parent notice bell even when email is off', function () {
    inSchool($this->school, fn () => SchoolSetting::store('notify_email', false));

    $this->actingAs(memberOf($this->school, SchoolRole::Bursar))->post(route('school.payments.store', [$this->school, $this->enrolled->student]), [
        'amount' => '40,000', 'method' => 'cash', 'paid_at' => today()->toDateString(),
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->parent)->get(route('school.portal', $this->school))
        ->assertOk()
        ->assertSee('Payment received');

    $this->actingAs($this->other)->get(route('school.portal', $this->school))
        ->assertOk()
        ->assertDontSee('Payment received');

    $this->actingAs($this->admin)->get(route('school.announcements.index', $this->school))
        ->assertOk()
        ->assertDontSee('Payment received');
});

it('tells the parent when a payment is reversed, with the reason and the new amount owed', function () {
    $bursar = memberOf($this->school, SchoolRole::Bursar);
    $this->actingAs($bursar)->post(route('school.payments.store', [$this->school, $this->enrolled->student]), [
        'amount' => '40,000', 'method' => 'cash', 'paid_at' => today()->toDateString(),
    ])->assertSessionHasNoErrors();
    $payment = inSchool($this->school, fn () => Payment::query()->sole());

    $this->actingAs($bursar)->post(route('school.payments.reverse', [$this->school, $payment]), ['reason' => 'Cheque bounced'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->parent)->get(route('school.portal', $this->school))
        ->assertOk()
        ->assertSee('Payment reversed')
        ->assertSee('Cheque bounced')
        ->assertSee('₦100,000');
});

it('puts published results in the parent notice bell', function () {
    $this->actingAs($this->admin)->post(route('school.results.publish', [$this->school, $this->arm]))->assertRedirect();

    $this->actingAs($this->parent)->get(route('school.portal', $this->school))
        ->assertOk()
        ->assertSee('results are out');
});

it('asks the admin to confirm the class, term and parent count before publishing', function () {
    $this->actingAs($this->admin)->get(route('school.results.show', [$this->school, $this->arm]))
        ->assertOk()
        ->assertSee('Publish JSS 1A', false)
        ->assertSee('First Term', false)
        ->assertSee('parent', false);
});

it('shows an absence alert in the parent notice bell even when email is off', function () {
    inSchool($this->school, function () {
        SchoolSetting::store('notify_email', false);
        $this->arm->update(['form_teacher_id' => staffOf($this->school)->id]);
    });
    $this->travelTo($this->term->starts_on->copy()->next(Carbon::TUESDAY)->setTime(9, 0));
    $teacher = inSchool($this->school, fn () => $this->arm->fresh()->formTeacher);

    $this->actingAs($teacher->user)->putJson(route('school.attendance.save', [$this->school, $this->arm]), [
        'date' => today()->toDateString(),
        'records' => [['enrolment' => $this->enrolled->student->currentEnrolment->id, 'status' => AttendanceStatus::Absent->value]],
    ])->assertOk();

    $this->actingAs($this->parent)->get(route('school.portal', $this->school))
        ->assertOk()
        ->assertSee('marked absent');
});

it('keeps a private parent alert off another parent’s notice board', function () {
    inSchool($this->school, fn () => Announcement::query()->create([
        'title' => 'Private receipt',
        'body' => 'Only Amina should see this.',
        'audience' => 'parents',
        'recipient_user_id' => $this->parent->id,
        'published_at' => now(),
    ]));

    $this->actingAs($this->parent)->get(route('school.announcements.index', $this->school))->assertOk()->assertSee('Private receipt');
    $this->actingAs($this->other)->get(route('school.announcements.index', $this->school))->assertOk()->assertDontSee('Private receipt');
});
