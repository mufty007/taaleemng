<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schemes of work (each subject's topic for every week of the term, per class) and the
 * weekly lesson notes teachers write from them, which the principal or head teacher
 * approves or returns with a comment.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scheme_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_level_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('term_sequence');
            $table->unsignedTinyInteger('week');
            $table->string('topic', 200);
            $table->text('objectives')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'subject_id', 'class_level_id', 'term_sequence', 'week'], 'scheme_entries_unique_week');
        });

        Schema::create('lesson_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid()->unique();
            $table->foreignId('class_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('week');
            $table->date('lesson_date')->nullable();
            $table->string('topic', 200);
            $table->string('sub_topic', 200)->nullable();
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->text('objectives')->nullable();
            $table->text('previous_knowledge')->nullable();
            $table->text('materials')->nullable();
            $table->text('introduction')->nullable();
            $table->text('presentation')->nullable();
            $table->text('evaluation')->nullable();
            $table->text('summary')->nullable();
            $table->text('assignment')->nullable();
            $table->string('status', 12);
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_comment')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'term_id', 'status']);
            $table->index(['school_id', 'class_subject_id', 'week']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lesson_notes');
        Schema::dropIfExists('scheme_entries');
    }
};
