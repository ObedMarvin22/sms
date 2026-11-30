<?php

namespace App\Actions\Chat;

use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends a message in a thread, as whichever side the user is on. The thread must still be
 * open (ChatRules::isOpen). Sending also marks the thread read for the sender.
 */
class SendChatMessage
{
    public function handle(ChatThread $thread, User $user, string $body): ChatMessage
    {
        $side = $thread->sideOf($user) ?? throw new AuthorizationException('You are not part of this conversation.');

        $body = trim(str_replace("\r\n", "\n", $body));
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Write a message first.']);
        }
        if (mb_strlen($body) > ChatMessage::MAX_LENGTH) {
            throw ValidationException::withMessages(['body' => 'Keep a message under '.number_format(ChatMessage::MAX_LENGTH).' characters.']);
        }
        if (! ChatRules::isOpen($thread)) {
            throw ValidationException::withMessages(['body' => 'This conversation is closed: the teacher no longer teaches this child, or the family no longer has access. You can still read it.']);
        }

        return DB::transaction(function () use ($thread, $user, $side, $body): ChatMessage {
            $message = ChatMessage::create([
                'chat_thread_id' => $thread->id,
                'sender' => $side->value,
                'sent_by' => $user->id,
                'body' => $body,
            ]);

            $thread->forceFill(['last_message_at' => $message->created_at, $side->readColumn() => $message->id])->save();

            return $message;
        });
    }
}
