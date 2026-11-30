<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One-time substitutes (SPEC section 11): a guardian names someone to collect some of their
     * children on one day, before the school's cut-off on that day. The substitute gets a
     * one-time 6-digit code by SMS (only its hash is kept), valid on that day only. used_at is
     * set at handover; a parent may cancel before then.
     */
    public function up(): void
    {
        Schema::create('one_time_pickups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 16);
            $table->string('relationship', 60);
            $table->string('photo_path')->nullable();
            $table->string('photo_mime', 50)->nullable();
            $table->date('pickup_on');
            $table->string('code_hash');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'pickup_on']);
        });

        Schema::create('one_time_pickup_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('one_time_pickup_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'one_time_pickup_id', 'student_id'], 'one_time_pickup_student_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('one_time_pickup_student');
        Schema::dropIfExists('one_time_pickups');
    }
};
