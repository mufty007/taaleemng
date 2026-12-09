<?php

namespace App\Support\People;

use App\Enums\StudentStatus;
use App\Models\Student;
use Illuminate\Validation\ValidationException;

/**
 * The "type a name or admission number" student field on quick-entry forms (exeats,
 * sickbay): the suggestions it offers, and the student a typed value points to.
 */
final class QuickStudentPicker
{
    /**
     * @return array<string, string> admission number => "Name · Class"
     */
    public static function options(): array
    {
        return Student::query()->where('status', StudentStatus::Active)
            ->with('currentEnrolment.classArm.level')
            ->orderBy('last_name')->orderBy('first_name')
            ->get()
            ->mapWithKeys(fn (Student $student) => [
                $student->admission_no => $student->fullName().($student->currentEnrolment?->classArm ? ' · '.$student->currentEnrolment->classArm->displayName() : ''),
            ])->all();
    }

    /**
     * The active student a typed value names: the admission number, or "admission number · name" from the list.
     */
    public static function resolve(string $typed, string $field = 'student'): Student
    {
        $admissionNo = trim(explode(' · ', $typed)[0]);

        return Student::query()->where('status', StudentStatus::Active)->where('admission_no', $admissionNo)->first()
            ?? throw ValidationException::withMessages([$field => 'Choose a student from the list, or type their admission number.']);
    }
}
