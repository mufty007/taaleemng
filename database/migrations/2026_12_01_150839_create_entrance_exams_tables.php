<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entrance exams for applicants. The school sets an exam (on the computer, or on
 * paper with scores typed in later) and gives each applicant a sitting with a
 * temporary code. The family opens the school's exam link, types the code, and
 * the child sits the exam there or at the school.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('entrance_exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 150);
            $table->text('instructions')->nullable();
            $table->string('mode', 10);
            $table->string('status', 10);
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedSmallInteger('paper_marks')->nullable();
            $table->unsignedTinyInteger('pass_mark')->nullable();
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('show_score')->default(false);
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });

        Schema::create('entrance_exam_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('entrance_exam_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->text('prompt');
            $table->json('options')->nullable();
            $table->json('answer');
            $table->unsignedTinyInteger('marks')->default(1);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('entrance_exam_sittings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid()->unique();
            $table->foreignId('entrance_exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('applicant_id')->constrained()->cascadeOnDelete();
            $table->char('code_hash', 64);
            $table->text('code');
            $table->dateTime('code_expires_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->json('answers')->nullable();
            $table->decimal('score', 6, 2)->nullable();
            $table->unsignedSmallInteger('max_score')->default(0);
            $table->string('marked_by', 10)->nullable();
            $table->foreignId('marked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['entrance_exam_id', 'applicant_id']);
            $table->unique(['school_id', 'code_hash']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('entrance_exam_sittings');
        Schema::dropIfExists('entrance_exam_questions');
        Schema::dropIfExists('entrance_exams');
    }
};
