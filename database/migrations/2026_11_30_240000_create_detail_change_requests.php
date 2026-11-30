<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Parents ask to update details (parent backlog, Sprint 8); the school approves each change:
     * - their own contact details (email, other phone, occupation, address);
     * - a child's emergency contacts (up to three);
     * - a child's allergies and medical notes (new: kept on the student, seen by staff).
     * A request keeps what was asked for and what it replaced, so nothing is lost.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('allergies', 255)->nullable();
            $table->text('medical_notes')->nullable();
        });

        Schema::create('emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 16);
            $table->string('relationship', 60);
            $table->unsignedTinyInteger('position')->default(1);
            $table->timestamps();

            $table->index(['school_id', 'student_id']);
        });

        Schema::create('detail_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 12);
            $table->json('proposed');
            $table->json('current');
            $table->string('status', 10);
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('note', 300)->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('detail_change_requests');
        Schema::dropIfExists('emergency_contacts');
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['allergies', 'medical_notes']);
        });
    }
};
