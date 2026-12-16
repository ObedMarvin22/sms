<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Goods received (Sprint 17, step 2): one row per delivery from a supplier. Its lines are the
     * stock movements that point at it (source), so the ledger stays the one record of stock.
     * A delivery is never changed; a mistake is put right with a stock adjustment.
     */
    public function up(): void
    {
        Schema::create('store_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('supplier', 80);
            $table->string('reference', 40)->nullable(); // the supplier's invoice or waybill number
            $table->date('received_on');
            $table->unsignedBigInteger('total_cost'); // pesewas
            $table->string('note', 200)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'received_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_deliveries');
    }
};
