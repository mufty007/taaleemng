<?php

use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\Invoice;
use App\Models\Period;
use App\Models\Subject;
use App\Models\Term;
use App\Models\TimetableEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

it('lists free periods when a cross-school clash refuses a timetable move', function () {
    $school = schoolWithStructure(['slug' => 'greenfield', 'name' => 'Greenfield Academy']);
    $principal = memberOf($school, SchoolRole::Principal);
    $teacher = staffOf($school, SchoolRole::Teacher, ['first_name' => 'Sani', 'email' => 'sani@teachers.test']);
    enrol($school, 'JSS 1', 'A');
    $this->actingAs($principal)->post(route('school.timetable.periods.defaults', $school));

    $other = schoolWithStructure(['slug' => 'alnoor', 'name' => 'Al-Noor']);
    $there = staffOf($other, SchoolRole::Teacher, ['first_name' => 'Sani', 'email' => 'sani@teachers.test']);
    enrol($other, 'JSS 1', 'A');
    $this->actingAs(memberOf($other, SchoolRole::Principal))->post(route('school.timetable.periods.defaults', $other));

    [$arm, $maths, $period] = inSchool($school, function () use ($teacher) {
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $maths = $arm->classSubjects()->where('subject_id', Subject::query()->where('code', 'MTH')->value('id'))->sole();
        $maths->update(['teacher_id' => $teacher->id]);

        return [$arm, $maths, Period::query()->where('name', 'Period 1')->sole()];
    });

    inSchool($other, function () use ($there) {
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $subject = $arm->classSubjects()->first();
        $subject->update(['teacher_id' => $there->id]);
        TimetableEntry::query()->create([
            'day' => 1,
            'period_id' => Period::query()->where('name', 'Period 1')->value('id'),
            'class_arm_id' => $arm->id,
            'class_subject_id' => $subject->id,
        ]);
    });

    $this->actingAs($principal)->putJson(route('school.timetable.slots', [$school, $arm]), [
        'day' => 1, 'period_id' => $period->id, 'class_subject_id' => $maths->id,
    ])->assertUnprocessable()
        ->assertJsonPath('reverted', true)
        ->assertJson(fn ($json) => $json->where('message', fn (string $message) => str_contains($message, 'The dropdown went back.'))
            ->where('free_slots', fn ($slots) => collect($slots)->contains(fn ($slot) => str_contains($slot, 'Greenfield Academy'))
                && collect($slots)->contains(fn ($slot) => str_contains($slot, 'Al-Noor')))->etc());
});

it('shows the school admin the lessons that clash with a teacher’s other school', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $principal = memberOf($school, SchoolRole::Principal);
    $teacher = staffOf($school, SchoolRole::Teacher, ['first_name' => 'Sani', 'last_name' => 'Abubakar', 'email' => 'sani@teachers.test']);
    enrol($school, 'JSS 1', 'A');
    $this->actingAs($principal)->post(route('school.timetable.periods.defaults', $school));

    $other = schoolWithStructure(['slug' => 'alnoor', 'name' => 'Al-Noor Islamiyya']);
    $there = staffOf($other, SchoolRole::Teacher, ['first_name' => 'Sani', 'email' => 'sani@teachers.test']);
    enrol($other, 'JSS 1', 'A');
    $this->actingAs(memberOf($other, SchoolRole::Principal))->post(route('school.timetable.periods.defaults', $other));

    inSchool($school, function () use ($teacher) {
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $maths = $arm->classSubjects()->where('subject_id', Subject::query()->where('code', 'MTH')->value('id'))->sole();
        $maths->update(['teacher_id' => $teacher->id]);
        TimetableEntry::query()->create([
            'day' => 1,
            'period_id' => Period::query()->where('name', 'Period 1')->value('id'),
            'class_arm_id' => $arm->id,
            'class_subject_id' => $maths->id,
        ]);
    });

    inSchool($other, function () use ($there) {
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $subject = $arm->classSubjects()->first();
        $subject->update(['teacher_id' => $there->id]);
        TimetableEntry::query()->create([
            'day' => 1,
            'period_id' => Period::query()->where('name', 'Period 1')->value('id'),
            'class_arm_id' => $arm->id,
            'class_subject_id' => $subject->id,
        ]);
    });

    $this->actingAs($principal)->get(route('school.timetable.index', $school))
        ->assertOk()
        ->assertSee('clashes with a teacher’s other school')
        ->assertSee('Sani Abubakar')
        ->assertSee('Al-Noor Islamiyya');
});

it('reminds the form teacher after the first lesson and shows the admin classes with no register', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $teacher = staffOf($school);
    $admin = memberOf($school);
    enrol($school, 'JSS 1', 'A');
    $this->actingAs($admin)->post(route('school.timetable.periods.defaults', $school));

    inSchool($school, function () use ($teacher) {
        ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole()
            ->update(['form_teacher_id' => $teacher->id]);
    });

    $tuesday = inSchool($school, fn () => Term::current()->starts_on->copy()->next(Carbon::TUESDAY));
    $this->travelTo($tuesday->copy()->setTime(8, 0));

    $this->actingAs($teacher->user)->get(route('school.dashboard', $school))->assertOk()->assertDontSee('Take today’s register for JSS 1A');
    $this->actingAs($admin)->get(route('school.dashboard', $school))->assertOk()->assertDontSee('haven’t taken today’s register');

    $this->travelTo($tuesday->copy()->setTime(8, 45));

    $this->actingAs($teacher->user)->get(route('school.dashboard', $school))->assertOk()->assertSee('Take today’s register for JSS 1A');
    $this->actingAs($admin)->get(route('school.dashboard', $school))->assertOk()->assertSee('haven’t taken today’s register');
});

it('loads the school logo from a relative storage path on the report card', function () {
    Storage::fake('public');
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $student = enrol($school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'])->student;
    $path = 'schools/'.$school->ulid.'/logo-demo.svg';
    Storage::disk('public')->put($path, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    $school->update(['logo_path' => $path]);

    $this->actingAs($admin)->get(route('school.results.report', [$school, $student]))
        ->assertOk()
        ->assertSee('/storage/'.$path, false)
        ->assertDontSee('http://localhost/storage/'.$path, false);
});

it('shows first name first on the debtors list', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $bursar = memberOf($school, SchoolRole::Bursar);
    $student = enrol($school, 'JSS 1', 'A', ['first_name' => 'Chidi', 'last_name' => 'Okafor'])->student;

    inSchool($school, function () use ($student) {
        Invoice::query()->create([
            'invoice_no' => 'INV-1',
            'student_id' => $student->id,
            'enrolment_id' => $student->currentEnrolment->id,
            'term_id' => Term::current()->id,
            'total' => 50_000_00,
            'amount_paid' => 0,
            'status' => 'unpaid',
            'issued_at' => now(),
        ]);
    });

    $this->actingAs($bursar)->get(route('school.debtors.index', $school))
        ->assertOk()
        ->assertSee('Chidi Okafor')
        ->assertDontSee('OKAFOR Chidi');
});

it('tells the next school day when there is no school today', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $saturday = inSchool($school, fn () => Term::current()->starts_on->copy()->next(Carbon::SATURDAY));
    $this->travelTo($saturday->setTime(10, 0));

    $this->actingAs($admin)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('No school today')
        ->assertSee('Next school day is');
});

it('labels the two amounts owed on the admin dashboard', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $enrolled = enrol($school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello']);

    inSchool($school, function () use ($enrolled) {
        Invoice::query()->create([
            'invoice_no' => 'INV-1',
            'student_id' => $enrolled->student->id,
            'enrolment_id' => $enrolled->student->currentEnrolment->id,
            'term_id' => Term::current()->id,
            'total' => 50_000_00,
            'amount_paid' => 0,
            'status' => 'unpaid',
            'issued_at' => now(),
        ]);
    });

    $this->travelTo(inSchool($school, fn () => Term::current()->starts_on->copy()->next(Carbon::TUESDAY)->setTime(10, 0)));

    $this->actingAs($admin)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('still owed on unpaid invoices')
        ->assertSee('of this term’s bills still unpaid');
});
