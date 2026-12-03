<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Special exam papers can be sat on the computer: questions, a time limit and a window
 * when candidates may start. A candidate's attempt is marked automatically and its mark,
 * scaled to the paper's maximum, goes into the exam's mark sheet.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('special_exam_papers', function (Blueprint $table) {
            $table->ulid()->nullable()->after('id');
            $table->string('mode', 10)->default('paper')->after('max_score');
            $table->unsignedSmallInteger('duration_minutes')->nullable()->after('mode');
            $table->dateTime('opens_at')->nullable()->after('duration_minutes');
            $table->dateTime('closes_at')->nullable()->after('opens_at');
            $table->boolean('shuffle_questions')->default(true)->after('closes_at');
        });

        DB::table('special_exam_papers')->whereNull('ulid')->orderBy('id')->each(function (object $paper): void {
            DB::table('special_exam_papers')->where('id', $paper->id)->update(['ulid' => strtolower((string) Str::ulid())]);
        });

        Schema::table('special_exam_papers', function (Blueprint $table) {
            $table->unique('ulid');
        });

        Schema::create('special_exam_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('special_exam_paper_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->text('prompt');
            $table->json('options')->nullable();
            $table->json('answer');
            $table->unsignedTinyInteger('marks')->default(1);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('special_exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('special_exam_paper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('special_exam_candidate_id')->constrained()->cascadeOnDelete();
            // An explicit default, or MariaDB before 10.10 resets it on every autosave.
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('submitted_at')->nullable();
            $table->json('answers')->nullable();
            $table->decimal('score', 6, 2)->nullable();
            $table->unsignedSmallInteger('max_score')->default(0);
            $table->timestamps();

            $table->unique(['special_exam_paper_id', 'special_exam_candidate_id'], 'special_exam_attempts_unique_sitting');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('special_exam_attempts');
        Schema::dropIfExists('special_exam_questions');

        Schema::table('special_exam_papers', function (Blueprint $table) {
            $table->dropUnique(['ulid']);
            $table->dropColumn(['ulid', 'mode', 'duration_minutes', 'opens_at', 'closes_at', 'shuffle_questions']);
        });
    }
};
