<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Staff sign-in (Sprint 14, step 5; Obed's choice D): one row per person per day, made when
     * they sign in themselves (or HR staff record it, with a reason). "late" is fixed when they
     * sign in, against the school's late time then.
     */
    public function up(): void
    {
        Schema::create('staff_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->date('date');
            $table->timestamp('signed_in_at');
            $table->timestamp('signed_out_at')->nullable();
            $table->boolean('late')->default(false);
            $table->string('note', 200)->nullable(); // why HR recorded or changed it
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete(); // null: they signed in themselves
            $table->timestamps();

            $table->unique(['school_id', 'staff_id', 'date'], 'staff_attendance_day_unique');
            $table->index(['school_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staff_attendance');
    }
};
