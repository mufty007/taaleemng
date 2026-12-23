<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->boolean('vice_principal_enabled')->default(false)->after('role_onboarding');
            $table->json('vice_principal_rights')->nullable()->after('vice_principal_enabled');
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->date('pinned_until')->nullable()->after('is_pinned');
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn(['vice_principal_enabled', 'vice_principal_rights']);
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('pinned_until');
        });
    }
};
