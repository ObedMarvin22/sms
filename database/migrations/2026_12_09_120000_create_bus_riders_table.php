<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Pupils on a bus route (Sprint 16, step 2): the stop they get on and off at, which trips they
     * ride, and whether they must be met at the stop by an approved pickup person (Creche to KG
     * by default, Obed's choice D). History is kept: a change ends the old row (ends_on) and
     * starts a new one, like bed allocations.
     */
    public function up(): void
    {
        Schema::create('bus_riders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('bus_route_id')->constrained()->restrictOnDelete();
            $table->foreignId('route_stop_id')->constrained()->restrictOnDelete();
            $table->string('trips', 10); // RiderTrips
            $table->boolean('must_be_met');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'bus_route_id', 'ends_on']);
            $table->index(['school_id', 'student_id', 'ends_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bus_riders');
    }
};
