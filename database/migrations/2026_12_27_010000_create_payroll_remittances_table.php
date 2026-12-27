<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a school has done about each month's PAYE, pension and NHF: practice filings, and
 * the real payments the bursar records with their receipt numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_remittances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('payee', 60);
            $table->boolean('is_practice')->default(false);
            $table->string('status', 10);
            $table->unsignedBigInteger('amount');
            $table->unsignedInteger('staff_count');
            $table->string('channel', 80);
            $table->string('reference', 80)->nullable();
            $table->json('problems')->nullable();
            $table->date('paid_on')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'kind', 'payee', 'is_practice'], 'payroll_remittances_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_remittances');
    }
};
