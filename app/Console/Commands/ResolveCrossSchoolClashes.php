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

#[Signature('taaleem:resolve-cross-school-clashes {--remove-from= : Slug of the school whose lessons come off the timetable when they cannot be moved}')]
#[Description('Move lessons so a teacher who works at two schools is not booked in both at once')]
class ResolveCrossSchoolClashes extends Command
{
    public function handle(ResolveClashes $resolve, AutofillTimetable $autofill, CurrentSchool $currentSchool): int
    {
        $slug = $this->option('remove-from');
        $givesWay = $slug ? School::query()->where('slug', $slug)->first() : null;

        if ($slug && $givesWay === null) {
            $this->error("No school has the slug “{$slug}”.");

            return self::FAILURE;
        }

        $result = $resolve->handle($givesWay);

        // Only classes that lost a lesson are refilled: other empty periods may be empty on purpose.
        if ($givesWay !== null && $result['armIds'] !== []) {
            $currentSchool->run($givesWay, fn () => ClassArm::query()->whereKey($result['armIds'])->get()
                ->each(fn (ClassArm $arm) => $autofill->handle($arm)));
        }

        $this->info("Moved {$result['moved']} lessons, removed {$result['removed']}. {$result['left']} clashes left.");

        if ($result['left'] > 0) {
            $this->warn('The teachers in those clashes have no free period in both schools. Give some lessons to another teacher, or run this again with --remove-from=<school slug> to take them off that school’s timetable.');
        }

        return self::SUCCESS;
    }
}
