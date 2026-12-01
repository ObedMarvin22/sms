<?php

namespace App\Livewire\Timetable;

use App\Actions\Timetable\SaveBellSchedule;
use App\Enums\PeriodKind;
use App\Enums\PermissionKey;
use App\Models\BellSchedule;
use App\Models\SchoolClass;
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
 * School setup → Bell schedules (timetable step 1): the school day's periods, breaks and
 * assembly, and which day each class follows.
 *
 * @property-read Collection<int, BellSchedule> $schedules
 * @property-read Collection<int, SchoolClass> $classes
 */
#[Title('Bell schedules')]
class BellSchedules extends Component
{
    public string $name = '';

    /** @var list<array{id: int|null, kind: string, label: string, starts_at: string, ends_at: string}> */
    public array $periods = [];

    #[Locked]
    public ?int $editingId = null;

    public function mount(): void
    {
        $this->authorize(PermissionKey::SettingsManage->value);
    }

    /**
     * @return Collection<int, BellSchedule>
     */
    #[Computed]
    public function schedules(): Collection
    {
        return BellSchedule::with('periods')->withCount('classes')->orderByDesc('is_default')->orderBy('name')->get();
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
     * @return list<PeriodKind>
     */
    public function kinds(): array
    {
        return PeriodKind::cases();
    }

    public function setUpDefaults(SaveBellSchedule $save): void
    {
        $made = $save->setUpDefaults($this->user());
        unset($this->schedules, $this->classes);
        Flux::toast(variant: 'success', text: $made > 0 ? __('The usual school days are set up. Adjust the times to match your school.') : __('Every class now follows a school day.'));
    }

    public function startCreate(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->periods = [
            ['id' => null, 'kind' => 'lesson', 'label' => 'Period 1', 'starts_at' => '08:00', 'ends_at' => '08:40'],
        ];
        $this->resetErrorBag();
        Flux::modal('bell-schedule')->show();
    }

    public function startEdit(int $id): void
    {
        $schedule = BellSchedule::with('periods')->findOrFail($id);
        $this->editingId = $schedule->id;
        $this->name = $schedule->name;
        $this->periods = array_values($schedule->periods->map(fn ($p) => [
            'id' => $p->id, 'kind' => $p->kind->value, 'label' => $p->label,
            'starts_at' => substr($p->starts_at, 0, 5), 'ends_at' => substr($p->ends_at, 0, 5),
        ])->all());
        $this->resetErrorBag();
        Flux::modal('bell-schedule')->show();
    }

    /**
     * A new row after the last, starting when it ends.
     */
    public function addRow(): void
    {
        $last = end($this->periods);
        $start = $last === false ? '08:00' : $last['ends_at'];
        $lessons = count(array_filter($this->periods, fn ($p) => $p['kind'] === 'lesson'));
        $this->periods[] = ['id' => null, 'kind' => 'lesson', 'label' => 'Period '.($lessons + 1), 'starts_at' => $start, 'ends_at' => $this->addMinutes($start, 40)];
    }

    public function removeRow(int $index): void
    {
        $this->periods = array_values(array_filter($this->periods, fn (int $key) => $key !== $index, ARRAY_FILTER_USE_KEY));
    }

    public function save(SaveBellSchedule $save): void
    {
        $this->resetErrorBag();
        try {
            $save->handle($this->user(), ['name' => $this->name, 'periods' => $this->periods], $this->editingId === null ? null : BellSchedule::findOrFail($this->editingId));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        unset($this->schedules);
        Flux::modal('bell-schedule')->close();
        Flux::toast(variant: 'success', text: __('Saved.'));
    }

    public function makeDefault(int $id, SaveBellSchedule $save): void
    {
        $save->makeDefault($this->user(), BellSchedule::findOrFail($id));
        unset($this->schedules);
    }

    public function delete(int $id, SaveBellSchedule $save): void
    {
        try {
            $save->delete($this->user(), BellSchedule::findOrFail($id));
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: (string) collect($e->errors())->flatten()->first());

            return;
        }
        unset($this->schedules, $this->classes);
        Flux::toast(text: __('Removed. Its classes follow the default now.'));
    }

    public function assign(int $classId, string $scheduleId, SaveBellSchedule $save): void
    {
        try {
            $save->assign($this->user(), SchoolClass::findOrFail($classId), $scheduleId === '' ? null : BellSchedule::findOrFail((int) $scheduleId));
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: (string) collect($e->errors())->flatten()->first());
        }
        unset($this->classes, $this->schedules);
    }

    private function addMinutes(string $time, int $minutes): string
    {
        [$h, $m] = array_map(intval(...), explode(':', $time) + [0, 0]);
        $total = min(23 * 60 + 59, $h * 60 + $m + $minutes);

        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.timetable.bell-schedules');
    }
}
