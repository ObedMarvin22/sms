<?php

namespace App\Livewire\Boarding;

use App\Actions\Boarding\AllocateBed;
use App\Actions\Boarding\SetUpHouses;
use App\Enums\PermissionKey;
use App\Enums\Residence;
use App\Enums\StaffStatus;
use App\Models\Bed;
use App\Models\BedAllocation;
use App\Models\Dormitory;
use App\Models\House;
use App\Models\Staff;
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
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Boarding → Houses (boarding.manage): houses and their house masters, dormitories and beds,
 * and which boarder sleeps where. Click a bed to put a boarder in it or take them out.
 *
 * @property-read Collection<int, House> $houses
 * @property-read House|null $house
 * @property-read Collection<int, Staff> $staff
 * @property-read Collection<int, Student> $boarders
 * @property-read Bed|null $bed
 * @property-read int $unallocated
 * @property-read bool $offersBoarding
 */
#[Title('Boarding houses')]
class Houses extends Component
{
    #[Url(as: 'house')]
    public ?int $houseId = null;

    /** @var array{name: string, gender: string} */
    public array $houseForm = ['name' => '', 'gender' => ''];

    public ?int $editingHouseId = null;

    /** @var list<string> */
    public array $masterIds = [];

    public string $dormitoryName = '';

    /** @var array<int, array{from: string, to: string}> dormitory id => numbers */
    public array $beds = [];

    public ?int $bedId = null;

    public string $boarderSearch = '';

    public function mount(): void
    {
        $this->authorize(PermissionKey::BoardingManage->value);
        if ($this->house === null) {
            $this->houseId = $this->houses->first()?->id;
        }
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    #[Computed]
    public function offersBoarding(): bool
    {
        return (bool) SchoolSettings::for(app(CurrentSchool::class)->require())->get('offers_boarding', false);
    }

    /**
     * @return Collection<int, House>
     */
    #[Computed]
    public function houses(): Collection
    {
        return House::withCount('dormitories')->orderBy('name')->get();
    }

    #[Computed]
    public function house(): ?House
    {
        return $this->houseId === null ? null : House::with(['masters', 'dormitories.beds.currentAllocation.student'])->find($this->houseId);
    }

    /**
     * @return Collection<int, Staff>
     */
    #[Computed]
    public function staff(): Collection
    {
        return Staff::where('status', StaffStatus::Active)->orderBy('first_name')->get();
    }

    /**
     * Boarders without a bed, matching the search (for the bed picker).
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function boarders(): Collection
    {
        if ($this->bedId === null) {
            return new Collection;
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->boarderSearch)).'%';

        return Student::with('currentEnrolment.stream.schoolClass')
            ->where('residence', Residence::Boarding->value)
            ->whereNotIn('id', BedAllocation::current()->select('student_id'))
            ->when(trim($this->boarderSearch) !== '', fn ($q) => $q->where(fn ($s) => $s->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like])))
            ->orderBy('first_name')->limit(12)->get();
    }

    #[Computed]
    public function unallocated(): int
    {
        return Student::where('residence', Residence::Boarding->value)->whereNotIn('id', BedAllocation::current()->select('student_id'))->count();
    }

    #[Computed]
    public function bed(): ?Bed
    {
        return $this->bedId === null ? null : Bed::with(['dormitory.house', 'currentAllocation.student'])->find($this->bedId);
    }

    public function selectHouse(int $id): void
    {
        $this->houseId = $id;
        unset($this->house);
    }

    public function startHouse(?int $id = null): void
    {
        $house = $id === null ? null : House::find($id);
        $this->editingHouseId = $house?->id;
        $this->houseForm = ['name' => (string) $house?->name, 'gender' => (string) $house?->gender];
        $this->masterIds = $house === null ? [] : array_values(array_map(strval(...), $house->masters()->pluck('staff.id')->all()));
        $this->resetErrorBag();
        Flux::modal('house')->show();
    }

    public function saveHouse(SetUpHouses $setUp): void
    {
        $this->resetErrorBag();
        try {
            $house = $setUp->saveHouse($this->houseForm['name'], $this->houseForm['gender'], $this->editingHouseId === null ? null : House::find($this->editingHouseId));
            $setUp->setMasters($house, array_map(intval(...), $this->masterIds));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        $this->houseId = $house->id;
        unset($this->houses, $this->house);
        Flux::modal('house')->close();
        Flux::toast(variant: 'success', text: __(':house saved.', ['house' => $house->name]));
    }

    public function addDormitory(SetUpHouses $setUp): void
    {
        $this->resetErrorBag();
        if ($this->house === null) {
            return;
        }
        try {
            $setUp->addDormitory($this->house, $this->dormitoryName);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->dormitoryName = '';
        unset($this->house, $this->houses);
    }

    public function addBeds(int $dormitoryId, SetUpHouses $setUp): void
    {
        $this->resetErrorBag();
        $dormitory = Dormitory::findOrFail($dormitoryId);
        try {
            $added = $setUp->addBeds($dormitory, (int) ($this->beds[$dormitoryId]['from'] ?? 0), (int) ($this->beds[$dormitoryId]['to'] ?? 0));
        } catch (ValidationException $e) {
            $this->addError("beds.{$dormitoryId}", $e->getMessage());

            return;
        }
        unset($this->beds[$dormitoryId], $this->house);
        Flux::toast(text: trans_choice(':count bed added.|:count beds added.', $added));
    }

    public function openBed(int $id): void
    {
        $this->bedId = $id;
        $this->boarderSearch = '';
        unset($this->bed, $this->boarders);
        $this->resetErrorBag();
        Flux::modal('bed')->show();
    }

    public function allocate(int $studentId, AllocateBed $allocate): void
    {
        $this->resetErrorBag();
        if ($this->bed === null) {
            return;
        }
        try {
            $allocate->handle($this->user(), Student::findOrFail($studentId), $this->bed);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }
        $this->closeBed();
    }

    public function releaseBed(AllocateBed $allocate): void
    {
        $student = $this->bed?->currentAllocation?->student;
        if ($student === null) {
            return;
        }
        $allocate->release($this->user(), $student);
        $this->closeBed();
    }

    public function removeBed(SetUpHouses $setUp): void
    {
        if ($this->bed === null) {
            return;
        }
        try {
            $setUp->removeBed($this->bed);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->closeBed();
    }

    private function closeBed(): void
    {
        $this->bedId = null;
        unset($this->bed, $this->house, $this->unallocated, $this->boarders);
        Flux::modal('bed')->close();
    }

    public function render(): View
    {
        return view('livewire.boarding.houses');
    }
}
