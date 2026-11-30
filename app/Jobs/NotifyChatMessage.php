<?php

namespace App\Jobs;

use App\Enums\ChatSide;
use App\Jobs\Middleware\RunInSchool;
use App\Models\ChatMessage;
use App\Notifications\ChatMessageReceived;
use App\Support\Chat\ChatSettings;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Web push for a new chat message, to the other side's devices (queued, so sending never waits
 * on the push services). A teacher in their quiet hours gets nothing: the message waits in the
 * inbox, and the "unread after an hour" email comes once the quiet hours end. Parents have no
 * quiet hours. Nobody with no device turned on is contacted.
 */
class NotifyChatMessage implements SchoolJob, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public int $timeout = 30;

    public function __construct(public int $school, public int $messageId) {}

    public function schoolId(): int
    {
        return $this->school;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RunInSchool];
    }

    public function handle(CurrentSchool $currentSchool): void
    {
        $message = ChatMessage::with(['thread.guardian', 'thread.staff.user', 'thread.student'])->find($this->messageId);
        if ($message === null) {
            return;
        }
        $thread = $message->thread;

        if ($message->sender === ChatSide::Staff) {
            if ($thread->guardian->pushSubscriptions()->exists()) {
                $thread->guardian->notify(new ChatMessageReceived($message, ChatSide::Guardian));
            }

            return;
        }

        $teacher = $thread->staff->user;
        if ($teacher === null || ! $teacher->pushSubscriptions()->exists()) {
            return;
        }
        if (ChatSettings::for($currentSchool->require())->quietHoursFor($thread->staff)->isQuietAt(now()->toImmutable())) {
            return;
        }
        $teacher->notify(new ChatMessageReceived($message, ChatSide::Staff));
    }
}
