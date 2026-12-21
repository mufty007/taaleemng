<?php

use App\Enums\ExeatStatus;
use App\Enums\SchoolRole;
use App\Enums\SickbayOutcome;
use App\Models\Exeat;
use App\Models\SickbayVisit;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->headTeacher = memberOf($this->school, SchoolRole::HeadTeacher, ['name' => 'Mrs Adebayo']);
    $this->travelTo('2026-11-06 09:00:00');
    $this->aisha = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'])->student;

    $this->exeat = fn (array $overrides = []) => $this->actingAs($this->headTeacher)->post(route('school.exeats.store', $this->school), [
        'student' => $this->aisha->ulid,
        'reason' => 'Sister’s wedding',
        'destination' => 'Ikeja',
        'collected_by' => 'Ibrahim Bello',
        'collector_relationship' => 'Father',
        'collector_phone' => '0803 123 4567',
        'leaves_at' => '2026-11-06 14:00',
        'returns_by' => '2026-11-08 17:00',
        ...$overrides,
    ]);
});

it('gives an exeat, prints the gate pass, and signs the student out and back in', function () {
    ($this->exeat)()->assertSessionHasNoErrors()->assertRedirect(route('school.exeats.index', [$this->school, 'show' => 'upcoming']));

    $exeat = inSchool($this->school, fn () => Exeat::query()->sole());
    expect($exeat->status)->toBe(ExeatStatus::Approved)
        ->and($exeat->student_id)->toBe($this->aisha->id)
        ->and($exeat->collector_phone)->toBe('+2348031234567')
        ->and($exeat->approved_by)->toBe($this->headTeacher->id);

    $this->actingAs($this->headTeacher)->get(route('school.exeats.pass', [$this->school, $exeat]))
        ->assertOk()->assertSee($exeat->passCode())->assertSee('Ibrahim Bello (Father)')->assertSee('Mrs Adebayo');
    $this->actingAs($this->headTeacher)->get(route('school.exeats.index', [$this->school, 'show' => 'upcoming']))->assertOk()->assertSee('Aisha Bello');

    $this->actingAs($this->headTeacher)->post(route('school.exeats.depart', [$this->school, $exeat]))->assertSessionHas('status');
    expect($exeat->fresh())->status->toBe(ExeatStatus::Out)->departed_at->not->toBeNull();
    $this->actingAs($this->headTeacher)->post(route('school.exeats.cancel', [$this->school, $exeat]))->assertStatus(409);

    $this->actingAs($this->headTeacher)->post(route('school.exeats.return', [$this->school, $exeat]))->assertSessionHas('status', 'Aisha Bello is back in school.');
    expect($exeat->fresh())->status->toBe(ExeatStatus::Returned)->returned_at->not->toBeNull();
    $this->actingAs($this->headTeacher)->post(route('school.exeats.return', [$this->school, $exeat]))->assertStatus(409);
    $this->assertDatabaseHas('activity_log', ['school_id' => $this->school->id, 'description' => 'signed Aisha Bello back in from exeat']);
});

it('flags a student who is not back by the time on the exeat', function () {
    ($this->exeat)();
    $exeat = inSchool($this->school, fn () => Exeat::query()->sole());
    $this->actingAs($this->headTeacher)->post(route('school.exeats.depart', [$this->school, $exeat]));

    $this->get(route('school.exeats.index', [$this->school, 'show' => 'overdue']))->assertOk()->assertSee('Nobody is overdue');

    $this->travelTo('2026-11-08 18:30:00');

    expect($exeat->fresh()->isOverdue())->toBeTrue();
    $this->get(route('school.exeats.index', [$this->school, 'show' => 'overdue']))->assertOk()->assertSee('Aisha Bello')->assertSee('Overdue');
});

it('cancels an exeat before the student leaves', function () {
    ($this->exeat)();
    $exeat = inSchool($this->school, fn () => Exeat::query()->sole());

    $this->actingAs($this->headTeacher)->post(route('school.exeats.cancel', [$this->school, $exeat]))->assertSessionHas('status', 'The exeat is cancelled.');

    expect($exeat->fresh())->status->toBe(ExeatStatus::Cancelled)->cancelled_at->not->toBeNull();
    $this->actingAs($this->headTeacher)->post(route('school.exeats.depart', [$this->school, $exeat]))->assertStatus(409);
});

it('checks the exeat times and the collector’s phone number', function () {
    ($this->exeat)(['returns_by' => '2026-11-06 12:00', 'collector_phone' => '12345'])
        ->assertSessionHasErrors([
            'returns_by' => 'The return time must be after they leave.',
            'collector_phone' => 'Enter a valid Nigerian phone number, e.g. 0803 123 4567.',
        ], null, 'exeat');

    inSchool($this->school, fn () => expect(Exeat::query()->count())->toBe(0));
});

it('keeps exeats and sickbay to staff allowed to manage them, and to the school’s own students', function () {
    $teacher = staffOf($this->school)->user;
    $this->actingAs($teacher)->get(route('school.exeats.index', $this->school))->assertForbidden();
    $this->actingAs($teacher)->get(route('school.sickbay.index', $this->school))->assertForbidden();

    $stranger = enrol(schoolWithStructure(['slug' => 'other']), 'JSS 1', 'A')->student;
    ($this->exeat)(['student' => $stranger->ulid])->assertNotFound();
});

it('records sickbay visits with the student’s health notes alongside', function () {
    inSchool($this->school, fn () => $this->aisha->update(['genotype' => 'AS', 'medical_notes' => 'Asthmatic, has an inhaler']));

    $this->actingAs($this->headTeacher)->post(route('school.sickbay.store', $this->school), [
        'student' => $this->aisha->ulid,
        'visited_at' => '2026-11-06 08:40',
        'complaint' => 'Headache and fever',
        'temperature' => '38.2',
        'medication' => 'Paracetamol 500mg',
        'outcome' => SickbayOutcome::SentHome->value,
        'parent_notified' => '1',
    ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Aisha Bello’s visit is recorded.');

    $visit = inSchool($this->school, fn () => SickbayVisit::query()->sole());
    expect($visit->hasFever())->toBeTrue()
        ->and($visit->outcome)->toBe(SickbayOutcome::SentHome)
        ->and($visit->parent_notified)->toBeTrue()
        ->and($visit->attended_by)->toBe($this->headTeacher->id);

    $this->actingAs($this->headTeacher)->get(route('school.sickbay.index', $this->school))
        ->assertOk()
        ->assertSee('Headache and fever')
        ->assertSee('38.2°C')
        ->assertSee('Genotype AS')
        ->assertSee('Asthmatic, has an inhaler')
        ->assertViewHas('stats', fn (array $stats) => $stats['today'] === 1 && $stats['fevers'] === 1 && $stats['sent_home'] === 1);
});

it('checks the sickbay temperature and time', function () {
    $this->actingAs($this->headTeacher)->post(route('school.sickbay.store', $this->school), [
        'student' => $this->aisha->ulid,
        'visited_at' => '2026-11-06 11:00',
        'complaint' => 'Stomach ache',
        'temperature' => '98.6',
        'outcome' => SickbayOutcome::BackToClass->value,
    ])->assertSessionHasErrors(['temperature' => 'Enter the temperature in °C, e.g. 37.8.', 'visited_at'], null, 'visit');

    inSchool($this->school, fn () => expect(SickbayVisit::query()->count())->toBe(0));
});
