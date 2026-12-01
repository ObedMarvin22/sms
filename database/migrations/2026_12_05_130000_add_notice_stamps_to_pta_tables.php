<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * When each PTA meeting notice went (Sprint 12, step 5), so a notice goes once even when the
     * scheduler runs every few minutes: booking open and the evening-before reminder per meeting,
     * the hour-before reminder per booking.
     */
    public function up(): void
    {
        Schema::table('pta_meetings', function (Blueprint $table) {
            $table->timestamp('open_notified_at')->nullable()->after('calendar_event_id');
            $table->timestamp('evening_reminded_at')->nullable()->after('open_notified_at');
        });
        Schema::table('pta_bookings', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable()->after('attended_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pta_bookings', function (Blueprint $table) {
            $table->dropColumn('reminded_at');
        });
        Schema::table('pta_meetings', function (Blueprint $table) {
            $table->dropColumn(['open_notified_at', 'evening_reminded_at']);
        });
    }
};
