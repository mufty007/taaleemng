<?php

namespace App\Support\Navigation;

use App\Models\User;
use App\Support\Billing\AddonCatalog;
use App\Support\Chat\Chat;
use App\Support\Inbox\Inbox;
use App\Support\Platform\Modules;
use App\Support\Platform\ViewAs;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Sidebar for the school app, grouped by module.
 *
 * Modules that are not built yet have no route; they are listed with a "Soon"
 * badge so the shape of the product is visible while it is being built.
 * Parents and students get a short portal menu instead.
 */
final class SchoolNavigation
{
    /**
     * @return list<array{label: string, items: list<array{label: string, icon: string, route: ?string, active: bool}>}>
     */
    public static function for(User $user): array
    {
        if (! $user->isStaffInCurrentSchool() && ! $user->is_platform_admin) {
            return self::build(self::portalGroups($user), $user);
        }

        $groups = [
            'Overview' => [
                ['Dashboard', 'layout-dashboard', 'school.dashboard', null, 'school.dashboard'],
                ['Notice board', 'megaphone', 'school.announcements.index', null, 'school.announcements.*'],
                ['Staff chat', 'messages-square', 'school.chat.index', 'chat.use', 'school.chat.*'],
                ['Parent messages', 'inbox', 'school.inbox.index', 'inbox.access', 'school.inbox.*'],
            ],
            'Academics' => [
                ['Sessions & Terms', 'calendar-range', 'school.sessions.index', 'academics.manage', 'school.sessions.*'],
                ['Classes', 'layers', 'school.classes.index', 'students.view', 'school.classes.*'],
                ['Subjects', 'book-open', 'school.subjects.index', 'academics.manage', 'school.subjects.*'],
                ['Promotion', 'trending-up', 'school.promotion.index', 'academics.manage', 'school.promotion.*'],
                ['Timetable', 'calendar-days', 'school.timetable.index', null, 'school.timetable.*'],
                ['Exam timetable', 'calendar-clock', 'school.exams.index', null, 'school.exams.*'],
                ['Attendance', 'clipboard-check', 'school.attendance.index', 'attendance.take', 'school.attendance.*'],
                ['Lesson notes', 'notebook-text', 'school.lesson-notes.index', 'lessons.access', 'school.lesson-notes.*'],
                ['Scheme of work', 'list-ordered', 'school.schemes.index', 'lessons.access', 'school.schemes.*'],
            ],
            'People' => [
                ['Students', 'graduation-cap', 'school.students.index', 'students.view', 'school.students.*'],
                ['Staff', 'briefcase', 'school.staff.index', 'staff.view', 'school.staff.*'],
                ['Admissions', 'user-plus', 'school.admissions.index', 'admissions.manage', 'school.admissions.*'],
                ['Behaviour', 'shield-check', 'school.behaviour.index', 'behaviour.record', 'school.behaviour.*'],
                ['ID cards', 'id-card', 'school.id-cards.index', 'students.manage', 'school.id-cards.*'],
            ],
            'Results' => [
                ['Score entry', 'file-pen-line', 'school.scores.index', 'scores.enter', 'school.scores.*'],
                ['Results & broadsheets', 'file-text', 'school.results.index', 'results.view', 'school.results.*'],
                ['Classwork & CBT', 'monitor-check', 'school.classwork.index', 'classwork.access', 'school.classwork.*'],
                ['Question bank', 'library-big', 'school.question-bank.index', 'cbt.manage', 'school.question-bank.*'],
                ['Special exams', 'award', 'school.special-exams.index', 'academics.manage', 'school.special-exams.*'],
                ['Result checker PINs', 'ticket', 'school.result-pins.index', 'result-pins.manage', 'school.result-pins.*'],
            ],
            'Finance' => [
                ['Invoices', 'receipt-text', 'school.invoices.index', 'finance.view', 'school.invoices.*'],
                ['Payments', 'banknote-arrow-down', 'school.payments.index', 'finance.view', 'school.payments.*'],
                ['Debtors', 'hand-coins', 'school.debtors.index', 'finance.view', 'school.debtors.*'],
                ['Fee setup', 'settings-2', 'school.fees.setup', 'fees.manage', 'school.fees.*'],
                ['Discounts & scholarships', 'badge-percent', 'school.concessions.index', 'fees.manage', 'school.concessions.*'],
                ['Expenses', 'trending-down', 'school.expenses.index', 'finance.view', 'school.expenses.*'],
                ['Cashflow', 'wallet', 'school.cashflow.index', 'finance.view', 'school.cashflow.*'],
                ['Payroll', 'banknote', 'school.payroll.index', 'payroll.manage', 'school.payroll.*'],
                ['Inventory', 'package', 'school.inventory.index', 'inventory.manage', 'school.inventory.*'],
            ],
            'School life' => [
                ['Library', 'library', 'school.library.index', 'library.manage', 'school.library.*'],
                ['Hostels', 'bed-double', 'school.hostels.index', 'hostel.manage', 'school.hostels.*'],
                ['School bus', 'bus', 'school.transport.index', 'transport.manage', 'school.transport.*'],
                ['Exeats', 'door-open', 'school.exeats.index', 'exeat.manage', 'school.exeats.*'],
                ['Sickbay', 'stethoscope', 'school.sickbay.index', 'sickbay.manage', 'school.sickbay.*'],
            ],
            'System' => [
                ['School information', 'school', 'school.profile.edit', 'school.manage', 'school.profile.*'],
                ['Web page', 'globe', 'school.web-page.edit', 'school.manage', 'school.web-page.*'],
                ['Reports', 'bar-chart-3', 'school.reports.index', 'view-reports', 'school.reports.*'],

                ['Users & roles', 'users-round', 'school.members.index', 'users.manage', 'school.members.*'],
                ['Activity log', 'history', 'school.activity.index', 'activity.view', 'school.activity.*'],
                ['Settings', 'settings', 'school.settings.edit', 'school.manage', 'school.settings.*'],
            ],

        ];

        // A teacher who is also a parent at the same school.
        if ($user->guardianRecord()) {
            $groups['Overview'][] = ['My children', 'baby', 'school.portal', null, 'school.portal|school.portal.child|school.portal.invoices*'];
            $groups['Overview'][] = ['Messages to school', 'message-circle', 'school.portal.messages.index', null, 'school.portal.messages*'];
        }

        return self::build($groups, $user);
    }

    /**
     * The tab bar along the bottom of a phone screen: home, the few pages this role
     * opens every day, and (in the layout) a button for the full menu.
     *
     * @return list<array{label: string, icon: string, route: string, active: bool}>
     */
    public static function tabs(User $user): array
    {
        $available = [];

        foreach (self::for($user) as $group) {
            foreach ($group['items'] as $item) {
                if ($item['route'] !== null) {
                    $available[$item['route']] ??= $item;
                }
            }
        }

        $preferred = match (true) {
            ! $user->isStaffInCurrentSchool() && ! $user->is_platform_admin => [
                'school.portal' => 'Home', 'school.portal.classwork' => 'My work', 'school.portal.messages.index' => 'Messages', 'school.announcements.index' => 'Notices',
            ],
            ! $user->can('students.view-all') => [
                'school.dashboard' => 'Home', 'school.attendance.index' => 'Register', 'school.scores.index' => 'Scores', 'school.classwork.index' => 'Classwork',
            ],
            $user->can('inventory.manage') && ! $user->can('academics.manage') && ! $user->can('finance.view') => [
                'school.dashboard' => 'Home', 'school.inventory.index' => 'Stock', 'school.students.index' => 'Students', 'school.reports.index' => 'Reports',
            ],
            $user->can('finance.view') && ! $user->can('academics.manage') => [
                'school.dashboard' => 'Home', 'school.payments.index' => 'Payments', 'school.debtors.index' => 'Debtors', 'school.invoices.index' => 'Invoices',
            ],
            default => [
                'school.dashboard' => 'Home', 'school.students.index' => 'Students', 'school.attendance.index' => 'Attendance', 'school.reports.index' => 'Reports',
            ],
        };

        $tabs = [];

        foreach ($preferred as $route => $label) {
            if (isset($available[$route])) {
                $tabs[] = ['label' => $label, 'icon' => $available[$route]['icon'], 'route' => $route, 'active' => $available[$route]['active']];
            }
        }

        return $tabs;
    }

    /**
     * @return array<string, list<array{0: string, 1: string, 2: ?string, 3: ?string, 4: ?string}>>
     */
    private static function portalGroups(User $user): array
    {
        if ($user->guardianRecord()) {
            return ['Family' => [
                ['My children', 'users', 'school.portal', null, 'school.portal|school.portal.child|school.portal.invoices*'],
                ['Messages', 'message-circle', 'school.portal.messages.index', null, 'school.portal.messages*'],
                ['Notice board', 'megaphone', 'school.announcements.index', null, 'school.announcements.*'],
            ]];
        }

        return [
            'My school' => [
                ['My day', 'sun', 'school.portal', null, 'school.portal'],
                ['My work', 'notebook-pen', 'school.portal.classwork', null, 'school.portal.classwork'],
                ['Notice board', 'megaphone', 'school.announcements.index', null, 'school.announcements.*'],
            ],
        ];
    }

    /**
     * Unread chat, parents' messages waiting for a reply, or school replies a parent hasn't
     * opened. None while support is viewing as this person.
     */
    private static function badge(?string $route, User $user): int
    {
        if (ViewAs::active()) {
            return 0;
        }

        return match ($route) {
            'school.chat.index' => app(Chat::class)->unreadTotal($user),
            'school.inbox.index' => app(Inbox::class)->awaiting($user),
            'school.portal.messages.index' => app(Inbox::class)->unreadForFamily($user),
            default => 0,
        };
    }

    /**
     * @param  array<string, list<array{0: string, 1: string, 2: ?string, 3: ?string, 4: ?string}>>  $groups
     * @return list<array{label: string, items: list<array{label: string, icon: string, route: ?string, active: bool, badge: int, addon: bool}>}>
     */
    private static function build(array $groups, User $user): array
    {
        $navigation = [];

        $school = app(CurrentSchool::class)->get();

        // School admins still see paid add-ons the school hasn't got, marked, so they can add them.
        $locked = fn (array $item): bool => $school !== null && $item[2] !== null && Modules::hidesRoute($school, $item[2]);
        $offered = fn (array $item): bool => $user->can('school.manage') && collect(AddonCatalog::keys())
            ->contains(fn (string $module) => ! in_array($module, $school->disabled_modules ?? [], true)
                && Str::is(Modules::ALL[$module]['routes'], $item[2]));

        foreach ($groups as $label => $items) {
            $visible = array_values(array_filter(
                $items,
                fn (array $item): bool => ($item[3] === null || $user->can($item[3]))
                    && (! $locked($item) || $offered($item)),
            ));

            if ($visible === []) {
                continue;
            }

            $navigation[] = [
                'label' => $label,
                'items' => array_map(fn (array $item): array => [
                    'label' => $item[0],
                    'icon' => $item[1],
                    'route' => $item[2],
                    'active' => $item[4] !== null && Route::is(...explode('|', $item[4])),
                    'badge' => self::badge($item[2], $user),
                    'addon' => $locked($item),
                ], $visible),
            ];
        }

        return $navigation;
    }
}
