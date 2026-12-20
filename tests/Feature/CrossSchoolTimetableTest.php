<?php

use App\Actions\Timetable\ResolveCrossSchoolClashes;
use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\Period;
use App\Models\Subject;
use App\Models\TimetableEntry;
use App\Support\Timetable\Timetable;

it('refuses a lesson that clashes with the same teacher’s other school, then clears existing clashes', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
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
    ])->assertUnprocessable();

    inSchool($school, fn () => TimetableEntry::query()->create([
        'day' => 1, 'period_id' => $period->id, 'class_arm_id' => $arm->id, 'class_subject_id' => $maths->id,
    ]));

    expect(inSchool($school, fn () => Timetable::otherSchoolClashes($teacher->fresh())))->not->toBeEmpty();

    app(ResolveCrossSchoolClashes::class)->handle();

    expect(inSchool($school, fn () => Timetable::otherSchoolClashes($teacher->fresh())))->toBeEmpty();
});
