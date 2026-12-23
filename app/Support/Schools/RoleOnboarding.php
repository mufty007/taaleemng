<?php

namespace App\Support\Schools;

use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;

/**
 * Short first-login tips for each role. Schools can rewrite the copy in Settings.
 */
final class RoleOnboarding
{
    /**
     * @return array<string, array{title: string, steps: list<string>}>
     */
    public static function defaults(): array
    {
        return [
            SchoolRole::SchoolAdmin->value => [
                'title' => 'Welcome, school admin',
                'steps' => [
                    'Finish the setup checklist on your dashboard.',
                    'Invite the principal, bursar and teachers from Staff.',
                    'Check Settings for fee payouts and your Ta’aleem plan.',
                ],
            ],
            SchoolRole::Principal->value => [
                'title' => 'Welcome, principal',
                'steps' => [
                    'Review today’s registers and results on the dashboard.',
                    'Publish notices from the notice board when you need parents and staff to know something.',
                    'Open Classes to see each form teacher and their subjects.',
                ],
            ],
            SchoolRole::VicePrincipal->value => [
                'title' => 'Welcome, vice principal',
                'steps' => [
                    'Review registers, scores and lesson notes from the dashboard.',
                    'Approve lesson notes and schemes that teachers send in.',
                    'Post staff notices from the notice board.',
                ],
            ],
            SchoolRole::Bursar->value => [
                'title' => 'Welcome, bursar',
                'steps' => [
                    'Set fee items for this term under Fees.',
                    'Record payments as parents pay at the bursary.',
                    'Use Debtors to chase balances before exams.',
                ],
            ],
            SchoolRole::Teacher->value => [
                'title' => 'Welcome, teacher',
                'steps' => [
                    'Take today’s register for your form class.',
                    'Enter scores and set classwork from your subjects.',
                    'Check My timetable for today’s lessons.',
                ],
            ],
            SchoolRole::Parent->value => [
                'title' => 'Welcome, parent',
                'steps' => [
                    'Open each child’s card to see results, fees and attendance.',
                    'Pay open fees online when the school has payouts connected.',
                    'Read the notice board for school announcements.',
                ],
            ],
            SchoolRole::Student->value => [
                'title' => 'Welcome',
                'steps' => [
                    'Check Results when your class report is published.',
                    'Open My work for assignments and quizzes.',
                    'Use the notice board for exam timetables and school news.',
                ],
            ],
        ];
    }

    /**
     * @return array{title: string, steps: list<string>}|null
     */
    public static function for(User $user, School $school): ?array
    {
        $role = $user->getRoleNames()->first();

        if ($role === null || ! isset(self::defaults()[$role])) {
            return null;
        }

        $custom = is_array($school->role_onboarding[$role] ?? null) ? $school->role_onboarding[$role] : [];

        if (($custom['enabled'] ?? true) === false) {
            return null;
        }

        $default = self::defaults()[$role];
        $steps = $custom['steps'] ?? $default['steps'];

        // A subject teacher with no form class has no register to take.
        if ($role === SchoolRole::Teacher->value && ! isset($custom['steps']) && ! self::hasFormClass($user)) {
            $steps = [
                'Enter scores and set classwork from your subjects.',
                'Check My timetable for today’s lessons.',
                'Read the notice board for staff news.',
            ];
        }

        return [
            'title' => (string) ($custom['title'] ?? $default['title']),
            'steps' => array_values(array_filter(array_map('strval', $steps))),
        ];
    }

    /**
     * Whether to show the tour: once per person, not again in each school they join.
     */
    public static function shouldShow(User $user, ?Membership $membership): bool
    {
        return $membership !== null
            && $membership->onboarding_completed_at === null
            && ! $user->schools()->wherePivotNotNull('onboarding_completed_at')->exists();
    }

    private static function hasFormClass(User $user): bool
    {
        $staff = $user->staffRecord();

        return $staff !== null && ClassArm::query()->where('form_teacher_id', $staff->id)->exists();
    }
}
