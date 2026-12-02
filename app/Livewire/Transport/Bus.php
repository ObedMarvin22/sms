<?php

namespace App\Livewire\Transport;

use App\Actions\Pickup\HandoverRules;
use App\Actions\Transport\RunTrip;
use App\Enums\TripStatus;
use App\Models\BusAbsence;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\BusTrip;
use App\Models\BusTripMark;
use App\Models\Exeat;
use App\Models\GuardianStudent;
use App\Models\OneTimePickup;
use App\Models\PickupPersonStudent;
use App\Models\PickupRestriction;
use App\Models\Student;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * My bus (Sprint 16, step 3): the attendant's phone screen for today's trip. Each rider in stop
 * order: on the bus or not here, then dropped off. A pupil who must be met is handed only to a
 * collector on their approved list (checked as at the gate) or brought back to school.
 */
#[Title('My bus')]
class Bus extends Component
{
    #[Url(as: 'route')]
    public ?int $routeId = null;

    #[Url(as: 'trip')]
    public string $trip = '';

    public ?int $handoverId = null;

    /** @var array{kind: string, id: string, code: string, face_checked: bool} */
    public array $collector = ['kind' => '', 'id' => '', 'code' => '', 'face_checked' => false];

    public function mount(): void
    {
        $routes = $this->routes();
        if ($this->routeId === null || $routes->firstWhere('id', $this->routeId) === null) {
            $this->routeId = $routes->first()?->id;
        }
        if (! in_array($this->trip, RunTrip::TRIPS, true)) {
            $this->trip = now()->hour < 12 ? 'morning' : 'afternoon';
        }
    }

    /**
     * @return Collection<int, BusRoute>
     */
    #[Computed]
    public function routes(): Collection
    {
        return RunTrip::routesFor($this->user());
    }

    #[Computed]
    public function route(): ?BusRoute
    {
        return $this->routes()->firstWhere('id', $this->routeId);
    }

    #[Computed]
    public function busTrip(): ?BusTrip
    {
        $route = $this->route();

        return $route === null ? null : BusTrip::with('route')->where(['bus_route_id' => $route->id, 'trip' => $this->trip])->whereDate('date', today())->first();
    }

    /**
     * @return Collection<int, array{rider: BusRider, mark: BusTripMark|null, away: BusAbsence|null}>
     */
    #[Computed]
    public function sheet(): Collection
    {
        $trip = $this->busTrip();

        return $trip === null ? collect() : RunTrip::sheet($trip);
    }

    #[Computed]
    public function handoverStudent(): ?Student
    {
        return $this->handoverId === null ? null : Student::find($this->handoverId);
    }

    /**
     * Who may collect the pupil being handed over, and who must not.
     *
     * @return array{restrictions: EloquentCollection<int, PickupRestriction>, guardians: EloquentCollection<int, GuardianStudent>, persons: EloquentCollection<int, PickupPersonStudent>, substitutes: EloquentCollection<int, OneTimePickup>, boarder: bool, exeat: Exeat|null}|null
     */
    #[Computed]
    public function options(): ?array
    {
        $student = $this->handoverStudent();

        return $student === null ? null : HandoverRules::optionsFor($student, now()->toImmutable());
    }

    public function choose(int $routeId, string $trip): void
    {
        $this->routeId = $routeId;
        $this->trip = in_array($trip, RunTrip::TRIPS, true) ? $trip : 'morning';
        $this->refresh();
    }

    public function start(RunTrip $run): void
    {
        $route = $this->route();
        if ($route === null) {
            return;
        }
        $this->attempt(fn () => $run->start($this->user(), $route, $this->trip));
        $this->refresh();
    }

    public function mark(int $studentId, string $status, RunTrip $run): void
    {
        $trip = $this->busTrip();
        $to = TripStatus::tryFrom($status);
        if ($trip === null || $to === null) {
            return;
        }
        $this->attempt(fn () => $run->mark($this->user(), $trip, Student::findOrFail($studentId), $to));
        $this->refresh();
    }

    public function startHandover(int $studentId): void
    {
        $this->resetErrorBag();
        $this->handoverId = $studentId;
        $this->collector = ['kind' => '', 'id' => '', 'code' => '', 'face_checked' => false];
        unset($this->handoverStudent, $this->options);
        Flux::modal('handover')->show();
    }

    public function pickCollector(string $kind, int $id): void
    {
        $this->collector = ['kind' => $kind, 'id' => (string) $id, 'code' => '', 'face_checked' => false];
        $this->resetErrorBag();
    }

    public function handOver(RunTrip $run): void
    {
        $trip = $this->busTrip();
        $student = $this->handoverStudent();
        if ($trip === null || $student === null) {
            return;
        }
        try {
            $run->mark($this->user(), $trip, $student, TripStatus::DroppedOff, $this->collector);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('handover')->close();
        Flux::toast(variant: 'success', text: __(':name handed to :who.', ['name' => $student->first_name, 'who' => $this->collectorName()]));
        $this->handoverId = null;
        $this->refresh();
    }

    public function backToSchool(RunTrip $run): void
    {
        $trip = $this->busTrip();
        $student = $this->handoverStudent();
        if ($trip === null || $student === null) {
            return;
        }
        $this->attempt(fn () => $run->mark($this->user(), $trip, $student, TripStatus::BackToSchool, ['note' => __('Nobody approved at the stop')]));
        Flux::modal('handover')->close();
        $this->handoverId = null;
        $this->refresh();
    }

    public function finish(RunTrip $run): void
    {
        $trip = $this->busTrip();
        if ($trip === null) {
            return;
        }
        if ($this->attempt(fn () => $run->finish($this->user(), $trip))) {
            Flux::toast(variant: 'success', text: $this->trip === 'morning' ? __('Everyone on the bus is marked at school.') : __('Trip finished.'));
        }
        $this->refresh();
    }

    private function collectorName(): string
    {
        $options = $this->options();
        $id = (int) $this->collector['id'];
        if ($options === null) {
            return '';
        }

        return (string) match ($this->collector['kind']) {
            'guardian' => $options['guardians']->firstWhere('guardian_id', $id)?->guardian->name,
            'pickup_person' => $options['persons']->firstWhere('pickup_person_id', $id)?->person->name,
            'substitute' => $options['substitutes']->firstWhere('id', $id)?->name,
            default => '',
        };
    }

    private function attempt(callable $fn): bool
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: (string) collect($e->errors())->flatten()->first());

            return false;
        }

        return true;
    }

    private function refresh(): void
    {
        unset($this->route, $this->busTrip, $this->sheet);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.transport.bus');
    }
}
