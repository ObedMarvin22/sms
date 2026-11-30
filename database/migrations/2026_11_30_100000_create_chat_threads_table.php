<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A private conversation about one child between one guardian and one teacher (SPEC section
     * 10). Each side's read mark is the id of the last message they have seen: a message is
     * "seen" when the other side's mark has reached it, and unread when it is past yours.
     */
    public function up(): void
    {
        Schema::create('chat_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('guardian_id')->constrained()->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->restrictOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedBigInteger('guardian_read_id')->nullable();
            $table->unsignedBigInteger('staff_read_id')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'student_id', 'guardian_id', 'staff_id']);
            $table->index(['school_id', 'staff_id', 'last_message_at']);
            $table->index(['school_id', 'guardian_id', 'last_message_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_threads');
    }
};
