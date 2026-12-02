<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * When the school paid each month's SSNIT and PAYE over (Sprint 15, step 5): marked by
     * payroll staff, so the deadline reminders stop.
     */
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->date('ssnit_paid_on')->nullable()->after('paid_by');
            $table->date('paye_paid_on')->nullable()->after('ssnit_paid_on');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn(['ssnit_paid_on', 'paye_paid_on']);
        });
    }
};
