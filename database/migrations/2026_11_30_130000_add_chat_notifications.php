<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Chat notifications (Sprint 7 step 6):
     * - a teacher may mark a message urgent; if the parent has not read it within the school's
     *   delay, one SMS tells them to open the app (sms_sent_at records it);
     * - staff_emailed_id: the last parent message a teacher has been emailed about, so the
     *   "unread after an hour" email mentions each message once;
     * - a teacher's own quiet hours, overriding the school's (null = the school's).
     */
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->boolean('urgent')->default(false)->after('attachment_size');
            $table->timestamp('sms_sent_at')->nullable()->after('urgent');
        });

        Schema::table('chat_threads', function (Blueprint $table) {
            $table->unsignedBigInteger('staff_emailed_id')->nullable()->after('staff_read_id');
        });

        Schema::table('staff', function (Blueprint $table) {
            $table->json('chat_quiet_hours')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn('chat_quiet_hours');
        });
        Schema::table('chat_threads', function (Blueprint $table) {
            $table->dropColumn('staff_emailed_id');
        });
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn(['urgent', 'sms_sent_at']);
        });
    }
};
