<?php

use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\Term;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->formTeacher = staffOf($this->school);
    $this->admin = memberOf($this->school, SchoolRole::SchoolAdmin);
    $this->aisha = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'])->student;

    inSchool($this->school, function () {
        $this->arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $this->arm->update(['form_teacher_id' => $this->formTeacher->id]);
        $this->term = Term::current();
        $this->day = $this->term->ends_on->copy();
        if ($this->day->isWeekend()) {
            $this->day = $this->day->previous(Carbon::FRIDAY);
        }
    });
});

it('locks a register after the term end date until a school admin opens it again', function () {
    $this->travelTo($this->term->ends_on->copy()->addDay()->setTime(10, 0));

    $enrolmentId = inSchool($this->school, fn () => $this->aisha->currentEnrolment->id);

    $this->actingAs($this->formTeacher->user)->putJson(route('school.attendance.save', [$this->school, $this->arm]), [
        'date' => $this->day->toDateString(),
        'records' => [['enrolment' => $enrolmentId, 'status' => 'present']],
    ])->assertUnprocessable();

    $this->actingAs($this->formTeacher->user)->get(route('school.attendance.register', [$this->school, $this->arm, 'date' => $this->day->toDateString()]))
        ->assertOk()
        ->assertSee('The register is locked');

    $this->actingAs($this->admin)->post(route('school.attendance.reopen', [$this->school, $this->arm]), ['date' => $this->day->toDateString()])
        ->assertRedirect();

    $this->actingAs($this->admin)->putJson(route('school.attendance.save', [$this->school, $this->arm]), [
        'date' => $this->day->toDateString(),
        'records' => [['enrolment' => $enrolmentId, 'status' => 'present']],
    ])->assertOk();

    $this->assertDatabaseHas('activity_log', ['school_id' => $this->school->id, 'description' => "reopened JSS 1A register for {$this->day->toDateString()}"]);
    $this->assertDatabaseHas('activity_log', ['school_id' => $this->school->id, 'description' => "changed JSS 1A register for {$this->day->toDateString()} after term end"]);
});

it('refuses a teacher who tries to reopen a locked register', function () {
    $this->travelTo($this->term->ends_on->copy()->addDay()->setTime(10, 0));

    $this->actingAs($this->formTeacher->user)->post(route('school.attendance.reopen', [$this->school, $this->arm]), ['date' => $this->day->toDateString()])
        ->assertForbidden();
});

it('refuses a principal who tries to reopen a locked register', function () {
    $this->travelTo($this->term->ends_on->copy()->addDay()->setTime(10, 0));

    $this->actingAs(memberOf($this->school, SchoolRole::Principal))->post(route('school.attendance.reopen', [$this->school, $this->arm]), ['date' => $this->day->toDateString()])
        ->assertForbidden();
});
