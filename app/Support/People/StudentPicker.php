<?php

namespace App\Support\People;

use App\Models\Student;
use App\Models\User;
use App\Support\Reports\EnrolmentReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Students on roll that a staff member can see, grouped by class for a <select> with
 * <optgroup>s: class name => [student ulid => "Surname, First names"].
 */
final class StudentPicker
{
    /**
     * @param  (callable(Builder<Student>): mixed)|null  $filter  narrows the students (its return value is not used)
     * @return Collection<string, array<string, string>>
     */
    public static function options(User $user, ?callable $filter = null): Collection
    {
        $staff = $user->staffRecord();

        return Student::query()
            ->with('currentEnrolment.classArm.level')
            ->whereHas('currentEnrolment')
            ->when(! $user->can('students.view-all'), fn (Builder $query) => $query->inClassArms($staff?->classArmIds() ?? []))
            ->when($filter, fn (Builder $query) => $filter($query))
            ->get()
            ->sortBy(fn (Student $student) => EnrolmentReport::armSortKey($student->currentEnrolment->classArm).' '.$student->registerName())
            ->groupBy(fn (Student $student) => $student->currentEnrolment->classArm->displayName())
            ->map(fn (Collection $group) => $group->mapWithKeys(fn (Student $student) => [$student->ulid => $student->registerName()])->all());
    }
}
