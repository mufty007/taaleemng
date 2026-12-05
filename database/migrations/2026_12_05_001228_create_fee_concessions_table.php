<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Standing discounts and scholarships: a student's sibling discount, staff-child rate or
 * sponsored scholarship, taken off every invoice the school issues them until it ends.
 * Each invoice line it creates points back at it.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('fee_concessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->ulid()->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('name', 80);
            $table->string('sponsor', 120)->nullable();
            $table->unsignedTinyInteger('percent')->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->foreignId('fee_item_id')->nullable()->constrained()->nullOnDelete();
            $table->date('ends_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'student_id']);
            $table->index(['school_id', 'kind', 'ended_at']);
        });

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->foreignId('fee_concession_id')->nullable()->after('fee_item_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fee_concession_id');
        });

        Schema::dropIfExists('fee_concessions');
    }
};
