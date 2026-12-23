<?php

namespace App\Actions\People;

use App\Actions\Platform\SeedSchoolRoles;
use App\Enums\SchoolRole;
use App\Models\School;
use App\Models\User;
use App\Support\Messaging\StaffAlerts;
use App\Support\Permissions\VicePrincipalRights;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Turn the vice principal role on or off for one school, and keep role
 * permissions in step with the school's rights.
 */
class SetVicePrincipalRole
{
    public function __construct(
        private CurrentSchool $currentSchool,
        private SeedSchoolRoles $seedSchoolRoles,
        private ChangeMemberRole $changeMemberRole,
        private StaffAlerts $staffAlerts,
    ) {}

    /**
     * @return Collection<int, User>
     */
    public function vicePrincipals(School $school): Collection
    {
        $this->seedSchoolRoles->handle($school);

        return $this->currentSchool->run($school, fn () => User::role(SchoolRole::VicePrincipal->value)->orderBy('name')->get());
    }

    public function enable(School $school): void
    {
        if (! VicePrincipalRights::planAllows($school->plan)) {
            throw ValidationException::withMessages([
                'vice_principal_enabled' => 'Starter schools cannot turn on the vice principal role.',
            ]);
        }

        $school->update(['vice_principal_enabled' => true]);
        $this->seedSchoolRoles->handle($school->fresh());
        activity('people')->performedOn($school)->log('turned on the vice principal role');
    }

    public function disable(School $school, ?User $actor = null): void
    {
        $holders = $this->vicePrincipals($school);

        $names = $holders->pluck('name')->filter()->values();

        $this->currentSchool->run($school, function () use ($holders, $actor, $names): void {
            foreach ($holders as $user) {
                $this->changeMemberRole->handle($user, SchoolRole::Teacher, $actor);
            }

            if ($names->isNotEmpty()) {
                $this->staffAlerts->notifySchoolAdmins(
                    'Vice principal role is off',
                    'These staff are now Teachers: '.$names->join(', ').'.',
                );
            }
        });

        $school->update(['vice_principal_enabled' => false]);
        $this->seedSchoolRoles->handle($school->fresh());
        activity('people')->performedOn($school)->log('turned off the vice principal role');
    }

    /**
     * @param  array<string, bool>  $rights
     */
    public function saveRights(School $school, array $rights, User $actor): void
    {
        if (VicePrincipalRights::isVicePrincipal($actor)) {
            throw ValidationException::withMessages([
                'rights' => 'A vice principal cannot change their own rights.',
            ]);
        }

        $school->update(['vice_principal_rights' => VicePrincipalRights::fromInput($rights)]);
        $this->seedSchoolRoles->handle($school->fresh());
        activity('people')->performedOn($school)->causedBy($actor)->log('changed vice principal rights');
    }
}
