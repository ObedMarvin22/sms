<?php

namespace App\Actions\Chat;

use App\Enums\PermissionKey;
use App\Models\ChatReport;
use App\Models\ChatThread;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * A head or administrator opens a conversation to review it (Obed's rule, Sprint 7): only a
 * reported thread, or after a complaint they record with a reason. Every opening is written to
 * the activity log with who, when and why, so families and teachers can trust the privacy rule.
 */
class ReviewChatThread
{
    public static function canReview(User $user): bool
    {
        return $user->can(PermissionKey::AuditView->value);
    }

    public function handle(User $reviewer, ChatThread $thread, ?string $complaint = null): ChatThread
    {
        if (! self::canReview($reviewer)) {
            throw new AuthorizationException('Only heads and administrators review conversations.');
        }

        $reports = ChatReport::open()->where('chat_thread_id', $thread->id)->pluck('id')->all();
        $complaint = trim((string) $complaint);
        if ($reports === [] && mb_strlen($complaint) < 10) {
            throw ValidationException::withMessages(['complaint' => 'This conversation has not been reported. Record the complaint you are following up (at least 10 characters) to open it.']);
        }

        activity('chat')->causedBy($reviewer)->performedOn($thread)->event('reviewed')
            ->withProperties(array_filter([
                'open_reports' => $reports,
                'complaint' => $complaint === '' ? null : $complaint,
                'student_id' => $thread->student_id,
                'guardian_id' => $thread->guardian_id,
                'staff_id' => $thread->staff_id,
            ], fn ($value) => $value !== null && $value !== []))
            ->log($reports === [] ? 'conversation reviewed after a complaint' : 'reported conversation reviewed');

        return $thread;
    }

    /**
     * Closes a report with what was done. The thread can no longer be reviewed through it.
     */
    public function resolve(User $reviewer, ChatReport $report, string $note): ChatReport
    {
        if (! self::canReview($reviewer)) {
            throw new AuthorizationException('Only heads and administrators review conversations.');
        }
        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages(['resolution' => 'Say what was done before closing the report.']);
        }

        $report->forceFill(['resolved_at' => now(), 'resolved_by' => $reviewer->id, 'resolution' => mb_substr($note, 0, 1000)])->save();

        return $report;
    }
}
