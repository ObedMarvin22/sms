<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Authorised pickup (SPEC section 11). A guardian registers a person who may collect some of
     * their children: name, photo, phone, relationship, and for drivers and riders the vehicle.
     * The guardian confirms with an SMS code; the person then gets a personal PIN by SMS (only
     * its hash is kept). Each link to a child is permanent or valid for set dates. Removing a
     * person takes effect at once; nothing is deleted. verified_at is set by staff at the first
     * pickup, when they have compared the person's face with the photo.
     */
    public function up(): void
    {
        Schema::create('pickup_persons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 16);
            $table->string('relationship', 60);
            $table->string('kind', 12);
            $table->string('vehicle_type', 40)->nullable();
            $table->string('vehicle_plate', 20)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('photo_mime', 50)->nullable();
            $table->string('status', 12);
            $table->string('confirm_code_hash')->nullable();
            $table->timestamp('confirm_expires_at')->nullable();
            $table->unsignedTinyInteger('confirm_attempts')->default(0);
            $table->string('pin_hash')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });

        Schema::create('pickup_person_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('pickup_person_id')->constrained('pickup_persons')->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'pickup_person_id', 'student_id'], 'pickup_person_student_unique');
            $table->index(['school_id', 'student_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pickup_person_student');
        Schema::dropIfExists('pickup_persons');
    }
};
