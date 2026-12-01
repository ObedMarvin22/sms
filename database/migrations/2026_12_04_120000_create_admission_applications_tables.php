<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Online applications (Sprint 11, step 2): a parent applies for a child to a class open for
     * applications, with the documents the school asks for. The parent's phone is confirmed by
     * SMS code first. A reference and a private tracking key (stored hashed) let them follow it.
     */
    public function up(): void
    {
        Schema::create('admission_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('admission_intake_id')->constrained()->restrictOnDelete();
            $table->string('reference', 30);
            $table->string('tracking_hash', 64);
            $table->string('status', 16);

            // The child.
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('other_names', 100)->nullable();
            $table->date('date_of_birth');
            $table->string('gender', 10);
            $table->string('previous_school', 150)->nullable();
            $table->foreignId('programme_id')->nullable()->constrained()->nullOnDelete();

            // The parent or guardian applying.
            $table->string('guardian_name', 150);
            $table->string('relationship', 20);
            $table->string('phone', 20);
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();

            $table->unsignedBigInteger('fee')->default(0); // pesewas, as asked when applying
            $table->timestamp('phone_verified_at');
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->unique(['school_id', 'reference']);
            $table->index(['school_id', 'admission_intake_id', 'status'], 'admission_apps_intake_status_index');
            $table->index(['school_id', 'phone']);
        });

        Schema::create('admission_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('path')->nullable(); // null once removed after 12 months (step 6)
            $table->string('original_name', 150);
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->timestamps();

            $table->index(['school_id', 'admission_application_id'], 'admission_docs_application_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('admission_documents');
        Schema::dropIfExists('admission_applications');
    }
};
