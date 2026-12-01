<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A teacher's own settings for one PTA meeting (Sprint 12, step 2): where parents find them,
     * and the slots they are not available ("HH:MM" starts). A teacher with no row is available
     * for every slot, at no stated place.
     */
    public function up(): void
    {
        Schema::create('pta_meeting_teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('pta_meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->string('location', 80)->nullable();
            $table->json('blocked');
            $table->timestamps();

            $table->unique(['school_id', 'pta_meeting_id', 'staff_id'], 'pta_meeting_teacher_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pta_meeting_teachers');
    }
};
