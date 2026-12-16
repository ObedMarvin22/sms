<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Inventory and stores (Sprint 17, step 1). One store per school (choice E). Items sit in
     * categories; each size of an item is its own row grouped under the item's name (choice D).
     * `on_hand` and `average_cost` are kept by the stock ledger only: every change in stock is a
     * row in `stock_movements`, which are never changed or deleted, so on_hand always equals the
     * sum of an item's movements. Costs and prices are in pesewas.
     */
    public function up(): void
    {
        Schema::create('store_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 40);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('store_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_category_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->string('size', 20)->default(''); // '' when the item has no sizes
            $table->string('unit', 20)->default('piece');
            $table->unsignedInteger('sell_price')->nullable(); // pesewas; null = not sold to pupils
            $table->unsignedInteger('reorder_level')->default(0);
            $table->integer('on_hand')->default(0);
            $table->unsignedInteger('average_cost')->default(0); // pesewas per unit
            $table->unsignedSmallInteger('sequence')->default(0); // order of sizes within the item
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'name', 'size']);
            $table->index(['school_id', 'store_category_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_item_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->integer('quantity'); // + into the store, - out of it
            $table->unsignedInteger('unit_cost'); // pesewas per unit at the time
            $table->integer('balance_after');
            $table->nullableMorphs('source'); // the delivery, sale, request or count behind it
            $table->string('note', 200)->nullable();
            $table->date('moved_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['school_id', 'store_item_id', 'id']);
            $table->index(['school_id', 'moved_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('store_items');
        Schema::dropIfExists('store_categories');
    }
};
