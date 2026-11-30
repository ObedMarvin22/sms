<?php

namespace App\Actions\Chat;

use App\Enums\ChatSide;
use App\Jobs\NotifyChatMessage;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\User;
use App\Support\Chat\ChatAttachment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends a message in a thread, as whichever side the user is on. The thread must still be
 * open (ChatRules::isOpen). A message may carry one photo or PDF (ChatAttachment), with or
 * without text. A teacher may mark a message urgent (an SMS follows if it stays unread: the
 * chat:follow-up command). Sending marks the thread read for the sender and queues the push to
 * the other side (NotifyChatMessage).
 */
class SendChatMessage
{
    public function handle(ChatThread $thread, User $user, string $body, ?UploadedFile $file = null, bool $urgent = false): ChatMessage
    {
        $side = $thread->sideOf($user) ?? throw new AuthorizationException('You are not part of this conversation.');

        $body = trim(str_replace("\r\n", "\n", $body));
        if ($body === '' && $file === null) {
            throw ValidationException::withMessages(['body' => 'Write a message first.']);
        }
        if (mb_strlen($body) > ChatMessage::MAX_LENGTH) {
            throw ValidationException::withMessages(['body' => 'Keep a message under '.number_format(ChatMessage::MAX_LENGTH).' characters.']);
        }
        if (! ChatRules::isOpen($thread)) {
            throw ValidationException::withMessages(['body' => 'This conversation is closed: the teacher no longer teaches this child, or the family no longer has access. You can still read it.']);
        }

        if ($urgent && $side !== ChatSide::Staff) {
            throw new AuthorizationException('Only teachers mark messages urgent.');
        }

        $attachment = $file === null ? [] : ChatAttachment::store($thread, $file);

        return DB::transaction(function () use ($thread, $user, $side, $body, $attachment, $urgent): ChatMessage {
            $message = ChatMessage::create([
                'chat_thread_id' => $thread->id,
                'sender' => $side->value,
                'sent_by' => $user->id,
                'body' => $body,
                'urgent' => $urgent,
                ...$attachment,
            ]);

            $thread->forceFill(['last_message_at' => $message->created_at, $side->readColumn() => $message->id])->save();

            NotifyChatMessage::dispatch($thread->school_id, $message->id)->afterCommit();

            return $message;
        });
    }
}
