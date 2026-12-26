<?php

namespace App\Actions\Timetable;

use App\Models\ClassSubject;
use App\Models\Period;
use App\Models\School;
use App\Models\Staff;
use App\Models\TimetableEntry;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Timetable\Timetable;

/**
 * Move lessons that book the same teacher at two schools at once. A full class
 * swaps with another lesson in the same class rather than leaving a hole.
 *
 * A teacher with more lessons across their schools than there are periods in a week still
 * clashes after every move. Those lessons stay put unless the caller names the school whose
 * timetable gives way.
 */
class ResolveCrossSchoolClashes
{
    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * @return array{moved: int, removed: int, left: int, armIds: list<int>} armIds: classes that lost a lesson
     */
    public function handle(?School $givesWay = null): array
    {
        $moved = 0;
        $removed = 0;
        $left = 0;
        $armIds = [];

        foreach (School::query()->cursor() as $school) {
            $this->currentSchool->run($school, function () use ($school, $givesWay, &$moved, &$removed, &$armIds): void {
                foreach (Staff::query()->whereNotNull('user_id')->cursor() as $staff) {
                    foreach (Timetable::otherSchoolClashes($staff) as $clash) {
                        $entry = $clash['here']->fresh(['classSubject.teacher', 'period']);

                        // Gone, or already cleared by moving another lesson.
                        if ($entry?->classSubject === null || $entry->period === null
                            || Timetable::otherSchoolClash($entry->classSubject, $entry->day, $entry->period) === null) {
                            continue;
                        }

                        if ($this->relocate($entry) || $this->swap($entry)) {
                            $moved++;
                        } elseif ($givesWay?->is($school)) {
                            $entry->delete();
                            $removed++;
                            $armIds[$entry->class_arm_id] = $entry->class_arm_id;
                        }
                    }
                }
            });
        }

        foreach (School::query()->cursor() as $school) {
            $left += $this->currentSchool->run($school, fn (): int => Timetable::schoolClashes()->count());
        }

        // Both schools see the same clash, so each one was counted twice.
        return ['moved' => $moved, 'removed' => $removed, 'left' => intdiv($left, 2), 'armIds' => array_values($armIds)];
    }

    private function relocate(TimetableEntry $entry): bool
    {
        $classSubject = $entry->classSubject;

        if ($classSubject === null) {
            return false;
        }

        foreach ($this->openSlots($entry) as [$day, $period]) {
            if ($this->teacherIsFree($classSubject, $day, $period, $entry->id)) {
                $entry->update(['day' => $day, 'period_id' => $period->id]);

                return true;
            }
        }

        return false;
    }

    private function swap(TimetableEntry $entry): bool
    {
        $classSubject = $entry->classSubject;

        if ($classSubject === null) {
            return false;
        }

        $others = TimetableEntry::query()
            ->with(['classSubject.teacher', 'period'])
            ->where('class_arm_id', $entry->class_arm_id)
            ->where('id', '!=', $entry->id)
            ->get();

        foreach ($others as $other) {
            $herePeriod = $entry->period;
            $therePeriod = $other->period;

            if ($herePeriod === null || $therePeriod === null || $other->classSubject === null) {
                continue;
            }

            if (! $this->teacherIsFree($classSubject, $other->day, $therePeriod, $entry->id, $other->id)) {
                continue;
            }

            if (! $this->teacherIsFree($other->classSubject, $entry->day, $herePeriod, $entry->id, $other->id)) {
                continue;
            }

            $from = ['day' => $entry->day, 'period_id' => $entry->period_id];
            $to = ['day' => $other->day, 'period_id' => $other->period_id];
            $entry->update($to);
            $other->update($from);

            return true;
        }

        return false;
    }

    /**
     * @return list<array{0: int, 1: Period}>
     */
    private function openSlots(TimetableEntry $entry): array
    {
        $periods = Period::query()->where('kind', 'lesson')->orderBy('position')->get();
        $taken = TimetableEntry::query()->where('class_arm_id', $entry->class_arm_id)->get()
            ->mapWithKeys(fn (TimetableEntry $row) => ["{$row->day}-{$row->period_id}" => true]);
        $slots = [];

        foreach (array_keys(Period::DAYS) as $day) {
            foreach ($periods as $period) {
                if (! isset($taken["{$day}-{$period->id}"])) {
                    $slots[] = [$day, $period];
                }
            }
        }

        return $slots;
    }

    private function teacherIsFree(ClassSubject $classSubject, int $day, Period $period, int ...$ignoreIds): bool
    {
        $local = Timetable::clash($classSubject, $day, $period->id);

        if ($local !== null && ! in_array($local->id, $ignoreIds, true)) {
            return false;
        }

        return Timetable::otherSchoolClash($classSubject, $day, $period) === null;
    }
}
