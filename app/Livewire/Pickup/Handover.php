<?php

namespace App\Livewire\Pickup;

use App\Actions\Pickup\HandoverRules;
use App\Actions\Pickup\ReleaseChild;
use App\Enums\PermissionKey;
use App\Enums\PickupCollector;
use App\Models\Enrolment;
use App\Models\OneTimePickup;
use App\Models\Pickup;
use App\Models\Student;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Pickup → Handover (SPEC section 11): find a child, see in one place who may and who must not
 * collect them today (restrictions first, in red), check the person's face and PIN or code,
 * and release, or hold the child. Today's substitutes and handovers are listed alongside.
 * Gate staff and heads see the whole school; class teachers their own classes.
 *
 * @property-read Collection<int, Student> $matches
 * @property-read Student|null $student
 * @property-read array<string, mixed>|null $options
 * @property-read Collection<int, OneTimePickup> $substitutesToday
 * @property-read Collection<int, Pickup> $today
 */
#[Title('Handover')]
class Handover extends Component
{
    #[Url(as: 'child')]
    public ?int $studentId = null;

    public string $search = '';

    /** @var array<string, string> option key => code typed */
    public array $codes = [];

    /** @var array<string, bool> option key => face checked */
    public array $faces = [];

    public bool $again = false;

    /** @var array{name: string, reason: string} */
    public array $decision = ['name' => '', 'reason' => ''];

    /** @var array{name: string, notes: string} */
    public array $hold = ['name' => '', 'notes' => ''];

    public function mount(): void
    {
        $this->authorize(PermissionKey::PickupRelease->value);
        if ($this->student === null) {
            $this->studentId = null;
        }
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * Children this user may hand over, limited to their classes unless whole school.
     *
     * @return Builder<Student>
     */
    private function children(): Builder
    {
        $streams = HandoverRules::streamIdsFor($this->user());

        return Student::query()->with('currentEnrolment.stream.schoolClass')
            ->when($streams !== null, fn ($q) => $q->whereIn('id', Enrolment::current()->whereIn('stream_id', $streams)->select('student_id')));
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function matches(): Collection
    {
        $search = trim($this->search);
        if (mb_strlen($search) < 2) {
            return new Collection;
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return $this->children()
            ->where(fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('admission_number', 'like', $like)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like]))
            ->orderBy('first_name')->limit(10)->get();
    }

    #[Computed]
    public function student(): ?Student
    {
        return $this->studentId === null ? null : $this->children()->find($this->studentId);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function options(): ?array
    {
        return $this->student === null ? null : HandoverRules::optionsFor($this->student, now()->toImmutable());
    }

    /**
     * @return Collection<int, OneTimePickup>
     */
    #[Computed]
    public function substitutesToday(): Collection
    {
        return OneTimePickup::with(['students', 'guardian'])->openOn(now()->toImmutable())
            ->whereHas('students', fn ($q) => $q->whereIn('students.id', $this->children()->select('students.id')))
            ->get();
    }

    /**
     * @return Collection<int, Pickup>
     */
    #[Computed]
    public function today(): Collection
    {
        return Pickup::with(['student', 'handler'])->where('created_at', '>=', today())
            ->whereIn('student_id', $this->children()->select('students.id'))
            ->latest('id')->limit(30)->get();
    }

    public function choose(int $id): void
    {
        $this->studentId = $id;
        $this->search = '';
        $this->reset('codes', 'faces', 'again', 'decision', 'hold');
        $this->resetErrorBag();
        unset($this->student, $this->options);
    }

    public function release(string $kind, int $id, ReleaseChild $releaseChild): void
    {
        $this->resetErrorBag();
        $collector = PickupCollector::tryFrom($kind);
        if ($this->student === null || $collector === null) {
            return;
        }
        $key = "{$kind}-{$id}";

        try {
            $pickup = $releaseChild->handle($this->user(), $this->student, $collector, [
                'id' => $id,
                'code' => $this->codes[$key] ?? '',
                'face_checked' => (bool) ($this->faces[$key] ?? false),
                'again' => $this->again,
                'name' => $this->decision['name'],
                'reason' => $this->decision['reason'],
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(in_array($field, ['reason', 'again', 'exeat'], true) ? $field : "{$key}.{$field}", $messages[0]);
            }

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: __(':child released to :name. The parents have been told.', ['child' => $this->student->first_name, 'name' => $pickup->collector_name]));
        $this->finish();
    }

    public function holdChild(ReleaseChild $releaseChild): void
    {
        $this->resetErrorBag();
        if ($this->student === null) {
            return;
        }
        try {
            $releaseChild->hold($this->user(), $this->student, $this->hold['name'], $this->hold['notes']);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        Flux::modal('hold')->close();
        Flux::toast(variant: 'warning', text: __(':child is held at school. The parents have been told; a head decides what happens next.', ['child' => $this->student->first_name]));
        $this->finish();
    }

    public function canDecide(): bool
    {
        return $this->user()->can(PermissionKey::PickupRestrict->value);
    }

    private function finish(): void
    {
        $this->studentId = null;
        $this->reset('codes', 'faces', 'again', 'decision', 'hold');
        unset($this->student, $this->options, $this->today, $this->substitutesToday);
    }

    public function render(): View
    {
        return view('livewire.pickup.handover');
    }
}
