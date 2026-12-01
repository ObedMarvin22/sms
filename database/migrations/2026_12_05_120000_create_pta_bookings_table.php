<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A booked slot at a PTA meeting (Sprint 12): a parent (or, on the day, a walk-in family) with
     * a teacher about a child, at a slot start. One family per slot, enforced by the unique index;
     * a cancelled booking is deleted (the activity log keeps the history).
     */
    public function up(): void
    {
        Schema::create('pta_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('pta_meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->time('starts_at');
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete(); // null for a walk-in
            $table->string('walk_in_name', 100)->nullable();
            $table->string('topic', 200)->nullable();
            $table->timestamp('attended_at')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'pta_meeting_id', 'staff_id', 'starts_at'], 'pta_booking_slot_unique');
            $table->index(['school_id', 'pta_meeting_id', 'guardian_id'], 'pta_booking_guardian_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pta_bookings');
    }
};
