<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Result-checker PINs (scratch cards a school sells or hands out), exeats (permission for
 * a student to leave school, mostly boarders) and sickbay visits.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('result_pins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid()->unique();
            $table->string('batch', 40);
            $table->foreignId('term_id')->nullable()->constrained()->nullOnDelete();
            $table->string('serial', 30);
            $table->char('pin_hash', 64)->unique();
            $table->text('pin');
            $table->unsignedTinyInteger('max_uses')->default(5);
            $table->unsignedTinyInteger('uses')->default(0);
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('first_used_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'serial']);
            $table->index(['school_id', 'batch']);
        });

        Schema::create('exeats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid()->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 160);
            $table->string('destination', 160)->nullable();
            $table->string('collected_by', 120)->nullable();
            $table->string('collector_phone', 20)->nullable();
            $table->string('collector_relationship', 40)->nullable();
            $table->dateTime('leaves_at')->nullable();
            $table->dateTime('returns_by')->nullable();
            $table->string('status', 20)->default('approved');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('departed_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
            $table->index(['school_id', 'student_id']);
        });

        Schema::create('sickbay_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid()->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->dateTime('visited_at')->nullable();
            $table->string('complaint', 160);
            $table->decimal('temperature', 4, 1)->nullable();
            $table->string('treatment', 255)->nullable();
            $table->string('medication', 160)->nullable();
            $table->string('outcome', 20);
            $table->boolean('parent_notified')->default(false);
            $table->string('notes', 500)->nullable();
            $table->foreignId('attended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'visited_at']);
            $table->index(['school_id', 'student_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sickbay_visits');
        Schema::dropIfExists('exeats');
        Schema::dropIfExists('result_pins');
    }
};
