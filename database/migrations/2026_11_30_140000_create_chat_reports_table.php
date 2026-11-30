<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Safeguarding (SPEC section 10): either side of a conversation can report it. An open report
     * lets a head or administrator review the thread (every review is in the activity log); they
     * close it with a note. Reports are kept, like the messages.
     */
    public function up(): void
    {
        Schema::create('chat_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('chat_thread_id')->constrained()->restrictOnDelete();
            $table->string('side', 10);
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('resolution')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'resolved_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_reports');
    }
};
