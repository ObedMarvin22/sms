<?php

namespace App\Actions\Chat;

use App\Models\ChatReport;
use App\Models\ChatThread;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Either side reports a conversation (the "Report" button). The report is logged and lets heads
 * and administrators review the thread until they close it. The other side is not told.
 */
class ReportChatThread
{
    public function handle(ChatThread $thread, User $user, string $reason): ChatReport
    {
        $side = $thread->sideOf($user) ?? throw new AuthorizationException('You are not part of this conversation.');

        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Say briefly what is wrong, so the school can look into it.']);
        }
        if (mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Keep it under 1,000 characters.']);
        }

        return ChatReport::create([
            'chat_thread_id' => $thread->id,
            'side' => $side->value,
            'reported_by' => $user->id,
            'reason' => $reason,
        ]);
    }
}
