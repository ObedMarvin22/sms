<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Permission slips (parent backlog, Sprint 8): an excursion or activity for some streams,
     * an answer-by date and an optional cost (pesewas). Each child gets one answer from a
     * guardian; agreeing to a slip with a cost charges it to the child's fee account (a ledger
     * adjustment, so it is paid like any fee).
     */
    public function up(): void
    {
        Schema::create('permission_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('title', 120);
            $table->text('details');
            $table->json('stream_ids');
            $table->date('answer_by');
            $table->unsignedInteger('cost_pesewas')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'answer_by']);
        });

        Schema::create('permission_slip_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('permission_slip_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained()->restrictOnDelete();
            $table->boolean('agreed');
            $table->foreignId('ledger_entry_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'permission_slip_id', 'student_id'], 'permission_slip_answers_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permission_slip_answers');
        Schema::dropIfExists('permission_slips');
    }
};
