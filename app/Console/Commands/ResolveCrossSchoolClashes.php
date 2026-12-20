<?php

namespace App\Console\Commands;

use App\Actions\Timetable\AutofillTimetable;
use App\Actions\Timetable\ResolveCrossSchoolClashes as ResolveClashes;
use App\Models\ClassArm;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('taaleem:resolve-cross-school-clashes')]
#[Description('Move lessons so a teacher who works at two schools is not booked in both at once')]
class ResolveCrossSchoolClashes extends Command
{
    public function handle(ResolveClashes $resolve, AutofillTimetable $autofill, CurrentSchool $currentSchool): int
    {
        $result = $resolve->handle();

        foreach (School::query()->cursor() as $school) {
            $currentSchool->run($school, function () use ($autofill): void {
                foreach (ClassArm::query()->cursor() as $arm) {
                    $autofill->handle($arm);
                }
            });
        }

        $result = $resolve->handle();

        $this->info("Moved {$result['moved']} lessons. {$result['dropped']} clashes still need a free slot.");

        return self::SUCCESS;
    }
}
