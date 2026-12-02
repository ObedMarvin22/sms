<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Documents in a staff file (Sprint 14, step 2): contracts, certificates, teaching licences.
     * Files live on the private disk and are served only after checking who asks. A removed
     * document is soft-deleted (the activity log says who removed it) and its file deleted.
     * hr_reminders records each expiry reminder sent, so each goes once.
     */
    public function up(): void
    {
        Schema::create('staff_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('label', 120);
            $table->string('path');
            $table->string('original_name', 120);
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->date('expires_on')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['school_id', 'staff_id']);
            $table->index(['school_id', 'expires_on']);
        });

        Schema::create('hr_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('key', 80); // e.g. "contract:12:2027-08-31", "document:5:2027-01-31"
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['school_id', 'key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hr_reminders');
        Schema::dropIfExists('staff_documents');
    }
};
