<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The day someone left (Sprint 15): payroll pays a leaver for the days of their last month.
     * Filled in by MarkStaffLeft from now on; empty for people who left before.
     */
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->date('left_on')->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn('left_on');
        });
    }
};
