<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * School transport (Sprint 16, step 1): buses, routes and their stops in order with morning
     * pick-up and afternoon drop-off times. A route has a bus, a driver and an attendant (staff),
     * and an optional Transport fee item (Obed's choice A): putting a pupil on the route ticks it.
     */
    public function up(): void
    {
        Schema::create('buses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 40); // "Bus 1", "The blue Sprinter"
            $table->string('registration', 20);
            $table->unsignedSmallInteger('seats');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'registration']);
        });

        Schema::create('bus_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->foreignId('bus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('attendant_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('fee_item_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('route_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('bus_route_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('sequence');
            $table->time('morning_at')->nullable();
            $table->time('afternoon_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'bus_route_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('route_stops');
        Schema::dropIfExists('bus_routes');
        Schema::dropIfExists('buses');
    }
};
