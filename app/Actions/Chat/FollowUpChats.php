<?php

namespace App\Actions\Chat;

use App\Actions\Sms\QueueSms;
use App\Enums\ChatSide;
use App\Enums\SmsEvent;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Notifications\UnreadChatMessages;
use App\Support\Chat\ChatSettings;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;

/**
 * The current school's chat follow-ups, run every five minutes (chat:follow-up):
 *
 * - Email a teacher about parents' messages unread for an hour, once per message, and not in
 *   their quiet hours (the email waits until the quiet hours end).
 * - For a teacher's urgent message the parent has not read within the school's delay, one SMS
 *   tells the parent to open the app (never the message itself). It uses the school's SMS
 *   credit; without credit it is recorded as not sent. Messages over two days old are left.
 */
class FollowUpChats
{
    public const EMAIL_AFTER_MINUTES = 60;

    public function __construct(private CurrentSchool $currentSchool, private QueueSms $queueSms) {}

    /**
     * @return array{emails: int, sms: int}
     */
    public function handle(): array
    {
        return ['emails' => $this->emailTeachers(), 'sms' => $this->urgentSms()];
    }

    private function emailTeachers(): int
    {
        $school = $this->currentSchool->require();
        $settings = ChatSettings::for($school);
        $now = now()->toImmutable();

        // Per thread: the newest parent message that is unread, not yet emailed, and an hour old.
        $waiting = ChatMessage::query()
            ->join('chat_threads', 'chat_threads.id', '=', 'chat_messages.chat_thread_id')
            ->where('chat_messages.sender', ChatSide::Guardian->value)
            ->where('chat_messages.created_at', '<=', $now->subMinutes(self::EMAIL_AFTER_MINUTES))
            ->whereRaw('chat_messages.id > COALESCE(chat_threads.staff_read_id, 0)')
            ->whereRaw('chat_messages.id > COALESCE(chat_threads.staff_emailed_id, 0)')
            ->groupBy('chat_messages.chat_thread_id')
            ->selectRaw('chat_messages.chat_thread_id AS thread_id, MAX(chat_messages.id) AS last_id')
            ->toBase()->get();
        if ($waiting->isEmpty()) {
            return 0;
        }

        $lastIds = $waiting->pluck('last_id', 'thread_id')->map(fn ($id) => (int) $id);
        $threads = ChatThread::with(['staff.user', 'guardian', 'student'])->whereIn('id', $lastIds->keys())->get();

        $sent = 0;
        foreach ($threads->groupBy('staff_id') as $teacherThreads) {
            $staff = $teacherThreads->first()?->staff;
            $user = $staff?->user;
            if ($staff === null || $user === null || $user->email === null || $user->deactivated_at !== null) {
                continue;
            }
            if ($settings->quietHoursFor($staff)->isQuietAt($now)) {
                continue; // try again after the quiet hours
            }

            $conversations = [];
            foreach ($teacherThreads as $thread) {
                $conversations[] = [
                    'guardian' => $thread->guardian->name,
                    'child' => $thread->student->first_name,
                    'unread' => $thread->unreadCountFor(ChatSide::Staff),
                ];
            }
            $user->notify(new UnreadChatMessages($school, $conversations));

            foreach ($teacherThreads as $thread) {
                $thread->forceFill(['staff_emailed_id' => $lastIds[$thread->id]])->save();
            }
            $sent++;
        }

        return $sent;
    }

    private function urgentSms(): int
    {
        $school = $this->currentSchool->require();
        $now = now()->toImmutable();
        $delay = ChatSettings::for($school)->urgentSmsMinutes();

        $messages = ChatMessage::query()->select('chat_messages.*')
            ->join('chat_threads', 'chat_threads.id', '=', 'chat_messages.chat_thread_id')
            ->with(['thread.guardian', 'thread.staff', 'thread.student'])
            ->where('chat_messages.urgent', true)
            ->where('chat_messages.sender', ChatSide::Staff->value)
            ->whereNull('chat_messages.sms_sent_at')
            ->whereBetween('chat_messages.created_at', [$now->subDays(2), $now->subMinutes($delay)])
            ->whereRaw('chat_messages.id > COALESCE(chat_threads.guardian_read_id, 0)')
            ->get();

        $sent = 0;
        foreach ($messages as $message) {
            $thread = $message->thread;
            DB::transaction(function () use ($message, $thread, $school): void {
                // Recorded first, so a failure or a second run never sends it twice.
                $message->forceFill(['sms_sent_at' => now()])->save();
                $this->queueSms->handle(
                    $thread->guardian->phone,
                    "{$school->name}: {$thread->staff->full_name} sent you an urgent message about {$thread->student->first_name}. Please open the parent app to read it.",
                    SmsEvent::UrgentChat,
                );
            });
            $sent++;
        }

        return $sent;
    }
}
