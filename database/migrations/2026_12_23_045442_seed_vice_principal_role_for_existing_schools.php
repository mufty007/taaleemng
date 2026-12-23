<?php

use App\Actions\Platform\SeedSchoolRoles;
use App\Models\School;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $seedSchoolRoles = app(SeedSchoolRoles::class);

        School::query()->each(fn (School $school) => $seedSchoolRoles->handle($school));
    }

    public function down(): void
    {
        // Role templates stay in place; turning the feature off does not delete them.
    }
};
