<?php

namespace App\Livewire\Announcements;

use App\Actions\Announcements\AnnouncementRules;
use App\Actions\Announcements\PublishDocument;
use App\Enums\PermissionKey;
use App\Models\SchoolClass;
use App\Models\SchoolDocument;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Parents → Documents: booklists, rules and uniform lists parents can open in the app, for the
 * whole school or chosen classes. Heads and administrators publish and withdraw them.
 *
 * @property-read Collection<int, SchoolDocument> $documents
 * @property-read Collection<int, SchoolClass> $classes
 */
#[Title('School documents')]
class Documents extends Component
{
    use WithFileUploads;

    /** @var array{title: string, description: string, class_ids: list<string>} */
    public array $form = ['title' => '', 'description' => '', 'class_ids' => []];

    public ?TemporaryUploadedFile $file = null;

    public function mount(): void
    {
        $this->authorize(PermissionKey::AnnouncementsSend->value);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function canPublish(): bool
    {
        return AnnouncementRules::canSendToSchool($this->user());
    }

    /**
     * @return Collection<int, SchoolDocument>
     */
    #[Computed]
    public function documents(): Collection
    {
        return SchoolDocument::with('uploader')->latest('id')->limit(100)->get();
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    #[Computed]
    public function classes(): Collection
    {
        return SchoolClass::orderBy('sequence')->get();
    }

    public function startCreate(): void
    {
        $this->reset('form', 'file');
        $this->resetErrorBag();
        Flux::modal('document')->show();
    }

    public function publish(PublishDocument $publish): void
    {
        $this->resetErrorBag();
        try {
            $publish->handle($this->user(), $this->form, $this->file);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }
        unset($this->documents);
        Flux::modal('document')->close();
        Flux::toast(variant: 'success', text: __('Published. Parents can open it in the app now.'));
    }

    public function withdraw(int $id, PublishDocument $publish): void
    {
        $publish->withdraw($this->user(), SchoolDocument::findOrFail($id));
        unset($this->documents);
        Flux::toast(text: __('Withdrawn. Parents no longer see it.'));
    }

    public function render(): View
    {
        return view('livewire.announcements.documents');
    }
}
