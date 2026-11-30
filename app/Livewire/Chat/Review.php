<?php

namespace App\Livewire\Chat;

use App\Actions\Chat\ReviewChatThread;
use App\Enums\PermissionKey;
use App\Models\ChatMessage;
use App\Models\ChatReport;
use App\Models\ChatThread;
use App\Models\Student;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Parents → Message review (heads and administrators, audit.view): reported conversations, and
 * opening one after a complaint with a recorded reason. A conversation is only shown after
 * ReviewChatThread has logged the opening; opened threads are remembered in the session so
 * their attachments can be viewed (ChatAttachmentController).
 *
 * @property-read Collection<int, ChatReport> $reports
 * @property-read Collection<int, ChatThread> $lookup
 * @property-read ChatThread|null $opened
 * @property-read Collection<int, ChatMessage> $messages
 * @property-read Collection<int, ChatReport> $openedReports
 */
#[Title('Message review')]
class Review extends Component
{
    public const SESSION_KEY = 'chat_review_threads';

    public bool $showResolved = false;

    public string $childSearch = '';

    public ?int $complaintThreadId = null;

    public string $complaint = '';

    /** Locked: set only after ReviewChatThread has logged the opening. */
    #[Locked]
    public ?int $openedId = null;

    /** @var array<int, string> report id => note */
    public array $resolution = [];

    public function mount(): void
    {
        $this->authorize(PermissionKey::AuditView->value);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return Collection<int, ChatReport>
     */
    #[Computed]
    public function reports(): Collection
    {
        return ChatReport::with(['thread.student', 'thread.guardian', 'thread.staff', 'reporter', 'resolver'])
            ->when(! $this->showResolved, fn ($q) => $q->open())
            ->latest('id')->limit(100)->get();
    }

    /**
     * Conversations about children matching the search, for following up a complaint.
     *
     * @return Collection<int, ChatThread>
     */
    #[Computed]
    public function lookup(): Collection
    {
        $search = trim($this->childSearch);
        if (mb_strlen($search) < 2) {
            return new Collection;
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return ChatThread::with(['student', 'guardian', 'staff'])
            ->whereNotNull('last_message_at')
            ->whereIn('student_id', Student::withTrashed()->select('id')->where(fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)))
            ->latest('last_message_at')->limit(20)->get();
    }

    #[Computed]
    public function opened(): ?ChatThread
    {
        return $this->openedId === null || ! self::wasOpened($this->openedId) ? null : ChatThread::with(['student', 'guardian', 'staff'])->find($this->openedId);
    }

    /**
     * @return Collection<int, ChatMessage>
     */
    #[Computed]
    public function messages(): Collection
    {
        return $this->opened === null ? new Collection : ChatMessage::where('chat_thread_id', $this->opened->id)->orderBy('id')->get();
    }

    /**
     * @return Collection<int, ChatReport>
     */
    #[Computed]
    public function openedReports(): Collection
    {
        return $this->openedId === null ? new Collection : ChatReport::with('reporter')->open()->where('chat_thread_id', $this->openedId)->get();
    }

    public function openReported(int $threadId, ReviewChatThread $review): void
    {
        $this->openThread($threadId, null, $review);
    }

    public function askComplaint(int $threadId): void
    {
        $this->complaintThreadId = $threadId;
        $this->complaint = '';
        $this->resetErrorBag();
        Flux::modal('complaint')->show();
    }

    public function openAfterComplaint(ReviewChatThread $review): void
    {
        if ($this->complaintThreadId === null) {
            return;
        }
        if ($this->openThread($this->complaintThreadId, $this->complaint, $review)) {
            Flux::modal('complaint')->close();
        }
    }

    public function resolve(int $reportId, ReviewChatThread $review): void
    {
        $this->resetErrorBag();
        try {
            $review->resolve($this->user(), ChatReport::findOrFail($reportId), $this->resolution[$reportId] ?? '');
        } catch (ValidationException $e) {
            $this->addError("resolution.{$reportId}", $e->getMessage());

            return;
        }

        unset($this->reports, $this->openedReports);
        Flux::toast(variant: 'success', text: __('Report closed.'));
    }

    public function close(): void
    {
        $this->openedId = null;
        unset($this->opened, $this->messages, $this->openedReports);
    }

    private function openThread(int $threadId, ?string $complaint, ReviewChatThread $review): bool
    {
        $this->resetErrorBag();
        try {
            $review->handle($this->user(), ChatThread::findOrFail($threadId), $complaint);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return false;
        }

        $opened = session()->get(self::SESSION_KEY, []);
        session()->put(self::SESSION_KEY, array_values(array_unique([...(is_array($opened) ? $opened : []), $threadId])));
        $this->openedId = $threadId;
        unset($this->opened, $this->messages, $this->openedReports);

        return true;
    }

    /**
     * The thread was opened (and logged) by this reviewer in this session.
     */
    public static function wasOpened(int $threadId): bool
    {
        $opened = session()->get(self::SESSION_KEY, []);

        return is_array($opened) && in_array($threadId, $opened, true);
    }

    public function render(): View
    {
        return view('livewire.chat.review');
    }
}
