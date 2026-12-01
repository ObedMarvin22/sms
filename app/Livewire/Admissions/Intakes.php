<?php

namespace App\Livewire\Admissions;

use App\Actions\Admissions\SaveIntake;
use App\Enums\PermissionKey;
use App\Models\AdmissionIntake;
use App\Models\SchoolClass;
use App\Models\User;
use Carbon\CarbonImmutable;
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
 * Admissions → Open admissions (step 1): the classes taking applications, with their dates,
 * places, fee, documents and interview note.
 *
 * @property-read Collection<int, AdmissionIntake> $intakes
 * @property-read Collection<int, SchoolClass> $classes
 */
#[Title('Open admissions')]
class Intakes extends Component
{
    /** @var array{school_class_id: string, entry_year: string, opens_on: string, closes_on: string, places: string, fee: string, documents: string, note: string} */
    public array $form = ['school_class_id' => '', 'entry_year' => '', 'opens_on' => '', 'closes_on' => '', 'places' => '', 'fee' => '', 'documents' => '', 'note' => ''];

    #[Locked]
    public ?int $editingId = null;

    public function mount(): void
    {
        $this->authorize(PermissionKey::AdmissionsManage->value);
    }

    /**
     * @return Collection<int, AdmissionIntake>
     */
    #[Computed]
    public function intakes(): Collection
    {
        return AdmissionIntake::with('schoolClass')->orderByDesc('entry_year')->get()
            ->sortBy(fn (AdmissionIntake $i) => [$i->entry_year === '' ? 1 : 0, $i->schoolClass->sequence])->values();
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    #[Computed]
    public function classes(): Collection
    {
        return SchoolClass::orderBy('sequence')->get();
    }

    /**
     * The next September's year, e.g. "2027/2028" in the 2026/2027 school year.
     */
    public static function nextEntryYear(): string
    {
        $today = CarbonImmutable::today();
        $start = $today->month >= 9 ? $today->year + 1 : $today->year;

        return $start.'/'.($start + 1);
    }

    public function startCreate(): void
    {
        $this->editingId = null;
        $this->form = [
            'school_class_id' => (string) ($this->classes->first()->id ?? ''), 'entry_year' => self::nextEntryYear(),
            'opens_on' => today()->toDateString(), 'closes_on' => today()->addMonths(3)->toDateString(), 'places' => '', 'fee' => '',
            'documents' => "Birth certificate\nPassport photo\nLast report card", 'note' => '',
        ];
        $this->resetErrorBag();
        Flux::modal('intake')->show();
    }

    public function startEdit(int $id): void
    {
        $intake = AdmissionIntake::findOrFail($id);
        $this->editingId = $intake->id;
        $this->form = [
            'school_class_id' => (string) $intake->school_class_id, 'entry_year' => $intake->entry_year,
            'opens_on' => $intake->opens_on->toDateString(), 'closes_on' => $intake->closes_on->toDateString(),
            'places' => (string) ($intake->places ?? ''), 'fee' => $intake->fee->isZero() ? '' : $intake->fee->plain(),
            'documents' => implode("\n", $intake->documents), 'note' => (string) $intake->note,
        ];
        $this->resetErrorBag();
        Flux::modal('intake')->show();
    }

    public function save(SaveIntake $save): void
    {
        $this->resetErrorBag();
        try {
            $save->handle($this->user(), $this->form, $this->editingId === null ? null : AdmissionIntake::findOrFail($this->editingId));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        unset($this->intakes);
        Flux::modal('intake')->close();
        Flux::toast(variant: 'success', text: __('Saved. Parents can apply on the school\'s Apply page while it is open.'));
    }

    public function toggle(int $id, SaveIntake $save): void
    {
        $intake = AdmissionIntake::findOrFail($id);
        $save->close($this->user(), $intake, $intake->closed_at === null);
        unset($this->intakes);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.admissions.intakes');
    }
}
