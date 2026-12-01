<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Weekly period targets (Sprint 10, timetable step 2): how many periods a week each subject
     * gets in a class, the same for each of its streams. The builder counts what is still to
     * place against these.
     */
    public function up(): void
    {
        Schema::create('period_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('periods');
            $table->timestamps();

            $table->unique(['school_id', 'school_class_id', 'subject_id'], 'period_targets_class_subject_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('period_targets');
    }
};
