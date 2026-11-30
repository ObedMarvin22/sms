<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * "Not allowed to collect" (SPEC section 11), e.g. a custody order: set only by heads and
     * administrators (pickup.restrict), never shown to or changed by parents, and shown
     * prominently at handover. Lifted, never deleted.
     */
    public function up(): void
    {
        Schema::create('pickup_restrictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 16)->nullable();
            $table->string('description', 200)->nullable();
            $table->text('reason');
            $table->string('photo_path')->nullable();
            $table->string('photo_mime', 50)->nullable();
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['school_id', 'student_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pickup_restrictions');
    }
};
