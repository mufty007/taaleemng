<?php

use App\Actions\Admissions\SubmitApplication;
use App\Enums\ApplicantStatus;
use App\Models\Applicant;
use App\Models\ClassLevel;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\SchoolSetting;
use App\Models\Term;
use App\Notifications\AdmissionLetterNotification;
use App\Support\Admissions\AdmissionLetter;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield', 'short_code' => 'GFA']);
    $this->admin = memberOf($this->school);
    $this->jss1 = inSchool($this->school, fn () => ClassLevel::query()->where('name', 'JSS 1')->sole());

    $this->applicant = inSchool($this->school, fn () => app(SubmitApplication::class)->handle([
        'class_level_id' => $this->jss1->id, 'first_name' => 'Zainab', 'last_name' => 'Yusuf', 'gender' => 'female',
        'guardian_title' => 'Mrs.', 'guardian_first_name' => 'Halima', 'guardian_last_name' => 'Yusuf', 'guardian_relationship' => 'mother',
        'guardian_phone' => '0805 555 1212', 'guardian_email' => 'halima@family.test',
    ], 'office'));

    inSchool($this->school, function () {
        $term = Term::query()->orderBy('sequence')->first();
        $tuition = FeeItem::query()->create(['name' => 'Tuition', 'is_optional' => false, 'is_active' => true, 'position' => 1]);
        $bus = FeeItem::query()->create(['name' => 'School bus', 'is_optional' => true, 'is_active' => true, 'position' => 2]);
        FeeStructure::query()->create(['term_id' => $term->id, 'class_level_id' => $this->jss1->id, 'fee_item_id' => $tuition->id, 'amount' => 185_000_00]);
        FeeStructure::query()->create(['term_id' => $term->id, 'class_level_id' => $this->jss1->id, 'fee_item_id' => $bus->id, 'amount' => 30_000_00]);
        SchoolSetting::store('letter_resumption_date', '2027-01-11');
        SchoolSetting::store('letter_signatory_name', 'Mrs. Funke Adebayo');
    });
});

it('dates the letter when a place is offered and emails it to the parent if asked', function () {
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 12, 1));

    $this->actingAs($this->admin)->patch(route('school.admissions.update', [$this->school, $this->applicant]), ['status' => 'offered', 'send_letter' => '1'])
        ->assertSessionHas('status', 'Zainab Yusuf: Offered a place. The admission letter was emailed to the parent.');

    $applicant = $this->applicant->fresh();
    expect($applicant->offered_at->toDateString())->toBe('2026-12-01')
        ->and($applicant->letter_sent_at)->not->toBeNull();

    Notification::assertSentTo(new AnonymousNotifiable, AdmissionLetterNotification::class, function (AdmissionLetterNotification $notification, array $channels, AnonymousNotifiable $notifiable) {
        return $notifiable->routes['mail'] === ['halima@family.test' => 'Mrs. Halima Yusuf']
            && $notification->acceptBy === 'Tuesday 15 December 2026'
            && $notification->fees === '₦185,000';
    });
});

it('prints the letter with the school’s wording, the first term’s fees and the signatory', function () {
    $this->applicant->update(['status' => ApplicantStatus::Offered, 'offered_at' => '2026-12-01 10:00']);

    $this->actingAs($this->admin)->get(route('school.admissions.letter', [$this->school, $this->applicant]))
        ->assertOk()
        ->assertSee('Offer of provisional admission: Zainab Yusuf')
        ->assertSee('We are pleased to offer Zainab Yusuf provisional admission into JSS 1')
        ->assertSee('Resumption is on Monday 11 January 2027')
        ->assertSee('Tuition')
        ->assertSee('School bus')
        ->assertSee('(optional)', false)
        ->assertSee('₦185,000')
        ->assertSee('Mrs. Funke Adebayo');

    $this->actingAs($this->admin)->get(route('school.admissions.letters', $this->school))->assertOk()->assertSee('1 letter');
});

it('has no letter before a place is offered', function () {
    $this->actingAs($this->admin)->get(route('school.admissions.letter', [$this->school, $this->applicant]))->assertNotFound();
});

it('lets the family read and accept the offer from the signed link, without signing in', function () {
    $this->applicant->update(['status' => ApplicantStatus::Offered, 'offered_at' => now()]);
    $link = inSchool($this->school, fn () => AdmissionLetter::link($this->school, $this->applicant));

    $this->get($link)->assertOk()->assertSee('Accept the offer')->assertSee('Zainab Yusuf');
    $this->get(route('offer.show', ['school' => 'greenfield', 'applicant' => $this->applicant->ulid]))->assertForbidden();

    $acceptUrl = inSchool($this->school, fn () => URL::temporarySignedRoute('offer.accept', now()->addDay(), ['school' => 'greenfield', 'applicant' => $this->applicant->ulid]));
    $this->from($link)->post($acceptUrl)->assertRedirect($link)->assertSessionHas('status');

    $applicant = $this->applicant->fresh();
    expect($applicant->status)->toBe(ApplicantStatus::Accepted)->and($applicant->accepted_at)->not->toBeNull();
    $this->get($link)->assertOk()->assertDontSee('Accept the offer')->assertSee('Accepted on');
});

it('lets the school change the letter’s wording', function () {
    $this->applicant->update(['status' => ApplicantStatus::Offered, 'offered_at' => now()]);
    inSchool($this->school, fn () => SchoolSetting::store('letter_body', "Dear parent of {first_name},\n\nWelcome to {school}. Accept by {accept_by}."));

    $this->actingAs($this->admin)->get(route('school.admissions.letter', [$this->school, $this->applicant]))
        ->assertSee('Dear parent of Zainab,')
        ->assertSee('Welcome to '.$this->school->name.'. Accept by', false);

    expect(inSchool($this->school, fn () => Applicant::query()->count()))->toBe(1);
});
