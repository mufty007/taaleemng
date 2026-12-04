<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leaving (testimonial) certificates for students who graduate, transfer or withdraw,
 * numbered by the school and checkable by anyone through the QR code on them.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('leaving_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid()->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('serial_no', 40);
            $table->string('reason', 20);
            $table->date('admitted_on')->nullable();
            $table->date('left_on');
            $table->string('last_class', 60);
            $table->string('conduct', 20);
            $table->text('remarks')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'serial_no']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leaving_certificates');
    }
};
