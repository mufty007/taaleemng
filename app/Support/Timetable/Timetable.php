<?php

namespace App\Support\Timetable;

use App\Enums\SubjectCategory;
use App\Models\ClassArm;
use App\Models\ClassSubject;
use App\Models\Period;
use App\Models\Staff;
use App\Models\TimetableEntry;
use Illuminate\Support\Collection;

/**
 * Reading the timetable: the bell schedule, a class's or a teacher's week as a
 * grid, today's lessons, and whether a teacher is already teaching elsewhere.
 */
final class Timetable
{
    /**
     * @return Collection<int, Period>
     */
    public static function periods(): Collection
    {
        return Period::query()->orderBy('position')->orderBy('starts_at')->get();
    }

    /**
     * @return Collection<int, TimetableEntry>
     */
    public static function forClass(ClassArm $arm): Collection
    {
        return TimetableEntry::query()
            ->with(['classSubject.subject', 'classSubject.teacher'])
            ->where('class_arm_id', $arm->id)
            ->get();
    }

    /**
     * @return Collection<int, TimetableEntry>
     */
    public static function forTeacher(Staff $staff): Collection
    {
        return TimetableEntry::query()
            ->with(['classSubject.subject', 'classArm.level'])
            ->whereHas('classSubject', fn ($query) => $query->where('teacher_id', $staff->id))
            ->get();
    }

    /**
     * Entries arranged as [period id][day] => entry.
     *
     * @param  Collection<int, TimetableEntry>  $entries
     * @return array<int, array<int, TimetableEntry>>
     */
    public static function grid(Collection $entries): array
    {
        $grid = [];

        foreach ($entries as $entry) {
            $grid[$entry->period_id][$entry->day] = $entry;
        }

        return $grid;
    }

    /**
     * Today's lessons in period order, with the period loaded.
     *
     * @param  Collection<int, TimetableEntry>  $entries
     * @return Collection<int, TimetableEntry>
     */
    public static function today(Collection $entries): Collection
    {
        $day = now()->dayOfWeekIso;

        return $entries->where('day', $day)
            ->each(fn (TimetableEntry $entry) => $entry->loadMissing('period'))
            ->sortBy(fn (TimetableEntry $entry) => sprintf('%05d', $entry->period->position))
            ->values();
    }

    /**
     * The lesson the class subject's teacher already has in another class at that time, if any.
     */
    public static function clash(ClassSubject $classSubject, int $day, int $periodId): ?TimetableEntry
    {
        if ($classSubject->teacher_id === null) {
            return null;
        }

        return TimetableEntry::query()
            ->with('classArm.level')
            ->where('day', $day)
            ->where('period_id', $periodId)
            ->where('class_arm_id', '!=', $classSubject->class_arm_id)
            ->whereHas('classSubject', fn ($query) => $query->where('teacher_id', $classSubject->teacher_id))
            ->first();
    }

    /**
     * A lesson this teacher already has at another school whose clock time overlaps this period.
     *
     * @return array{school: string, class: string, starts_at: string, ends_at: string}|null
     */
    public static function otherSchoolClash(ClassSubject $classSubject, int $day, Period $period): ?array
    {
        $teacher = $classSubject->teacher;

        if ($teacher === null || $teacher->user_id === null) {
            return null;
        }

        $otherStaffIds = Staff::query()->withoutGlobalScopes()
            ->where('user_id', $teacher->user_id)
            ->where('school_id', '!=', $teacher->school_id)
            ->whereNull('deleted_at')
            ->pluck('id');

        if ($otherStaffIds->isEmpty()) {
            return null;
        }

        $match = TimetableEntry::query()->withoutGlobalScopes()
            ->with([
                'period' => fn ($query) => $query->withoutGlobalScopes(),
                'classArm' => fn ($query) => $query->withoutGlobalScopes()->with(['level' => fn ($query) => $query->withoutGlobalScopes()]),
                'school',
            ])
            ->where('day', $day)
            ->whereHas('classSubject', fn ($query) => $query->withoutGlobalScopes()->whereIn('teacher_id', $otherStaffIds))
            ->get()
            ->first(fn (TimetableEntry $there) => $there->period !== null
                && $there->period->starts_at < $period->ends_at
                && $period->starts_at < $there->period->ends_at);

        if ($match === null) {
            return null;
        }

        return [
            'school' => (string) $match->school?->name,
            'class' => $match->classArm?->displayName() ?? '',
            'starts_at' => (string) $match->period->starts_at,
            'ends_at' => (string) $match->period->ends_at,
        ];
    }

    /**
     * Where a teacher who also works at other schools on Ta'aleem is booked there at the same
     * time as here: same weekday, overlapping lesson times. Each school keeps its own bell
     * times, so periods are compared by the clock, not by number.
     *
     * @param  Collection<int, TimetableEntry>|null  $entries  this school's lessons for the teacher
     * @return Collection<int, array{day: int, here: TimetableEntry, school: string, starts_at: string, ends_at: string, class: string}>
     */
    public static function otherSchoolClashes(Staff $staff, ?Collection $entries = null): Collection
    {
        if ($staff->user_id === null) {
            return collect();
        }

        $otherStaffIds = Staff::query()->withoutGlobalScopes()
            ->where('user_id', $staff->user_id)
            ->where('school_id', '!=', $staff->school_id)
            ->whereNull('deleted_at')
            ->pluck('id');

        if ($otherStaffIds->isEmpty()) {
            return collect();
        }

        $elsewhere = TimetableEntry::query()->withoutGlobalScopes()
            ->with([
                'period' => fn ($query) => $query->withoutGlobalScopes(),
                'classArm' => fn ($query) => $query->withoutGlobalScopes()->with(['level' => fn ($query) => $query->withoutGlobalScopes()]),
                'classSubject' => fn ($query) => $query->withoutGlobalScopes(),
                'school',
            ])
            ->whereHas('classSubject', fn ($query) => $query->withoutGlobalScopes()->whereIn('teacher_id', $otherStaffIds))
            ->get();

        $entries = ($entries ?? self::forTeacher($staff))->each(fn (TimetableEntry $entry) => $entry->loadMissing('period'));

        return $entries->flatMap(fn (TimetableEntry $here) => $elsewhere
            ->filter(fn (TimetableEntry $there) => $there->day === $here->day
                && $there->period !== null
                && $there->period->starts_at < $here->period->ends_at
                && $here->period->starts_at < $there->period->ends_at)
            ->map(fn (TimetableEntry $there) => [
                'day' => $here->day,
                'here' => $here,
                'school' => (string) $there->school?->name,
                'starts_at' => $there->period->starts_at,
                'ends_at' => $there->period->ends_at,
                'class' => $there->classArm?->displayName() ?? '',
            ]))
            ->sortBy(fn (array $clash) => sprintf('%d-%s', $clash['day'], $clash['here']->period->starts_at))
            ->values();
    }

    /**
     * How many lessons a week a subject usually gets.
     */
    public static function weeklyTarget(ClassSubject $classSubject): int
    {
        return match (true) {
            in_array($classSubject->subject->code, ['ENG', 'MTH'], true) => 5,
            in_array($classSubject->subject->code, ['QUR', 'ARB'], true) => 4,
            $classSubject->subject->category === SubjectCategory::Core => 3,
            $classSubject->subject->category === SubjectCategory::Elective => 3,
            default => 2,
        };
    }
}
