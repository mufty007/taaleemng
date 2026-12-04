<?php

namespace App\Enums;

/**
 * What the school did about an incident.
 */
enum BehaviourAction: string
{
    case Warning = 'warning';
    case Detention = 'detention';
    case ParentsInvited = 'parents_invited';
    case Suspension = 'suspension';
    case Exclusion = 'exclusion';

    public function label(): string
    {
        return match ($this) {
            self::Warning => 'Warned',
            self::Detention => 'Detention',
            self::ParentsInvited => 'Parents invited to school',
            self::Suspension => 'Suspended',
            self::Exclusion => 'Excluded',
        };
    }

    /**
     * Only staff who manage behaviour (principal, head teacher, school admin) can suspend or exclude.
     */
    public function needsManager(): bool
    {
        return $this === self::Suspension || $this === self::Exclusion;
    }

    /**
     * @return array<string, string>
     */
    public static function options(bool $manager): array
    {
        return collect(self::cases())
            ->reject(fn (self $action) => $action->needsManager() && ! $manager)
            ->mapWithKeys(fn (self $action) => [$action->value => $action->label()])
            ->all();
    }
}
