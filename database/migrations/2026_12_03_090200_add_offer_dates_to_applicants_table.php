<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When an applicant was offered a place (the admission letter's date) and when the letter
 * was last sent to the family, and when the family accepted.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('applicants', function (Blueprint $table) {
            $table->dateTime('offered_at')->nullable()->after('exam_score');
            $table->dateTime('letter_sent_at')->nullable()->after('offered_at');
            $table->dateTime('accepted_at')->nullable()->after('letter_sent_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('applicants', function (Blueprint $table) {
            $table->dropColumn(['offered_at', 'letter_sent_at', 'accepted_at']);
        });
    }
};
