<?php

namespace App\Console\Commands;

use App\Actions\People\EnsureGuardianLogin;
use App\Models\Guardian;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('taaleem:link-guardian-logins')]
#[Description('Give every parent on record a login, so school and platform parent counts agree')]
class LinkGuardianLogins extends Command
{
    public function handle(CurrentSchool $currentSchool, EnsureGuardianLogin $ensureGuardianLogin): int
    {
        $linked = 0;

        foreach (School::query()->cursor() as $school) {
            $currentSchool->run($school, function () use ($ensureGuardianLogin, &$linked): void {
                foreach (Guardian::query()->whereNull('user_id')->cursor() as $guardian) {
                    $ensureGuardianLogin->handle($guardian);
                    $linked++;
                }
            });
        }

        $this->info($linked === 0 ? 'Every parent on record already has a login.' : "Linked {$linked} parent logins.");

        return self::SUCCESS;
    }
}
