<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * PTA meetings (Sprint 12, step 1): a day when parents meet their children's teachers in
     * booked slots. The hours, slot length and an optional break make each teacher's slots; the
     * booking window says when parents may book. It is also put on the school calendar.
     */
    public function up(): void
    {
        Schema::create('pta_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('title', 100);
            $table->date('meets_on');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedTinyInteger('slot_minutes');
            $table->time('break_starts_at')->nullable();
            $table->time('break_ends_at')->nullable();
            $table->dateTime('booking_opens_at');
            $table->dateTime('booking_closes_at');
            $table->string('teachers', 12); // class: class teachers only; all: class and subject teachers
            $table->json('school_class_ids')->nullable(); // null: every class
            $table->string('note', 255)->nullable();
            $table->foreignId('calendar_event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'meets_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pta_meetings');
    }
};
