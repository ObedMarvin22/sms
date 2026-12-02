<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The monthly payroll (Sprint 15). A run is a school's payroll for one month: draft (worked
     * out and changed freely), submitted, approved (locked: it never changes again), then paid.
     * Each payslip keeps its own figures and lines, and a snapshot of the person's details as
     * they were (encrypted, as it holds account numbers), so a payslip reads the same for ever.
     * Adjustments are one-off lines for a month (a bonus, overtime, a deduction) and corrections
     * of a locked month carried into a later one; each is used by one payslip.
     */
    public function up(): void
    {
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->date('month'); // first of the month
            $table->string('status', 12)->default('draft');
            $table->foreignId('payroll_rates_id')->nullable()->constrained('payroll_rates')->restrictOnDelete();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->date('paid_on')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'month']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete(); // only drafts are deleted
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->unsignedSmallInteger('days_paid');
            $table->unsignedSmallInteger('days_in_month');
            $table->unsignedBigInteger('basic');
            $table->unsignedBigInteger('gross');
            $table->unsignedBigInteger('taxable');
            $table->unsignedBigInteger('ssnit_base');
            $table->unsignedBigInteger('ssnit_employee');
            $table->unsignedBigInteger('ssnit_employer');
            $table->unsignedBigInteger('ssnit_tier1');
            $table->unsignedBigInteger('ssnit_tier2');
            $table->unsignedBigInteger('chargeable');
            $table->unsignedBigInteger('paye');
            $table->unsignedBigInteger('deductions');
            $table->bigInteger('net'); // can be negative: refused at submit
            $table->text('snapshot'); // encrypted array
            $table->timestamps();

            $table->unique(['school_id', 'payroll_run_id', 'staff_id'], 'payslip_staff_unique');
        });

        Schema::create('payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12); // pay | deduction | loan
            $table->string('label', 80);
            $table->unsignedBigInteger('amount');
            $table->boolean('taxable')->default(false);
            $table->foreignId('staff_loan_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payroll_adjustment_id')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'staff_loan_id']);
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->date('month'); // the month it is paid or taken in
            $table->string('kind', 12); // pay | deduction
            $table->string('label', 80);
            $table->unsignedBigInteger('amount');
            $table->boolean('taxable')->default(true);
            $table->string('reason', 200)->nullable(); // for corrections of a locked month
            $table->foreignId('corrects_payslip_id')->nullable()->constrained('payslips')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payslip_lines');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
    }
};
