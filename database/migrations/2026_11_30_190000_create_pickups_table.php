<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Every handover at the gate (SPEC section 11): the child, who collected them (a guardian, an
     * authorised pickup person, a one-time substitute, or a head's decision), what was checked,
     * the staff member and the time. A "held" row records a child kept because the person could
     * not be verified. Never edited or deleted.
     */
    public function up(): void
    {
        Schema::create('pickups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('outcome', 10);
            $table->string('collector_kind', 16);
            $table->foreignId('guardian_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('pickup_person_id')->nullable()->constrained('pickup_persons')->restrictOnDelete();
            $table->foreignId('one_time_pickup_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('collector_name', 120);
            $table->string('collector_relationship', 60)->nullable();
            $table->boolean('code_checked')->default(false);
            $table->boolean('face_checked')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('handled_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['school_id', 'created_at']);
            $table->index(['school_id', 'student_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pickups');
    }
};
