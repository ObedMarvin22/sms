<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One online payment for several children (Parent app 2, step 4). Every Paystack transaction
     * now has lines, one per child with that child's amount and, once settled, their receipt.
     * Existing transactions get one line each, so every payment settles the same way.
     *
     * paystack_transactions.student_id becomes nullable: kept for a payment for one child, empty
     * for several. Nothing is dropped or renamed.
     */
    public function up(): void
    {
        Schema::create('paystack_transaction_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('paystack_transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount'); // pesewas
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['paystack_transaction_id', 'student_id'], 'paystack_line_child_unique');
            $table->index(['school_id', 'student_id']);
        });

        Schema::table('paystack_transactions', function (Blueprint $table) {
            $table->foreignId('student_id')->nullable()->change();
        });

        // One line for every existing transaction (no tenant here: every school at once).
        DB::table('paystack_transactions')->orderBy('id')->chunkById(500, function ($rows): void {
            DB::table('paystack_transaction_lines')->insert($rows->map(fn ($t) => [
                'school_id' => $t->school_id,
                'paystack_transaction_id' => $t->id,
                'student_id' => $t->student_id,
                'amount' => $t->amount,
                'payment_id' => $t->payment_id,
                'created_at' => $t->created_at,
                'updated_at' => $t->updated_at,
            ])->all());
        });
    }

    /**
     * Reverse the migrations. Only safe before any payment for several children was taken.
     */
    public function down(): void
    {
        Schema::dropIfExists('paystack_transaction_lines');
    }
};
