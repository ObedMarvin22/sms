<?php

namespace App\Actions\Chat;

use App\Enums\ChatSide;
use App\Enums\GuardianAccess;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Student;
use Illuminate\Database\Eloquent\Collection;

/**
 * One side's conversations, newest first, each with its unread count and last message, in a
 * fixed number of queries however many threads there are (the list is polled). Threads with no
 * messages yet are left out, and so, for a guardian, are children they no longer see in the app.
 * A search matches the child's or the guardian's name.
 */
class ListChatThreads
{
    /**
     * @return Collection<int, ChatThread> each with unread_count, last_body and last_sender
     */
    public function handle(ChatSide $side, int $ownerId, string $search = '', int $limit = 50): Collection
    {
        $other = $side->other()->value;
        $query = ChatThread::with(['student.currentEnrolment.stream.schoolClass', 'guardian', 'staff'])
            ->where($side === ChatSide::Guardian ? 'guardian_id' : 'staff_id', $ownerId)
            ->whereNotNull('last_message_at')
            ->withCount(['messages as unread_count' => fn ($messages) => $messages
                ->where('sender', $other)
                ->whereRaw(self::unreadCondition($side))])
            ->addSelect([
                'last_body' => ChatMessage::select('body')->whereColumn('chat_thread_id', 'chat_threads.id')->orderByDesc('id')->limit(1),
                'last_sender' => ChatMessage::select('sender')->whereColumn('chat_thread_id', 'chat_threads.id')->orderByDesc('id')->limit(1),
            ])
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->limit($limit);

        // A guardian sees only the conversations about children they still see in the app.
        if ($side === ChatSide::Guardian) {
            $query->whereIn('student_id', GuardianStudent::where('guardian_id', $ownerId)
                ->where('access_level', '!=', GuardianAccess::None->value)->select('student_id'));
        }

        $search = trim($search);
        if ($search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(fn ($q) => $q
                ->whereIn('student_id', Student::withTrashed()->select('id')
                    ->where(fn ($s) => $s->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)))
                ->orWhereIn('guardian_id', Guardian::withTrashed()->select('id')->where('name', 'like', $like)));
        }

        return $query->get();
    }

    /**
     * The side's unread messages across all its threads (for a badge).
     */
    public static function unreadTotal(ChatSide $side, int $ownerId): int
    {
        return ChatMessage::query()
            ->join('chat_threads', 'chat_threads.id', '=', 'chat_messages.chat_thread_id')
            ->where('chat_threads.'.($side === ChatSide::Guardian ? 'guardian_id' : 'staff_id'), $ownerId)
            ->where('chat_messages.sender', $side->other()->value)
            ->whereRaw(self::unreadCondition($side))
            ->when($side === ChatSide::Guardian, fn ($q) => $q->whereIn('chat_threads.student_id', GuardianStudent::where('guardian_id', $ownerId)
                ->where('access_level', '!=', GuardianAccess::None->value)->select('student_id')))
            ->count();
    }

    /**
     * Messages past this side's read mark (a thread with no mark has read nothing).
     *
     * @return literal-string
     */
    private static function unreadCondition(ChatSide $side): string
    {
        return $side === ChatSide::Guardian
            ? 'chat_messages.id > COALESCE(chat_threads.guardian_read_id, 0)'
            : 'chat_messages.id > COALESCE(chat_threads.staff_read_id, 0)';
    }
}
