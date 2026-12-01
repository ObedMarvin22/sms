<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Paystack reconciliation (Sprint 9 step 4): a bursar marks a flagged transaction resolved
     * with a note saying what was done (e.g. "Paystack confirmed the reversal; payment reversed").
     * The flag's text stays, so the history is kept.
     */
    public function up(): void
    {
        Schema::table('paystack_transactions', function (Blueprint $table) {
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('resolution', 500)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('paystack_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn(['resolved_at', 'resolution']);
        });
    }
};
