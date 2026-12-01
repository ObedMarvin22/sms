<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Due-date reminders (Parent app 2, step 3): when each instalment's "due soon" and "overdue"
     * reminders were dealt with, so a missed day of cron catches up and no family hears twice.
     */
    public function up(): void
    {
        Schema::table('bill_instalments', function (Blueprint $table) {
            $table->timestamp('due_reminded_at')->nullable()->after('amount');
            $table->timestamp('overdue_reminded_at')->nullable()->after('due_reminded_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bill_instalments', function (Blueprint $table) {
            $table->dropColumn(['due_reminded_at', 'overdue_reminded_at']);
        });
    }
};
