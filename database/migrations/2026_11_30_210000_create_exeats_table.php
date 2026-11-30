<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Exeats (SPEC section 12): a parent asks for a boarder to leave school (when, until when,
     * why, and who collects: a guardian or one of the child's pickup persons). The child's house
     * master or a head approves or declines. The boarder leaves through the normal handover check
     * (section 11), and the return is recorded. Never deleted.
     */
    public function up(): void
    {
        Schema::create('exeats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained()->restrictOnDelete();
            $table->dateTime('leaves_at');
            $table->dateTime('returns_at');
            $table->text('reason');
            $table->foreignId('collector_guardian_id')->nullable()->constrained('guardians')->restrictOnDelete();
            $table->foreignId('collector_pickup_person_id')->nullable()->constrained('pickup_persons')->restrictOnDelete();
            $table->string('collector_name', 120);
            $table->string('status', 12);
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('pickup_id')->nullable()->constrained('pickups')->restrictOnDelete();
            $table->timestamp('left_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('return_recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'status']);
            $table->index(['school_id', 'student_id', 'leaves_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exeats');
    }
};
