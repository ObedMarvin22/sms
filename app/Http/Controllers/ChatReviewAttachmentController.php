<?php

namespace App\Http\Controllers;

use App\Actions\Chat\ReviewChatThread;
use App\Livewire\Chat\Review;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\Chat\ChatAttachment;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An attachment in a conversation a head or administrator is reviewing: only for a thread they
 * opened (and so logged) in this session.
 */
class ChatReviewAttachmentController extends Controller
{
    public function __invoke(Request $request, int $message): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && ReviewChatThread::canReview($user), 403);

        $chatMessage = ChatMessage::findOrFail($message);
        abort_unless(Review::wasOpened($chatMessage->chat_thread_id), 404);

        return ChatAttachment::response($chatMessage);
    }
}
