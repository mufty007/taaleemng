<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ta'aleem bills a school again before its paid time ends. `renews_from` is the paid-up date
 * an invoice carries on from, so each stretch of time is billed by itself only once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->boolean('auto_renew')->default(true)->after('paid_until');
        });

        Schema::table('school_invoices', function (Blueprint $table) {
            $table->date('renews_from')->nullable()->after('due_on');
            $table->unique(['school_id', 'renews_from']);
        });
    }

    public function down(): void
    {
        Schema::table('school_invoices', function (Blueprint $table) {
            // The foreign key on school_id needs an index of its own before the shared one goes.
            $table->index('school_id');
            $table->dropUnique(['school_id', 'renews_from']);
            $table->dropColumn('renews_from');
        });

        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('auto_renew');
        });
    }
};
