<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The messages of a chat thread. Never edited or deleted (safeguarding: SPEC section 10), so
     * there is no updated_at. sender says which side wrote it; sent_by is the user who did.
     */
    public function up(): void
    {
        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('chat_thread_id')->constrained()->restrictOnDelete();
            $table->string('sender', 10);
            $table->foreignId('sent_by')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->nullable();

            $table->index(['school_id', 'chat_thread_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
    }
};
