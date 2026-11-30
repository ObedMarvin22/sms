<?php

namespace App\Actions\Chat;

use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Moves the user's read mark to the thread's latest message (never backwards), so the other
 * side sees "Seen". One cheap update, called whenever a side opens or polls the thread.
 */
class MarkChatThreadRead
{
    public function handle(ChatThread $thread, User $user): ChatThread
    {
        $side = $thread->sideOf($user) ?? throw new AuthorizationException('You are not part of this conversation.');

        $latest = (int) ChatMessage::where('chat_thread_id', $thread->id)->max('id');
        if ($latest > $thread->readIdOf($side)) {
            $thread->forceFill([$side->readColumn() => $latest])->save();
        }

        return $thread;
    }
}
