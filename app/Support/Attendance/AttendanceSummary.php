<?php

namespace App\Support\Attendance;

use App\Models\AttendanceRecord;
use App\Models\Enrolment;
use App\Models\Term;
use App\Models\TermReport;
use Illuminate\Support\Collection;

/**
 * Term totals from the register: how many days each student was marked, and how.
 */
final class AttendanceSummary
{
    /**
     * @param  list<int>  $enrolmentIds
     * @return array<int, array{days: int, present: int, late: int, absent: int, excused: int, rate: int|null}> by enrolment id
     */
    public static function forTerm(Term $term, array $enrolmentIds): array
    {
        $counts = AttendanceRecord::query()
            ->where('term_id', $term->id)
            ->whereIn('enrolment_id', $enrolmentIds)
            ->selectRaw('enrolment_id, status, count(*) as total')
            ->groupBy('enrolment_id', 'status')
            ->get();

        $summary = [];

        foreach ($enrolmentIds as $enrolmentId) {
            $summary[$enrolmentId] = ['days' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'rate' => null];
        }

        foreach ($counts as $row) {
            $status = $row->status;
            $summary[$row->enrolment_id][$status->value] = (int) $row->getAttribute('total');
            $summary[$row->enrolment_id]['days'] += (int) $row->getAttribute('total');
        }

        foreach ($summary as $enrolmentId => $row) {
            $summary[$enrolmentId]['rate'] = $row['days'] === 0 ? null : (int) round(($row['present'] + $row['late']) / $row['days'] * 100);
        }

        return $summary;
    }

    /**
     * The attendance a parent, a student and the report card all see. The class register is the
     * source once it has been taken for the student this term; the figures typed on the remarks
     * page (times present, out of the term's school days) are used only when it hasn't.
     *
     * @param  Collection<int, Enrolment>  $enrolments
     * @return array<int, array{opened: int|null, present: int|null, absent: int|null, rate: int|null, fromRegister: bool}> by enrolment id
     */
    public static function forReports(Term $term, Collection $enrolments): array
    {
        $ids = $enrolments->pluck('id')->all();
        $register = self::forTerm($term, $ids);
        $typed = TermReport::query()->where('term_id', $term->id)->whereIn('enrolment_id', $ids)->pluck('days_present', 'enrolment_id');
        $classDays = AttendanceRecord::query()
            ->where('term_id', $term->id)
            ->whereIn('class_arm_id', $enrolments->pluck('class_arm_id')->unique()->all())
            ->selectRaw('class_arm_id, count(distinct date) as days')
            ->groupBy('class_arm_id')
            ->pluck('days', 'class_arm_id');

        $summary = [];

        foreach ($enrolments as $enrolment) {
            $row = $register[$enrolment->id];
            $fromRegister = $row['days'] > 0;
            $opened = $fromRegister ? max((int) ($classDays[$enrolment->class_arm_id] ?? 0), $row['days']) : $term->school_days;
            $present = $fromRegister ? $row['present'] + $row['late'] : $typed[$enrolment->id] ?? null;

            $summary[$enrolment->id] = [
                'opened' => $opened,
                'present' => $present,
                'absent' => $opened !== null && $present !== null ? max(0, $opened - $present) : null,
                'rate' => $opened && $present !== null ? (int) round(min($present, $opened) / $opened * 100) : null,
                'fromRegister' => $fromRegister,
            ];
        }

        return $summary;
    }

    /**
     * Distinct days the class register was taken this term.
     */
    public static function daysTaken(Term $term, int $classArmId): int
    {
        return AttendanceRecord::query()->where('term_id', $term->id)->where('class_arm_id', $classArmId)->distinct()->count('date');
    }
}
