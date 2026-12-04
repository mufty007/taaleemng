<?php

use App\Enums\LeavingReason;
use App\Enums\SchoolRole;
use App\Enums\StudentStatus;
use App\Models\LeavingCertificate;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield', 'short_code' => 'GFA']);
    $this->admin = memberOf($this->school);
    $this->aisha = enrol($this->school, 'SSS 3', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello', 'admitted_on' => '2020-09-14'])->student;
});

it('issues a numbered leaving certificate, marks the student as left, and anyone can check it', function () {
    $this->actingAs($this->admin)->post(route('school.students.certificates.store', [$this->school, $this->aisha]), [
        'reason' => 'graduated', 'left_on' => today()->toDateString(), 'conduct' => 'Excellent', 'remarks' => 'Head girl.', 'update_status' => '1',
    ])->assertRedirect();

    $certificate = inSchool($this->school, fn () => LeavingCertificate::query()->sole());

    expect($certificate->serial_no)->toBe('GFA/LC/'.today()->year.'/001')
        ->and($certificate->reason)->toBe(LeavingReason::Graduated)
        ->and($certificate->last_class)->toBe('SSS 3A')
        ->and($this->aisha->fresh()->status)->toBe(StudentStatus::Graduated);

    $this->actingAs($this->admin)->get(route('school.certificates.show', [$this->school, $certificate]))->assertOk()->assertSee('Head girl.')->assertSee('Scan to check');
    $this->get(route('certificates.verify', ['school' => 'greenfield', 'ulid' => $certificate->ulid]))->assertOk()->assertSee('Genuine leaving certificate')->assertSee('Aisha Bello');
    $this->get(route('certificates.verify', ['school' => 'greenfield', 'ulid' => strtolower((string) str()->ulid())]))->assertOk()->assertSee('We can’t find this certificate', false);
});

it('only lets staff who manage students issue certificates', function () {
    $teacher = memberOf($this->school, SchoolRole::Teacher);

    $this->actingAs($teacher)->post(route('school.students.certificates.store', [$this->school, $this->aisha]), [
        'reason' => 'graduated', 'left_on' => today()->toDateString(), 'conduct' => 'Good',
    ])->assertForbidden();
});

it('prints a transcript of the student’s sessions', function () {
    $this->actingAs($this->admin)->get(route('school.students.transcript', [$this->school, $this->aisha]))
        ->assertOk()->assertSee('Academic transcript')->assertSee('Aisha')->assertSee('No results on record yet.');
});
