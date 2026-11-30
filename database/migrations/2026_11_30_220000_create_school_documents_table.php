<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * School documents for parents (booklists, rules, uniform lists): a PDF or photo for the
     * whole school (school_class_ids null) or chosen classes. Withdrawn, never deleted.
     */
    public function up(): void
    {
        Schema::create('school_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('title', 120);
            $table->string('description', 500)->nullable();
            $table->string('file_path');
            $table->string('file_name', 150);
            $table->string('file_mime', 50);
            $table->unsignedInteger('file_size');
            $table->json('school_class_ids')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'withdrawn_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('school_documents');
    }
};
