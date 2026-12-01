<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Bell schedules (Sprint 10, timetable step 1): a school day's periods, breaks and assembly
     * with their times, the same Monday to Friday. Each class follows one schedule; a class with
     * none follows the school's default.
     */
    public function up(): void
    {
        Schema::create('bell_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
        });

        Schema::create('bell_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('bell_schedule_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->string('kind', 12);
            $table->string('label', 40);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();

            $table->index(['school_id', 'bell_schedule_id', 'sequence']);
        });

        Schema::table('school_classes', function (Blueprint $table) {
            $table->foreignId('bell_schedule_id')->nullable()->after('sequence')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bell_schedule_id');
        });
        Schema::dropIfExists('bell_periods');
        Schema::dropIfExists('bell_schedules');
    }
};
