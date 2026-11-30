<?php

namespace App\Http\Controllers;

use App\Actions\Chat\ChatRules;
use App\Models\ChatMessage;
use App\Models\User;
use App\Support\Chat\ChatAttachment;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A chat attachment for the teacher of its thread (staff app). Anyone else gets "not found".
 */
class ChatAttachmentController extends Controller
{
    public function __invoke(Request $request, int $message): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $staff = ChatRules::staffFor($user) ?? abort(404);

        $chatMessage = ChatMessage::whereKey($message)
            ->whereHas('thread', fn ($thread) => $thread->where('staff_id', $staff->id))
            ->firstOrFail();

        return ChatAttachment::response($chatMessage);
    }
}
