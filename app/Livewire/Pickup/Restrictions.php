<?php

namespace App\Livewire\Pickup;

use App\Actions\Pickup\RegisterSubstitute;
use App\Actions\Pickup\SetPickupRestriction;
use App\Actions\Pickup\SetSubstituteCutoff;
use App\Enums\PermissionKey;
use App\Models\PickupRestriction;
use App\Models\Student;
use App\Models\User;
use App\Support\Settings\SchoolSettings;
use App\Support\Tenancy\CurrentSchool;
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
 * Pickup → Restrictions (heads and administrators, pickup.restrict): who must not collect which
 * child, e.g. under a custody order. Shown prominently at handover; never shown to parents.
 *
 * @property-read Collection<int, PickupRestriction> $restrictions
 * @property-read Collection<int, Student> $matches
 * @property-read Student|null $student
 */
#[Title('Pickup restrictions')]
class Restrictions extends Component
{
    use WithFileUploads;

    public bool $showLifted = false;

    public string $studentSearch = '';

    public ?int $studentId = null;

    /** @var array{name: string, phone: string, description: string, reason: string} */
    public array $form = ['name' => '', 'phone' => '', 'description' => '', 'reason' => ''];

    public ?TemporaryUploadedFile $photo = null;

    /** Same-day substitutes must be named before this time (settings.manage). */
    public string $cutoff = RegisterSubstitute::DEFAULT_CUTOFF;

    public function mount(): void
    {
        $this->authorize(PermissionKey::PickupRestrict->value);
        $this->cutoff = RegisterSubstitute::cutoff(SchoolSettings::for(app(CurrentSchool::class)->require())->all());
    }

    public function canChangeSettings(): bool
    {
        return $this->user()->can(PermissionKey::SettingsManage->value);
    }

    public function saveCutoff(SetSubstituteCutoff $set): void
    {
        $this->authorize(PermissionKey::SettingsManage->value);
        $this->resetErrorBag('cutoff');
        try {
            $set->handle(app(CurrentSchool::class)->require(), $this->cutoff);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::toast(variant: 'success', text: __('Saved. Parents must name a same-day substitute before :time.', ['time' => $this->cutoff]));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return Collection<int, PickupRestriction>
     */
    #[Computed]
    public function restrictions(): Collection
    {
        return PickupRestriction::with(['student.currentEnrolment.stream.schoolClass', 'setter'])
            ->when(! $this->showLifted, fn ($q) => $q->inForce())
            ->latest('id')->get();
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function matches(): Collection
    {
        $search = trim($this->studentSearch);
        if (mb_strlen($search) < 2) {
            return new Collection;
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return Student::with('currentEnrolment.stream.schoolClass')
            ->where(fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('admission_number', 'like', $like)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like]))
            ->orderBy('first_name')->limit(8)->get();
    }

    #[Computed]
    public function student(): ?Student
    {
        return $this->studentId === null ? null : Student::with('currentEnrolment.stream.schoolClass')->find($this->studentId);
    }

    public function startAdd(): void
    {
        $this->reset('studentSearch', 'studentId', 'form', 'photo');
        $this->resetErrorBag();
        Flux::modal('restriction')->show();
    }

    public function choose(int $id): void
    {
        $this->studentId = $id;
        unset($this->student);
    }

    public function save(SetPickupRestriction $set): void
    {
        $this->resetErrorBag();
        if ($this->student === null) {
            $this->addError('student', __('Choose the child first.'));

            return;
        }
        try {
            $set->handle($this->user(), $this->student, $this->form, $this->photo);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        unset($this->restrictions);
        Flux::modal('restriction')->close();
        Flux::toast(variant: 'success', text: __('Restriction saved. It shows at handover from now on.'));
    }

    public function lift(int $id, SetPickupRestriction $set): void
    {
        $set->lift($this->user(), PickupRestriction::findOrFail($id));
        unset($this->restrictions);
        Flux::toast(text: __('Restriction lifted.'));
    }

    public function render(): View
    {
        return view('livewire.pickup.restrictions');
    }
}
