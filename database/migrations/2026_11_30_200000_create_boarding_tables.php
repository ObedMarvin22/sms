<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Boarding (SPEC section 12): houses with their house masters or mistresses, dormitories in
     * a house, beds in a dormitory, and which boarder sleeps in which bed. An allocation ends
     * when the boarder moves or leaves (ends_on), so the history is kept. One current boarder per
     * bed and one current bed per boarder, checked in AllocateBed.
     */
    public function up(): void
    {
        Schema::create('houses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->string('gender', 10)->nullable(); // boys, girls, or mixed (null)
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('house_masters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('house_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'house_id', 'staff_id']);
        });

        Schema::create('dormitories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('house_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->timestamps();

            $table->unique(['school_id', 'house_id', 'name']);
        });

        Schema::create('beds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('dormitory_id')->constrained()->restrictOnDelete();
            $table->string('label', 20);
            $table->timestamps();

            $table->unique(['school_id', 'dormitory_id', 'label']);
        });

        Schema::create('bed_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('bed_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('allocated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'student_id', 'ends_on']);
            $table->index(['school_id', 'bed_id', 'ends_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bed_allocations');
        Schema::dropIfExists('beds');
        Schema::dropIfExists('dormitories');
        Schema::dropIfExists('house_masters');
        Schema::dropIfExists('houses');
    }
};
