<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * "Not taking the bus" (Sprint 16, step 4, Obed's choice F): a parent tells the bus a child
     * will not ride one or both trips on a day. The attendant sees it on their sheet.
     */
    public function up(): void
    {
        Schema::create('bus_absences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('trips', 10); // RiderTrips
            $table->string('note', 200)->nullable();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'student_id', 'date']);
            $table->index(['school_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bus_absences');
    }
};
