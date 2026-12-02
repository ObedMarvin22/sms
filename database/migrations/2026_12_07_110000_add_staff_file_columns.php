<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The staff file (Sprint 14). Employment details are plain columns. Private details (Obed's
     * choice B: date of birth, Ghana Card, SSNIT number, address, bank and mobile-money details)
     * are stored encrypted with the app key, as text, so they cannot be searched or sorted in SQL.
     */
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->string('kind', 20)->default('permanent')->after('job_title');
            $table->string('department', 60)->nullable()->after('kind');
            $table->string('grade', 40)->nullable()->after('department');
            $table->date('probation_ends_on')->nullable()->after('employed_on');
            $table->date('contract_ends_on')->nullable()->after('probation_ends_on');
            $table->json('qualifications')->nullable()->after('contract_ends_on');
            $table->string('next_of_kin_name', 100)->nullable();
            $table->string('next_of_kin_relationship', 40)->nullable();
            $table->string('next_of_kin_phone', 20)->nullable();
            $table->string('pay_method', 10)->nullable();
            $table->string('bank_name', 80)->nullable();
            $table->string('bank_branch', 80)->nullable();
            // Encrypted (choice B).
            $table->text('date_of_birth')->nullable();
            $table->text('ghana_card')->nullable();
            $table->text('ssnit_number')->nullable();
            $table->text('address')->nullable();
            $table->text('bank_account')->nullable();
            $table->text('momo_number')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn([
                'kind', 'department', 'grade', 'probation_ends_on', 'contract_ends_on', 'qualifications',
                'next_of_kin_name', 'next_of_kin_relationship', 'next_of_kin_phone', 'pay_method', 'bank_name', 'bank_branch',
                'date_of_birth', 'ghana_card', 'ssnit_number', 'address', 'bank_account', 'momo_number',
            ]);
        });
    }
};
