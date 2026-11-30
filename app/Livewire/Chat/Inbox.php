<?php

namespace App\Livewire\Chat;

use App\Actions\Announcements\AnnouncementRules;
use App\Actions\Chat\ChatRules;
use App\Actions\Chat\ListChatThreads;
use App\Actions\Chat\MarkChatThreadRead;
use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\ReportChatThread;
use App\Actions\Chat\SendChatMessage;
use App\Actions\Chat\SetQuietHours;
use App\Enums\ChatSide;
use App\Enums\GuardianAccess;
use App\Enums\PermissionKey;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Support\Chat\ChatContext;
use App\Support\Chat\ChatSettings;
use App\Support\Tenancy\CurrentSchool;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The teacher's messages with parents: their conversations (newest first, unread counts), the
 * open conversation and a reply box. Polls every 12 s with a conversation open, 30 s without.
 * Only conversations of this teacher's own staff record are ever loaded.
 *
 * @property-read Staff|null $staff
 * @property-read Collection<int, ChatThread> $threads
 * @property-read ChatThread|null $selected
 * @property-read list<ChatMessage> $messages
 * @property-read bool $hasEarlier
 * @property-read bool $isOpen
 * @property-read GuardianStudent|null $link
 * @property-read Collection<int, Student> $candidates
 * @property-read array{term: string|null, attendance: array{present: int, total: int}|null, days: list<array{date: string, status: string, label: string}>, marks: list<array{task: string, subject: string, date: string, mark: string}>, homework: list<array{title: string, subject: string, due: string|null}>}|null $context
 */
#[Title('Messages')]
class Inbox extends Component
{
    use WithFileUploads;

    public const PAGE = 50;

    #[Url(as: 'thread')]
    public ?int $threadId = null;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public string $body = '';

    /** A photo or PDF to send with the next message (checked by ChatAttachment). */
    public ?TemporaryUploadedFile $file = null;

    /** Urgent: if the parent has not read it within the school's delay, they get one SMS. */
    public bool $urgent = false;

    /** @var array{own: bool, start: string, end: string, weekends: bool} The quiet hours form. */
    public array $quiet = ['own' => false, 'start' => '18:00', 'end' => '07:00', 'weekends' => true];

    public int $limit = self::PAGE;

    public string $childSearch = '';

    /** The New message picker is open (its pupil list is only loaded then). */
    public bool $picking = false;

    /**
     * Class teachers (and heads) can message a whole class: a one-way announcement that parents
     * answer privately here. Worked out once, not on every poll.
     */
    public bool $canMessageClass = false;

    public string $reportReason = '';

    /** The child's attendance and marks beside the conversation; loaded only when shown. */
    public bool $showContext = false;

    public function mount(): void
    {
        $this->authorize(PermissionKey::MessagesParents->value);
        $this->canMessageClass = AnnouncementRules::streamsFor($this->user())->isNotEmpty();

        if ($this->selected !== null) {
            $this->markRead();
        } else {
            $this->threadId = null;
        }
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    #[Computed]
    public function staff(): ?Staff
    {
        return ChatRules::staffFor($this->user());
    }

    /**
     * @return Collection<int, ChatThread>
     */
    #[Computed]
    public function threads(): Collection
    {
        if ($this->staff === null) {
            return new Collection;
        }

        return app(ListChatThreads::class)->handle(ChatSide::Staff, $this->staff->id, $this->search);
    }

    #[Computed]
    public function selected(): ?ChatThread
    {
        if ($this->threadId === null || $this->staff === null) {
            return null;
        }

        return ChatThread::with(['student.currentEnrolment.stream.schoolClass', 'guardian', 'staff'])
            ->where('staff_id', $this->staff->id)->find($this->threadId);
    }

    /**
     * The open conversation's latest messages, oldest first.
     *
     * @return list<ChatMessage>
     */
    #[Computed]
    public function messages(): array
    {
        if ($this->selected === null) {
            return [];
        }

        return array_values(array_reverse(ChatMessage::where('chat_thread_id', $this->selected->id)
            ->orderByDesc('id')->limit($this->limit)->get()->all()));
    }

    #[Computed]
    public function hasEarlier(): bool
    {
        return $this->selected !== null
            && ChatMessage::where('chat_thread_id', $this->selected->id)->count() > $this->limit;
    }

    #[Computed]
    public function isOpen(): bool
    {
        return $this->selected !== null && ChatRules::isOpen($this->selected);
    }

    /**
     * How the guardian is related to the child (for the conversation header).
     */
    #[Computed]
    public function link(): ?GuardianStudent
    {
        return $this->selected === null ? null : GuardianStudent::where('guardian_id', $this->selected->guardian_id)
            ->where('student_id', $this->selected->student_id)->first();
    }

    public function select(int $id): void
    {
        $this->threadId = $id;
        $this->limit = self::PAGE;
        $this->body = '';
        $this->file = null;
        $this->resetErrorBag();
        unset($this->selected, $this->messages, $this->hasEarlier, $this->isOpen, $this->link);

        if ($this->selected === null) {
            $this->threadId = null;

            return;
        }
        $this->markRead();
    }

    public function back(): void
    {
        $this->threadId = null;
        unset($this->selected, $this->messages);
    }

    public function loadEarlier(): void
    {
        $this->limit += self::PAGE;
        unset($this->messages, $this->hasEarlier);
    }

    /**
     * The poll: new messages arrive and, with a conversation open, it is marked read.
     */
    public function refresh(): void
    {
        unset($this->threads, $this->selected, $this->messages, $this->hasEarlier);
        if ($this->selected !== null) {
            $this->markRead();
        }
    }

    public function send(SendChatMessage $sendChatMessage): void
    {
        $this->resetErrorBag();
        if ($this->selected === null) {
            return;
        }

        try {
            $sendChatMessage->handle($this->selected, $this->user(), $this->body, $this->file, $this->urgent);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        $this->body = '';
        $this->file = null;
        $this->urgent = false;
        unset($this->threads, $this->selected, $this->messages, $this->hasEarlier);
    }

    /**
     * The urgent SMS delay, for the tick's label.
     */
    public function urgentMinutes(): int
    {
        return ChatSettings::for(app(CurrentSchool::class)->require())->urgentSmsMinutes();
    }

    public function editQuietHours(): void
    {
        if ($this->staff === null) {
            return;
        }
        $hours = ChatSettings::for(app(CurrentSchool::class)->require())->quietHoursFor($this->staff)->toArray();
        $this->quiet = ['own' => $this->staff->chat_quiet_hours !== null, ...$hours];
        $this->resetErrorBag('quiet');
        Flux::modal('quiet-hours')->show();
    }

    public function saveQuietHours(SetQuietHours $setQuietHours): void
    {
        if ($this->staff === null) {
            return;
        }
        try {
            $setQuietHours->handle($this->staff, $this->quiet['own'] ? $this->quiet : null);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        unset($this->staff);
        Flux::modal('quiet-hours')->close();
        Flux::toast(variant: 'success', text: __('Quiet hours saved.'));
    }

    /**
     * "18:00–07:00 and weekends", for the header.
     */
    public function quietHoursLabel(): string
    {
        return $this->staff === null ? '' : ChatSettings::for(app(CurrentSchool::class)->require())->quietHoursFor($this->staff)->describe();
    }

    /**
     * The open conversation's child: attendance and marks (ChatContext), when the panel is shown.
     *
     * @return array{term: string|null, attendance: array{present: int, total: int}|null, days: list<array{date: string, status: string, label: string}>, marks: list<array{task: string, subject: string, date: string, mark: string}>, homework: list<array{title: string, subject: string, due: string|null}>}|null
     */
    #[Computed]
    public function context(): ?array
    {
        return ! $this->showContext || $this->selected === null || $this->staff === null
            ? null
            : ChatContext::for($this->selected->student, $this->staff);
    }

    public function toggleContext(): void
    {
        $this->showContext = ! $this->showContext;
        unset($this->context);
    }

    public function startReport(): void
    {
        $this->reportReason = '';
        $this->resetErrorBag('reason');
        Flux::modal('report')->show();
    }

    public function report(ReportChatThread $reportChatThread): void
    {
        if ($this->selected === null) {
            return;
        }
        try {
            $reportChatThread->handle($this->selected, $this->user(), $this->reportReason);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->reportReason = '';
        Flux::modal('report')->close();
        Flux::toast(variant: 'success', text: __('Reported. The head or an administrator will look into it. The parent is not told.'));
    }

    public function removeFile(): void
    {
        $this->file = null;
        $this->resetErrorBag('file');
    }

    /**
     * Children this teacher teaches matching the search, for starting a conversation.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function candidates(): Collection
    {
        if ($this->staff === null || ! $this->picking) {
            return new Collection;
        }

        $query = Student::with(['currentEnrolment.stream.schoolClass', 'guardianLinks.guardian'])
            ->whereIn('id', ChatRules::studentIdsTaughtBy($this->staff))
            ->orderBy('first_name')->orderBy('last_name')->limit(12);

        $search = trim($this->childSearch);
        if ($search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like));
        }

        return $query->get();
    }

    public function startNew(): void
    {
        $this->childSearch = '';
        $this->picking = true;
        unset($this->candidates);
        Flux::modal('new-conversation')->show();
    }

    public function stopPicking(): void
    {
        $this->picking = false;
    }

    public function openWith(int $studentId, int $guardianId, OpenChatThread $openChatThread): void
    {
        if ($this->staff === null) {
            return;
        }

        $guardian = Guardian::findOrFail($guardianId);
        try {
            $thread = $openChatThread->handle(Student::findOrFail($studentId), $guardian, $this->staff);
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        $this->picking = false;
        Flux::modal('new-conversation')->close();
        $this->select($thread->id);
    }

    /**
     * Guardians who can be messaged about a child: those who see the child in the parent app.
     *
     * @return list<GuardianStudent>
     */
    public function messageableLinks(Student $student): array
    {
        return array_values($student->guardianLinks
            ->filter(fn (GuardianStudent $link) => $link->access_level !== GuardianAccess::None && ! $link->guardian->trashed())
            ->all());
    }

    private function markRead(): void
    {
        if ($this->selected !== null) {
            app(MarkChatThreadRead::class)->handle($this->selected, $this->user());
            unset($this->threads);
        }
    }

    public function render(): View
    {
        return view('livewire.chat.inbox');
    }
}
