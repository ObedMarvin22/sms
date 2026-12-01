<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The application fee (Sprint 11, step 3): paid online through the school's Paystack account
     * or at the office. It is recorded on the application, never on a student's fee account
     * (there is no student yet). A Paystack transaction for it points at the application and has
     * no lines.
     */
    public function up(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->timestamp('fee_paid_at')->nullable()->after('fee');
            $table->string('fee_method', 12)->nullable()->after('fee_paid_at');
            $table->string('fee_reference', 60)->nullable()->after('fee_method');
            $table->foreignId('fee_recorded_by')->nullable()->after('fee_reference')->constrained('users')->nullOnDelete();
        });

        Schema::table('paystack_transactions', function (Blueprint $table) {
            $table->foreignId('admission_application_id')->nullable()->after('student_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('paystack_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admission_application_id');
        });
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fee_recorded_by');
            $table->dropColumn(['fee_paid_at', 'fee_method', 'fee_reference']);
        });
    }
};
