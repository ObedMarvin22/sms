<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Bus trips (Sprint 16, step 3): each route's morning and afternoon trip on a day, and a mark
     * per rider (on the bus, not here, dropped off, back to school). A pupil who must be met is
     * only dropped off to a named collector from their approved pickup list, recorded here.
     */
    public function up(): void
    {
        Schema::create('bus_trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('bus_route_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('trip', 10); // morning | afternoon
            $table->timestamp('started_at');
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('finished_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'bus_route_id', 'date', 'trip']);
            $table->index(['school_id', 'date']);
        });

        Schema::create('bus_trip_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('bus_trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('route_stop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10); // TripStatus
            $table->boolean('must_be_met')->default(false);
            $table->string('collector_kind', 20)->nullable(); // PickupCollector
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pickup_person_id')->nullable()->constrained('pickup_persons')->nullOnDelete();
            $table->foreignId('one_time_pickup_id')->nullable()->constrained()->nullOnDelete();
            $table->string('collector_name', 120)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamp('marked_at');
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'bus_trip_id', 'student_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bus_trip_marks');
        Schema::dropIfExists('bus_trips');
    }
};
