<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Reviewing applications (Sprint 11, step 4): when an invited child should come for the
     * interview or entrance test, the note the school gives the parent with each decision, and
     * who changed it last. The full history is in the activity log.
     */
    public function up(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->dateTime('interview_at')->nullable()->after('status');
            $table->string('status_note', 500)->nullable()->after('interview_at');
            $table->timestamp('status_changed_at')->nullable()->after('status_note');
            $table->foreignId('status_changed_by')->nullable()->after('status_changed_at')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('status_changed_by');
            $table->dropColumn(['interview_at', 'status_note', 'status_changed_at']);
        });
    }
};
