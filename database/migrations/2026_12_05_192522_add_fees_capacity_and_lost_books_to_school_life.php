<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hostels get a boarding fee per term (billed to boarders' invoices) and rooms a note,
 * buses get a seat count, and a library loan can end with the book lost.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('hostels', function (Blueprint $table) {
            $table->unsignedInteger('fee')->nullable()->after('warden_id');
        });

        Schema::table('hostel_rooms', function (Blueprint $table) {
            $table->string('notes', 120)->nullable()->after('beds');
        });

        Schema::table('transport_routes', function (Blueprint $table) {
            $table->unsignedSmallInteger('capacity')->nullable()->after('vehicle');
            $table->string('notes', 255)->nullable()->after('stops');
        });

        Schema::table('library_loans', function (Blueprint $table) {
            $table->boolean('lost')->default(false)->after('fine');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('library_loans', function (Blueprint $table) {
            $table->dropColumn('lost');
        });

        Schema::table('transport_routes', function (Blueprint $table) {
            $table->dropColumn(['capacity', 'notes']);
        });

        Schema::table('hostel_rooms', function (Blueprint $table) {
            $table->dropColumn('notes');
        });

        Schema::table('hostels', function (Blueprint $table) {
            $table->dropColumn('fee');
        });
    }
};
