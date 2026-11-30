<?php

namespace App\Livewire\Homework;

use App\Actions\Assessment\TaskRules;
use App\Actions\Homework\HomeworkRules;
use App\Actions\Homework\SetHomework;
use App\Models\AcademicYear;
use App\Models\Homework;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Assessment → Homework: the teacher picks one of their classes and subjects, sees this term's
 * homework for it and sets new homework (title, details, due date, an optional photo or PDF).
 * Parents see it in the app straight away.
 *
 * @property-read BaseCollection<string, array{label: string, stream: Stream, subject: Subject}> $classes
 * @property-read array{stream: Stream, subject: Subject}|null $current
 * @property-read Collection<int, Homework> $homework
 * @property-read Term|null $term
 */
#[Title('Homework')]
class Index extends Component
{
    use WithFileUploads;

    #[Url(as: 'class', except: '')]
    public string $pair = '';

    /** @var array{title: string, details: string, due_on: string} */
    public array $form = ['title' => '', 'details' => '', 'due_on' => ''];

    public ?TemporaryUploadedFile $file = null;

    public ?int $editingId = null;

    public function mount(): void
    {
        $this->authorize('enter-grades');
        if ($this->current === null) {
            $this->pair = (string) ($this->classes->keys()->first() ?? '');
        }
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    #[Computed]
    public function term(): ?Term
    {
        return Term::current()->first();
    }

    /**
     * The classes and subjects this user may set homework for, "streamId-subjectId" => label.
     *
     * @return BaseCollection<string, array{label: string, stream: Stream, subject: Subject}>
     */
    #[Computed]
    public function classes(): BaseCollection
    {
        $yearId = AcademicYear::current()->value('id');
        if ($yearId === null) {
            return collect();
        }

        return TaskRules::sheetsFor($this->user(), (int) $yearId)
            ->filter(fn (array $sheet) => HomeworkRules::canSet($this->user(), $sheet['stream'], $sheet['subject'], (int) $yearId))
            ->mapWithKeys(fn (array $sheet) => ["{$sheet['stream']->id}-{$sheet['subject']->id}" => [
                'label' => "{$sheet['stream']->full_name}: {$sheet['subject']->name}",
                'stream' => $sheet['stream'],
                'subject' => $sheet['subject'],
            ]]);
    }

    /**
     * @return array{stream: Stream, subject: Subject}|null
     */
    #[Computed]
    public function current(): ?array
    {
        $entry = $this->classes->get($this->pair);

        return $entry === null ? null : ['stream' => $entry['stream'], 'subject' => $entry['subject']];
    }

    /**
     * @return Collection<int, Homework>
     */
    #[Computed]
    public function homework(): Collection
    {
        if ($this->current === null || $this->term === null) {
            return new Collection;
        }

        return Homework::with('setter')->where('term_id', $this->term->id)
            ->where('stream_id', $this->current['stream']->id)->where('subject_id', $this->current['subject']->id)
            ->latest('id')->get();
    }

    public function updatedPair(): void
    {
        $this->cancel();
        unset($this->current, $this->homework);
    }

    public function edit(int $id): void
    {
        $item = $this->homework->firstWhere('id', $id);
        if ($item === null) {
            return;
        }
        $this->editingId = $item->id;
        $this->form = ['title' => $item->title, 'details' => (string) $item->details, 'due_on' => (string) $item->due_on?->toDateString()];
        $this->file = null;
        $this->resetErrorBag();
    }

    public function cancel(): void
    {
        $this->editingId = null;
        $this->form = ['title' => '', 'details' => '', 'due_on' => ''];
        $this->file = null;
        $this->resetErrorBag();
    }

    public function save(SetHomework $setHomework): void
    {
        $this->resetErrorBag();
        if ($this->current === null || $this->term === null) {
            return;
        }
        $editing = $this->editingId === null ? null : $this->homework->firstWhere('id', $this->editingId);

        try {
            $setHomework->handle($this->user(), $this->term, $this->current['stream'], $this->current['subject'], $this->form, $this->file, $editing);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: $editing === null ? __('Homework set. Parents can see it now.') : __('Homework updated.'));
        $this->cancel();
        unset($this->homework);
    }

    public function remove(int $id, SetHomework $setHomework): void
    {
        $item = $this->homework->firstWhere('id', $id);
        if ($item === null) {
            return;
        }
        $setHomework->remove($this->user(), $item);
        unset($this->homework);
        Flux::toast(text: __('Homework removed. Parents no longer see it.'));
    }

    public function render(): View
    {
        return view('livewire.homework.index');
    }
}
