<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every email and SMS Ta'aleem sends a parent (receipts, results, absence alerts, reminders):
 * what was sent, to whom, and whether it went. It is the outbox, the audit trail and the
 * SMS usage count in one.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('message_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('channel', 10);
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recipient', 160);
            $table->string('recipient_name', 160)->nullable();
            $table->string('subject', 200)->nullable();
            $table->text('body');
            $table->string('action_text', 60)->nullable();
            $table->text('action_url')->nullable();
            $table->nullableMorphs('related');
            $table->string('status', 12);
            $table->string('error', 500)->nullable();
            $table->string('provider_reference', 100)->nullable();
            $table->unsignedSmallInteger('units')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'created_at']);
            $table->index(['school_id', 'kind']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('message_logs');
    }
};
