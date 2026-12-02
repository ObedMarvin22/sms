<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Pay details (Sprint 15, step 2): what each person earns and has taken off, month by month.
     * A pay item (basic salary, an allowance, a deduction) applies from a month, and until a month
     * when it ends; a raise ends the old basic and starts a new one, so history is kept. Loans and
     * advances are repaid a fixed amount a month until their balance is cleared (by payslips).
     */
    public function up(): void
    {
        Schema::create('pay_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->string('kind', 12); // basic | allowance | deduction
            $table->string('label', 60);
            $table->unsignedBigInteger('amount'); // pesewas a month
            $table->boolean('taxable')->default(true); // allowances only
            $table->date('starts_on'); // first of a month
            $table->date('ends_on')->nullable(); // last day of a month
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'staff_id', 'kind'], 'pay_item_staff_index');
        });

        Schema::create('staff_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->string('label', 60);
            $table->unsignedBigInteger('principal');
            $table->unsignedBigInteger('monthly');
            $table->date('starts_on'); // first month of repayment
            $table->timestamp('stopped_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'staff_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staff_loans');
        Schema::dropIfExists('pay_items');
    }
};
