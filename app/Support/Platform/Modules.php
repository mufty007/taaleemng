<?php

namespace App\Support\Platform;

use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Parts of Ta'aleem a super admin can switch on or off per school. Some are paid add-ons
 * (see App\Support\Billing\AddonCatalog): a school only has those while it pays for them.
 * Each module lists the route names it owns; a module a school doesn't have answers 403
 * on its pages and its menu items disappear.
 */
final class Modules
{
    /** @var array<string, string> */
    public const GROUPS = [
        'teaching' => 'Teaching',
        'people' => 'People',
        'communication' => 'Communication',
        'finance' => 'Finance',
        'school-life' => 'School life',
    ];

    /** @var array<string, array{label: string, description: string, group: string, icon: string, routes: list<string>}> */
    public const ALL = [
        'classwork' => ['label' => 'Classwork & CBT', 'description' => 'Assignments, quizzes and computer-based tests.', 'group' => 'teaching', 'icon' => 'monitor-check', 'routes' => ['school.classwork*', 'school.question-bank*', 'school.portal.classwork', 'school.portal.assignments*', 'school.portal.quizzes*']],
        'special-exams' => ['label' => 'Special exams', 'description' => 'WAEC, NECO, JAMB and BECE practice exams.', 'group' => 'teaching', 'icon' => 'award', 'routes' => ['school.special-exams*', 'school.portal.special-exams*']],
        'lesson-notes' => ['label' => 'Lesson notes', 'description' => 'Schemes of work and weekly lesson notes with review.', 'group' => 'teaching', 'icon' => 'notebook-text', 'routes' => ['school.lesson-notes*', 'school.schemes*']],
        'timetable' => ['label' => 'Timetables', 'description' => 'Class timetables and the exam timetable.', 'group' => 'teaching', 'icon' => 'calendar-days', 'routes' => ['school.timetable*', 'school.exams*']],
        'admissions' => ['label' => 'Admissions', 'description' => 'Online applications and entrance exams.', 'group' => 'people', 'icon' => 'user-plus', 'routes' => ['school.admissions*']],
        'behaviour' => ['label' => 'Behaviour', 'description' => 'Merits, incidents and notes to parents.', 'group' => 'people', 'icon' => 'shield-check', 'routes' => ['school.behaviour*']],
        'result-pins' => ['label' => 'Result checker PINs', 'description' => 'Scratch-card PINs families use to check results online.', 'group' => 'people', 'icon' => 'ticket', 'routes' => ['school.result-pins*']],
        'id-cards' => ['label' => 'ID cards', 'description' => 'Printable student and staff ID cards.', 'group' => 'people', 'icon' => 'id-card', 'routes' => ['school.id-cards*']],
        'staff-attendance' => ['label' => 'Staff attendance', 'description' => 'Daily sign-in register for staff.', 'group' => 'people', 'icon' => 'clock', 'routes' => ['school.attendance.staff*']],
        'chat' => ['label' => 'Staff chat', 'description' => 'Channels and direct messages for staff.', 'group' => 'communication', 'icon' => 'messages-square', 'routes' => ['school.chat*']],
        'web-page' => ['label' => 'School web page', 'description' => 'A public page about the school, with admissions, results and contacts.', 'group' => 'communication', 'icon' => 'globe', 'routes' => ['school.web-page*']],
        'inbox' => ['label' => 'Parent messages', 'description' => 'Parents write to the school from the portal; staff reply.', 'group' => 'communication', 'icon' => 'inbox', 'routes' => ['school.inbox*', 'school.portal.messages*']],
        'payroll' => ['label' => 'Payroll', 'description' => 'Monthly payroll and payslips.', 'group' => 'finance', 'icon' => 'banknote', 'routes' => ['school.payroll*', 'school.my-payslips*']],
        'online-payments' => ['label' => 'Online fee payment', 'description' => 'Parents pay fees by card, transfer or USSD.', 'group' => 'finance', 'icon' => 'credit-card', 'routes' => ['school.portal.invoices.pay', 'school.portal.children.pay']],
        'expenses' => ['label' => 'Expenses & cashflow', 'description' => 'Spending records and the money in and out.', 'group' => 'finance', 'icon' => 'trending-down', 'routes' => ['school.expenses*', 'school.cashflow*']],
        'inventory' => ['label' => 'Inventory', 'description' => 'Store, uniforms and books.', 'group' => 'finance', 'icon' => 'package', 'routes' => ['school.inventory*']],
        'library' => ['label' => 'Library', 'description' => 'Book catalogue, loans and returns.', 'group' => 'school-life', 'icon' => 'library', 'routes' => ['school.library*']],
        'hostel' => ['label' => 'Hostels', 'description' => 'Boarding houses, rooms and boarders.', 'group' => 'school-life', 'icon' => 'bed-double', 'routes' => ['school.hostels*']],
        'exeat' => ['label' => 'Exeats', 'description' => 'Leave passes: who collects a student, when they go and return.', 'group' => 'school-life', 'icon' => 'door-open', 'routes' => ['school.exeats*']],
        'sickbay' => ['label' => 'Sickbay', 'description' => 'Clinic visits, treatment and health notes.', 'group' => 'school-life', 'icon' => 'stethoscope', 'routes' => ['school.sickbay*']],
        'transport' => ['label' => 'School bus', 'description' => 'Bus routes, riders and manifests.', 'group' => 'school-life', 'icon' => 'bus', 'routes' => ['school.transport*']],
    ];

    /**
     * Modules grouped for display, in GROUPS order.
     *
     * @return array<string, array<string, array{label: string, description: string, group: string, icon: string, routes: list<string>}>>
     */
    public static function grouped(): array
    {
        return collect(self::GROUPS)
            ->map(fn (string $label, string $group) => array_filter(self::ALL, fn (array $module) => $module['group'] === $group))
            ->filter()
            ->all();
    }

    /**
     * The module this request's page belongs to that the school can't use, if any.
     */
    public static function blocking(School $school, Request $request): ?string
    {
        foreach ($school->modulesOff() as $key) {
            if (isset(self::ALL[$key]) && $request->routeIs(...self::ALL[$key]['routes'])) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Whether a route name belongs to a module the school can't use.
     */
    public static function hidesRoute(School $school, string $route): bool
    {
        foreach ($school->modulesOff() as $key) {
            foreach (self::ALL[$key]['routes'] ?? [] as $pattern) {
                if (Str::is($pattern, $route)) {
                    return true;
                }
            }
        }

        return false;
    }
}
