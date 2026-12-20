<?php

namespace App\Actions\People;

use App\Actions\Platform\AddSchoolMember;
use App\Enums\SchoolRole;
use App\Models\Guardian;
use App\Models\User;
use App\Support\TemporaryPassword;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Str;

/**
 * Every parent on record gets a login, so Users & roles and the platform parent
 * count describe the same people.
 */
class EnsureGuardianLogin
{
    public function __construct(
        private CurrentSchool $currentSchool,
        private AddSchoolMember $addSchoolMember,
    ) {}

    public function handle(Guardian $guardian, ?string $password = null): User
    {
        $school = $this->currentSchool->getOrFail();
        $phone = User::normalisePhone($guardian->phone) ?? $guardian->phone;
        $email = filled($guardian->email) ? Str::lower($guardian->email) : null;

        if ($guardian->user_id !== null) {
            $user = User::query()->findOrFail($guardian->user_id);
            $this->addSchoolMember->handle($school, $user, SchoolRole::Parent);

            return $user;
        }

        $user = User::query()->where('phone', $phone)->first()
            ?? ($email ? User::query()->where('email', $email)->first() : null);

        if ($user === null) {
            $user = User::query()->create([
                'name' => trim($guardian->first_name.' '.$guardian->last_name),
                'phone' => $phone,
                'email' => $email,
                'password' => $password ?? TemporaryPassword::generate(),
            ]);
        }

        $guardian->update(['user_id' => $user->id]);
        $this->addSchoolMember->handle($school, $user, SchoolRole::Parent);

        return $user;
    }
}
