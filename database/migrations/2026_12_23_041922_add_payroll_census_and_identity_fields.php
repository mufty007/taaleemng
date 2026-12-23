<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->string('nin', 11)->nullable()->after('tax_id');
            $table->string('state_of_residence', 40)->nullable()->after('nin');
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->string('nin', 11)->nullable()->after('tax_id');
            $table->string('state_of_residence', 40)->nullable()->after('nin');
        });

        Schema::table('schools', function (Blueprint $table) {
            $table->string('dnemis_code', 40)->nullable()->after('short_code');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->string('lin', 40)->nullable()->after('admission_no');
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn(['nin', 'state_of_residence']);
        });

        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropColumn(['nin', 'state_of_residence']);
        });

        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('dnemis_code');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('lin');
        });
    }
};
