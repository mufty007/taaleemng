<?php

namespace App\Support\Permissions;

use App\Enums\Plan;
use App\Enums\SchoolRole;
use App\Models\School;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Validation\ValidationException;

/**
 * One set of vice principal rights for a school. Defaults follow the review;
 * the school admin can turn each right on or off. A right the Principal role
 * does not have cannot be granted.
 */
final class VicePrincipalRights
{
    public const MAX_VICE_PRINCIPALS = 3;

    /**
     * @return array<string, array{area: string, label: string, hint: string, default: bool, permissions: list<string>}>
     */
    public static function catalogue(): array
    {
        return [
            'see_reports' => [
                'area' => 'Reports',
                'label' => 'See academic, attendance and admissions reports',
                'hint' => 'Opens the Reports page for academic, attendance and admissions figures.',
                'default' => true,
                'permissions' => ['academics.manage', 'attendance.view', 'results.view', 'results.approve', 'students.view-all', 'admissions.manage'],
            ],
            'export_students' => [
                'area' => 'Reports',
                'label' => 'Export student personal data',
                'hint' => 'Lets them download student lists and personal details.',
                'default' => false,
                'permissions' => ['students.manage'],
            ],
            'see_scores' => [
                'area' => 'Scores',
                'label' => 'See scores and each teacher’s progress',
                'hint' => 'Opens score entry and broadsheets without changing marks.',
                'default' => true,
                'permissions' => ['results.view', 'results.approve'],
            ],
            'change_scores' => [
                'area' => 'Scores',
                'label' => 'Change a score',
                'hint' => 'Lets them enter or correct marks.',
                'default' => false,
                'permissions' => ['scores.enter'],
            ],
            'class_remarks' => [
                'area' => 'Results',
                'label' => 'Add class remarks on broadsheets',
                'hint' => 'Lets them write the class teacher remarks on report cards.',
                'default' => true,
                'permissions' => ['results.approve'],
            ],
            'publish_results' => [
                'area' => 'Results',
                'label' => 'Publish or unpublish results',
                'hint' => 'Lets them release results to parents, or hide them again.',
                'default' => false,
                'permissions' => ['results.publish'],
            ],
            'sign_report_cards' => [
                'area' => 'Results',
                'label' => 'Sign report cards',
                'hint' => 'Lets them add the vice principal signature on report cards.',
                'default' => false,
                'permissions' => ['results.approve'],
            ],
            'approve_lessons' => [
                'area' => 'Lesson notes',
                'label' => 'Approve lesson notes and schemes of work',
                'hint' => 'Lets them review and approve what teachers submit.',
                'default' => true,
                'permissions' => ['lessons.review', 'lessons.write'],
            ],
            'edit_timetable_period' => [
                'area' => 'Timetable',
                'label' => 'Edit one period at a time',
                'hint' => 'Lets them move a single lesson. Bulk rebuild stays off unless that right is on.',
                'default' => true,
                'permissions' => ['timetable.manage'],
            ],
            'bulk_timetable' => [
                'area' => 'Timetable',
                'label' => 'Use Rebuild all, Fill all classes or Clear',
                'hint' => 'Lets them rebuild or clear a whole class or the whole school.',
                'default' => false,
                'permissions' => ['timetable.manage'],
            ],
            'see_registers' => [
                'area' => 'Attendance',
                'label' => 'See all registers',
                'hint' => 'Opens every class register and the attendance reports.',
                'default' => true,
                'permissions' => ['attendance.view', 'attendance.take', 'students.view'],
            ],
            'open_locked_register' => [
                'area' => 'Attendance',
                'label' => 'Open a locked register',
                'hint' => 'Lets them reopen a register after the term has ended.',
                'default' => false,
                'permissions' => [],
            ],
            'record_incidents' => [
                'area' => 'Behaviour',
                'label' => 'Record incidents and approve exeats',
                'hint' => 'Lets them log behaviour and sign students out.',
                'default' => true,
                'permissions' => ['behaviour.record', 'exeat.manage'],
            ],
            'approve_suspension' => [
                'area' => 'Behaviour',
                'label' => 'Approve a suspension',
                'hint' => 'Lets them record a suspension.',
                'default' => false,
                'permissions' => ['behaviour.manage'],
            ],
            'notices_staff' => [
                'area' => 'Notices',
                'label' => 'Post notices to staff',
                'hint' => 'Lets them pin and post notices meant for staff.',
                'default' => true,
                'permissions' => [],
            ],
            'notices_parents' => [
                'area' => 'Notices',
                'label' => 'Post notices to all parents',
                'hint' => 'Lets them post notices to parents, students or everyone.',
                'default' => false,
                'permissions' => [],
            ],
            'see_fees' => [
                'area' => 'Money',
                'label' => 'See fees, payments and debtors',
                'hint' => 'Opens invoices, payments, debtors and cashflow.',
                'default' => false,
                'permissions' => ['finance.view'],
            ],
            'see_payroll' => [
                'area' => 'Money',
                'label' => 'See payroll and payslips',
                'hint' => 'Opens payroll runs and payslips.',
                'default' => false,
                'permissions' => ['payroll.manage'],
            ],
            'staff_records' => [
                'area' => 'Staff',
                'label' => 'See or edit staff records',
                'hint' => 'Opens the staff list and staff records.',
                'default' => false,
                'permissions' => ['staff.view', 'staff.manage'],
            ],
            'users_settings' => [
                'area' => 'System',
                'label' => 'Manage users, roles and settings',
                'hint' => 'Opens Users & roles and school settings.',
                'default' => false,
                'permissions' => ['users.manage', 'school.manage'],
            ],
        ];
    }

    /**
     * @return array<string, bool>
     */
    public static function defaults(): array
    {
        return collect(self::catalogue())->map(fn (array $right): bool => $right['default'])->all();
    }

    public static function planAllows(Plan $plan): bool
    {
        return $plan !== Plan::Basic;
    }

    public static function principalHas(string $key): bool
    {
        $permissions = self::catalogue()[$key]['permissions'] ?? [];

        return $permissions === [] || array_diff($permissions, PermissionCatalogue::forRole(SchoolRole::Principal)) === [];
    }

    public static function enabled(?School $school = null): bool
    {
        $school ??= app(CurrentSchool::class)->get();

        return $school !== null
            && $school->vice_principal_enabled
            && self::planAllows($school->plan);
    }

    /**
     * @return array<string, bool>
     */
    public static function forSchool(?School $school = null): array
    {
        $school ??= app(CurrentSchool::class)->get();
        $saved = is_array($school?->vice_principal_rights) ? $school->vice_principal_rights : [];
        $rights = self::defaults();

        foreach ($rights as $key => $default) {
            if (array_key_exists($key, $saved)) {
                $rights[$key] = (bool) $saved[$key];
            }
        }

        return self::withinPrincipal($rights);
    }

    public static function allows(User $user, string $right): bool
    {
        if (! $user->hasRole(SchoolRole::VicePrincipal->value)) {
            return true;
        }

        if (! self::enabled()) {
            return false;
        }

        return self::forSchool()[$right] ?? false;
    }

    public static function isVicePrincipal(User $user): bool
    {
        return $user->hasRole(SchoolRole::VicePrincipal->value);
    }

    public static function guardAssignment(User $user): void
    {
        if (! self::enabled()) {
            throw ValidationException::withMessages([
                'role' => 'The vice principal role is not turned on for this school.',
            ]);
        }

        $already = User::role(SchoolRole::VicePrincipal->value)->whereKeyNot($user->id)->count();

        if ($already >= self::MAX_VICE_PRINCIPALS) {
            throw ValidationException::withMessages([
                'role' => 'A school can have up to 3 vice principals.',
            ]);
        }
    }

    /**
     * @return list<string>
     */
    public static function permissions(?School $school = null): array
    {
        $school ??= app(CurrentSchool::class)->get();

        if ($school === null || ! self::enabled($school)) {
            return [];
        }

        $granted = [];

        foreach (self::forSchool($school) as $key => $on) {
            if ($on) {
                $granted = [...$granted, ...self::catalogue()[$key]['permissions']];
            }
        }

        $principal = PermissionCatalogue::forRole(SchoolRole::Principal);

        return array_values(array_unique(array_intersect($granted, $principal)));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, bool>
     */
    public static function fromInput(array $input): array
    {
        $rights = [];

        foreach (self::catalogue() as $key => $right) {
            $rights[$key] = filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        return self::withinPrincipal($rights);
    }

    /**
     * @param  array<string, bool>  $rights
     * @return array<string, bool>
     */
    private static function withinPrincipal(array $rights): array
    {
        $principal = PermissionCatalogue::forRole(SchoolRole::Principal);

        foreach (self::catalogue() as $key => $right) {
            if ($right['permissions'] !== [] && array_diff($right['permissions'], $principal) !== []) {
                $rights[$key] = false;
            }
        }

        return $rights;
    }
}
