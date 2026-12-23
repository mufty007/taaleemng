<?php

namespace App\Support\Reports;

use App\Enums\EnrolmentStatus;
use App\Enums\Gender;
use App\Models\AcademicSession;
use App\Models\Enrolment;
use App\Models\Staff;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A school census: enrolment by class and gender, staff headcount, and the
 * DNEMIS school code and each learner’s LIN.
 */
final class CensusReport implements SchoolReport
{
    /** @var EloquentCollection<int, Enrolment>|null */
    private ?EloquentCollection $enrolments = null;

    public function __construct(public readonly AcademicSession $session) {}

    public function periodLabel(): string
    {
        return $this->session->name.' session';
    }

    public function figures(): array
    {
        $onRoll = $this->enrolments()->reject(fn (Enrolment $enrolment) => $enrolment->status === EnrolmentStatus::Withdrawn);
        $school = app(CurrentSchool::class)->get();
        $classes = $onRoll
            ->groupBy(fn (Enrolment $enrolment) => $enrolment->classArm->id)
            ->map(function ($rows) {
                $arm = $rows->first()->classArm;

                return [
                    'class' => $arm->displayName(),
                    'boys' => $rows->filter(fn (Enrolment $enrolment) => $enrolment->student->gender === Gender::Male)->count(),
                    'girls' => $rows->filter(fn (Enrolment $enrolment) => $enrolment->student->gender === Gender::Female)->count(),
                    'total' => $rows->count(),
                    'sort' => EnrolmentReport::armSortKey($arm),
                ];
            })
            ->sortBy('sort')
            ->values();

        return [
            'session' => $this->session,
            'school' => $school,
            'stats' => [
                'on_roll' => $onRoll->count(),
                'boys' => $onRoll->filter(fn (Enrolment $enrolment) => $enrolment->student->gender === Gender::Male)->count(),
                'girls' => $onRoll->filter(fn (Enrolment $enrolment) => $enrolment->student->gender === Gender::Female)->count(),
                'with_lin' => $onRoll->filter(fn (Enrolment $enrolment) => filled($enrolment->student->lin))->count(),
                'without_lin' => $onRoll->filter(fn (Enrolment $enrolment) => blank($enrolment->student->lin))->count(),
                'staff' => Staff::query()->active()->count(),
            ],
            'classes' => $classes,
            'dnemis' => $school?->dnemis_code,
        ];
    }

    public function csv(): StreamedResponse
    {
        $school = app(CurrentSchool::class)->get();
        $rows = $this->enrolments()
            ->reject(fn (Enrolment $enrolment) => $enrolment->status === EnrolmentStatus::Withdrawn)
            ->sortBy(fn (Enrolment $enrolment) => EnrolmentReport::armSortKey($enrolment->classArm).' '.$enrolment->student->first_name.' '.$enrolment->student->last_name)
            ->map(function (Enrolment $enrolment) use ($school): array {
                $student = $enrolment->student;

                return [
                    $school?->dnemis_code,
                    $student->lin,
                    $student->admission_no,
                    $student->first_name,
                    $student->last_name,
                    $enrolment->classArm->displayName(),
                    $student->gender->label(),
                    $student->date_of_birth?->format('Y-m-d'),
                    $student->age(),
                    $student->state_of_origin,
                    $student->religion,
                ];
            });

        return CsvDownload::make(
            'census-'.str_replace('/', '-', $this->session->name).'.csv',
            ['DNEMIS school code', 'Learner LIN', 'Admission no.', 'First name', 'Surname', 'Class', 'Gender', 'Date of birth', 'Age', 'State of origin', 'Religion'],
            $rows,
        );
    }

    /**
     * @return EloquentCollection<int, Enrolment>
     */
    private function enrolments(): EloquentCollection
    {
        return $this->enrolments ??= Enrolment::query()
            ->where('academic_session_id', $this->session->id)
            ->whereHas('student')
            ->with(['student', 'classArm.level'])
            ->get();
    }
}
