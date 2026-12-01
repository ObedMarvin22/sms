<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Online admissions (Sprint 11, step 1): which classes take applications, for which entry
     * year, between which dates, for how many places, at what fee, and with which documents.
     * The entry year is a label ("2027/2028") because schools take applications before that
     * academic year exists here; the year and stream are chosen when a child is admitted.
     */
    public function up(): void
    {
        Schema::create('admission_intakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_class_id')->constrained()->restrictOnDelete();
            $table->string('entry_year', 20);
            $table->date('opens_on');
            $table->date('closes_on');
            $table->unsignedSmallInteger('places')->nullable();
            $table->unsignedBigInteger('fee')->default(0); // pesewas
            $table->json('documents');
            $table->text('note')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'school_class_id', 'entry_year'], 'admission_intakes_class_year_unique');
            $table->index(['school_id', 'opens_on', 'closes_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admission_intakes');
    }
};
