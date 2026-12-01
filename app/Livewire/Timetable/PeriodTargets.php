<?php

namespace App\Livewire\Timetable;

use App\Actions\Timetable\SavePeriodTargets;
use App\Enums\PermissionKey;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * School setup → Periods a week (timetable step 2): how many periods each subject gets in a
 * class, with the week's total and the streams still missing a teacher for a subject.
 *
 * @property-read Collection<int, SchoolClass> $classes
 * @property-read SchoolClass|null $schoolClass
 * @property-read array{rows: list<array{subject: Subject, periods: int, missing: list<string>}>, total: int, capacity: int|null, electives: bool}|null $summary
 */
#[Title('Periods a week')]
class PeriodTargets extends Component
{
    #[Url(as: 'class')]
    public string $classId = '';

    /** @var array<int, string> subject id => periods a week */
    public array $periods = [];

    public function mount(): void
    {
        $this->authorize(PermissionKey::SettingsManage->value);
        if ($this->classId === '' || $this->schoolClass === null) {
            $this->classId = (string) ($this->classes->first()->id ?? '');
        }
        $this->load();
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    #[Computed]
    public function classes(): Collection
    {
        return SchoolClass::orderBy('sequence')->get();
    }

    #[Computed]
    public function schoolClass(): ?SchoolClass
    {
        return $this->classId === '' ? null : SchoolClass::find((int) $this->classId);
    }

    /**
     * @return array{rows: list<array{subject: Subject, periods: int, missing: list<string>}>, total: int, capacity: int|null, electives: bool}|null
     */
    #[Computed]
    public function summary(): ?array
    {
        return $this->schoolClass === null ? null : SavePeriodTargets::summary($this->schoolClass);
    }

    public function updatedClassId(): void
    {
        unset($this->schoolClass, $this->summary);
        $this->resetErrorBag();
        $this->load();
    }

    public function save(SavePeriodTargets $save): void
    {
        if ($this->schoolClass === null) {
            return;
        }
        $this->resetErrorBag();
        try {
            $save->handle($this->user(), $this->schoolClass, $this->periods);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        unset($this->summary);
        Flux::toast(variant: 'success', text: __('Saved.'));
    }

    public function fillDefaults(SavePeriodTargets $save): void
    {
        $added = $save->fillDefaults($this->user());
        unset($this->summary);
        $this->load();
        Flux::toast(variant: 'success', text: $added === 0 ? __('Every subject already has a number.') : trans_choice(':count subject filled in with the usual number.|:count subjects filled in with the usual numbers.', $added));
    }

    private function load(): void
    {
        $this->periods = [];
        foreach ($this->summary['rows'] ?? [] as $row) {
            $this->periods[$row['subject']->id] = (string) $row['periods'];
        }
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.timetable.period-targets');
    }
}
