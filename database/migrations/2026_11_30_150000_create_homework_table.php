<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Homework set by a teacher for a class and subject in a term (SPEC section 10: "homework and
     * progress feed for parents"), with one optional photo or PDF. A mistake is removed (soft
     * deleted, so the record stays). homework_seen_id on a guardian's link to a child is the last
     * homework they have seen, for the "new" badge.
     */
    public function up(): void
    {
        Schema::create('homework', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('stream_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 120);
            $table->text('details')->nullable();
            $table->date('due_on')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name', 150)->nullable();
            $table->string('attachment_mime', 50)->nullable();
            $table->unsignedInteger('attachment_size')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['school_id', 'stream_id', 'term_id']);
            $table->index(['school_id', 'created_at']);
        });

        Schema::table('guardian_student', function (Blueprint $table) {
            $table->unsignedBigInteger('homework_seen_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('guardian_student', function (Blueprint $table) {
            $table->dropColumn('homework_seen_id');
        });
        Schema::dropIfExists('homework');
    }
};
