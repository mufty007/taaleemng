<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paid add-ons (hostels, the school bus, the library…): modules a school pays for each month
 * on top of its plan. One row per school and add-on says until when it is paid for, or that
 * Ta'aleem gives it free. Ta'aleem invoices get line items so one bill can carry the plan
 * and add-ons together.
 */
return new class extends Migration
{
    /**
     * Schools already using these when add-ons started keep them this many days, then pay.
     */
    private const GRACE_DAYS = 60;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('school_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('module', 30);
            $table->date('active_until')->nullable();
            $table->boolean('complimentary')->default(false);
            $table->unsignedBigInteger('monthly_price')->nullable();
            $table->boolean('renews')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'module']);
        });

        Schema::table('school_invoices', function (Blueprint $table) {
            $table->json('lines')->nullable()->after('amount');
        });

        $until = now()->addDays(self::GRACE_DAYS)->toDateString();
        $tables = ['hostel' => 'hostels', 'transport' => 'transport_routes', 'library' => 'library_books'];

        foreach (DB::table('schools')->where('status', 'active')->whereNull('deleted_at')->pluck('id') as $schoolId) {
            foreach ($tables as $module => $table) {
                if (DB::table($table)->where('school_id', $schoolId)->exists()) {
                    DB::table('school_addons')->insert([
                        'school_id' => $schoolId, 'module' => $module, 'active_until' => $until, 'renews' => true,
                        'notes' => 'Already in use when add-ons started', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('school_invoices', function (Blueprint $table) {
            $table->dropColumn('lines');
        });

        Schema::dropIfExists('school_addons');
    }
};
