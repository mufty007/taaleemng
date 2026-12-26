<?php

use App\Actions\Timetable\ResolveCrossSchoolClashes;
use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\Period;
use App\Models\School;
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

it('only removes lessons that cannot be moved from the school it is told to', function () {
    $full = schoolWithStructure(['slug' => 'greenfield']);
    $other = schoolWithStructure(['slug' => 'alnoor']);
    $book = function (School $school, array $slots): void {
        $teacher = staffOf($school, SchoolRole::Teacher, ['email' => 'sani@teachers.test']);
        enrol($school, 'JSS 1', 'A');
        $this->actingAs(memberOf($school, SchoolRole::Principal))->post(route('school.timetable.periods.defaults', $school));

        inSchool($school, function () use ($teacher, $slots) {
            $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
            $arm->classSubjects()->update(['teacher_id' => $teacher->id]);
            $periods = Period::query()->where('kind', 'lesson')->orderBy('position')->get();

            foreach ($slots as [$day, $index]) {
                TimetableEntry::query()->create(['day' => $day, 'period_id' => $periods[$index]->id, 'class_arm_id' => $arm->id, 'class_subject_id' => $arm->classSubjects()->value('id')]);
            }
        });
    };
    // Every period of the week at one school, and two lessons at the other.
    $book($full, collect(range(1, 5))->crossJoin(range(0, 7))->all());
    $book($other, [[1, 0], [2, 3]]);
    $lessons = fn (School $school): int => inSchool($school, fn () => TimetableEntry::query()->count());

    $this->artisan('taaleem:resolve-cross-school-clashes')->expectsOutputToContain('2 clashes left')->assertSuccessful();
    expect($lessons($full))->toBe(40)->and($lessons($other))->toBe(2);

    $this->artisan('taaleem:resolve-cross-school-clashes', ['--remove-from' => 'nowhere'])->assertFailed();

    $this->artisan('taaleem:resolve-cross-school-clashes', ['--remove-from' => 'alnoor'])->expectsOutputToContain('0 clashes left')->assertSuccessful();
    expect($lessons($full))->toBe(40)->and($lessons($other))->toBe(0);
});
