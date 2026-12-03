<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * On MariaDB before 10.10 (and MySQL without explicit_defaults_for_timestamp), a table's first
 * NOT NULL timestamp column silently gets DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP.
 * Every save of the row then overwrites it with the database server's clock: a quiz attempt's
 * start time moves on each autosave (cutting timed quizzes short or stretching them), an
 * invoice's issue date and a hand-in's submission time change when they are edited or marked.
 *
 * Giving each of these columns an explicit default stops the automatic ON UPDATE.
 */
return new class extends Migration
{
    /** @var array<string, string> table => column */
    private const COLUMNS = [
        'announcements' => 'published_at',
        'announcement_reads' => 'read_at',
        'assignment_submissions' => 'submitted_at',
        'invoices' => 'issued_at',
        'platform_broadcasts' => 'starts_at',
        'quiz_attempts' => 'started_at',
        'result_publications' => 'published_at',
        'stock_movements' => 'moved_at',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->timestamp($column)->useCurrent()->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The automatic ON UPDATE was never wanted, so there is nothing to put back.
    }
};
