<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The timetable (Sprint 10, step 3): one per term, a draft until the head publishes it. Each
     * lesson is a subject for a stream in a lesson period on a weekday (1 Monday to 5 Friday).
     * The teacher is not stored: it is the stream's teacher for that subject this year (teaching
     * assignments). Several lessons in one period make an SHS elective block.
     */
    public function up(): void
    {
        Schema::create('timetables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->string('status', 12)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'term_id']);
        });

        Schema::create('timetable_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('timetable_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stream_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bell_period_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->string('venue', 60)->nullable();
            $table->timestamps();

            $table->unique(['timetable_id', 'stream_id', 'weekday', 'bell_period_id', 'subject_id'], 'timetable_lesson_cell_subject_unique');
            $table->index(['school_id', 'timetable_id', 'weekday']);
            $table->index(['school_id', 'stream_id', 'subject_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('timetable_lessons');
        Schema::dropIfExists('timetables');
    }
};
