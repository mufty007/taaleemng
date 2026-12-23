<?php

use App\Models\School;
use App\Models\Term;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $currentSchool = app(CurrentSchool::class);

        School::query()->each(function (School $school) use ($currentSchool): void {
            $currentSchool->run($school, function () use ($school): void {
                $endsOn = Term::current()?->ends_on?->toDateString();

                if ($endsOn === null) {
                    return;
                }

                DB::table('announcements')
                    ->where('school_id', $school->id)
                    ->where('is_pinned', true)
                    ->whereNull('pinned_until')
                    ->update(['pinned_until' => $endsOn]);
            });
        });
    }

    public function down(): void
    {
        // Existing pin dates stay; authors can change them on the board.
    }
};
