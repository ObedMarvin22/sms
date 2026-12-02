<?php

namespace App\Livewire\Transport;

use App\Actions\Transport\SetRider;
use App\Actions\Transport\TransportRules;
use App\Enums\PermissionKey;
use App\Enums\RiderTrips;
use App\Enums\StudentStatus;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\Student;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Riders (Sprint 16, step 2): the pupils on each route, by stop, with the seats used on each
 * trip; put a pupil on a route, move them, or take them off.
 */
#[Title('Bus riders')]
class Riders extends Component
{
    #[Url(as: 'route')]
    public ?int $routeId = null;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $studentId = null;

    public string $pupilSearch = '';

    /** @var array{bus_route_id: string, route_stop_id: string, trips: string, must_be_met: bool} */
    public array $form = ['bus_route_id' => '', 'route_stop_id' => '', 'trips' => 'both', 'must_be_met' => false];

    public function mount(): void
    {
        abort_unless($this->user()->can(PermissionKey::TransportManage->value), 403);
        if ($this->routeId === null || ! BusRoute::whereKey($this->routeId)->exists()) {
            $this->routeId = $this->routes()->first()?->id;
        }
    }

    /**
     * @return Collection<int, BusRoute>
     */
    #[Computed]
    public function routes(): Collection
    {
        return BusRoute::with(['bus', 'stops'])->orderByDesc('active')->orderBy('name')->get()->toBase();
    }

    #[Computed]
    public function route(): ?BusRoute
    {
        return $this->routes()->firstWhere('id', $this->routeId);
    }

    /**
     * The route's riders, by stop in morning order, then by name.
     *
     * @return Collection<int, BusRider>
     */
    #[Computed]
    public function riders(): Collection
    {
        $route = $this->route();
        if ($route === null) {
            return collect();
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->search)).'%';
        $order = $route->stops->pluck('sequence', 'id');

        return BusRider::current()->with(['student.currentEnrolment.stream.schoolClass'])->where('bus_route_id', $route->id)
            ->when(trim($this->search) !== '', fn ($q) => $q->whereHas('student', fn ($s) => $s->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                ->orWhere('admission_number', 'like', $like)->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like])))
            ->get()
            ->sortBy(fn (BusRider $r) => sprintf('%05d %s', $order[$r->route_stop_id] ?? 0, mb_strtolower($r->student->full_name)))
            ->values()->toBase();
    }

    /**
     * @return array{morning: int, afternoon: int, seats: int|null}
     */
    public function seats(BusRoute $route): array
    {
        return ['morning' => TransportRules::tripRiders($route, 'morning'), 'afternoon' => TransportRules::tripRiders($route, 'afternoon'), 'seats' => $route->bus?->seats];
    }

    /**
     * Pupils at the school matching the search, for the pupil picker.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function pupils(): Collection
    {
        $term = trim($this->pupilSearch);
        if (mb_strlen($term) < 2) {
            return collect();
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        return Student::with('currentEnrolment.stream.schoolClass')->where('status', StudentStatus::Active->value)
            ->where(fn ($s) => $s->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('admission_number', 'like', $like)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like]))
            ->orderBy('first_name')->limit(8)->get()->toBase();
    }

    #[Computed]
    public function student(): ?Student
    {
        return $this->studentId === null ? null : Student::with('currentEnrolment.stream.schoolClass')->find($this->studentId);
    }

    /**
     * Where the chosen pupil rides now, if anywhere.
     */
    #[Computed]
    public function currentRide(): ?BusRider
    {
        return $this->studentId === null ? null : BusRider::current()->with(['route', 'stop'])->where('student_id', $this->studentId)->first();
    }

    public function selectRoute(int $id): void
    {
        $this->routeId = $id;
        unset($this->route, $this->riders);
    }

    public function startRider(?int $studentId = null): void
    {
        $this->resetErrorBag();
        $this->pupilSearch = '';
        $this->studentId = null;
        $this->form = ['bus_route_id' => (string) ($this->routeId ?? ''), 'route_stop_id' => '', 'trips' => RiderTrips::Both->value, 'must_be_met' => false];
        if ($studentId !== null) {
            $this->choosePupil($studentId);
        }
        Flux::modal('rider')->show();
    }

    public function choosePupil(int $id): void
    {
        $student = Student::with('currentEnrolment.stream.schoolClass')->findOrFail($id);
        $this->studentId = $student->id;
        unset($this->student, $this->currentRide);
        $ride = $this->currentRide();
        $this->form = $ride === null
            ? [...$this->form, 'must_be_met' => TransportRules::mustBeMetByDefault($student)]
            : ['bus_route_id' => (string) $ride->bus_route_id, 'route_stop_id' => (string) $ride->route_stop_id, 'trips' => $ride->trips->value, 'must_be_met' => $ride->must_be_met];
    }

    public function updatedFormBusRouteId(): void
    {
        $this->form['route_stop_id'] = '';
    }

    public function saveRider(SetRider $set): void
    {
        $student = $this->student();
        if ($student === null) {
            $this->addError('student', __('Choose the pupil.'));

            return;
        }
        try {
            $set->handle($this->user(), $student, $this->form);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->routeId = (int) $this->form['bus_route_id'];
        $this->studentId = null;
        $this->pupilSearch = '';
        unset($this->routes, $this->route, $this->riders, $this->student, $this->currentRide, $this->pupils);
        Flux::modal('rider')->close();
        Flux::toast(variant: 'success', text: __(':name is on the bus.', ['name' => $student->full_name]));
    }

    public function takeOff(int $studentId, SetRider $set): void
    {
        $student = Student::findOrFail($studentId);
        $set->remove($this->user(), $student);
        unset($this->routes, $this->route, $this->riders);
        Flux::toast(text: __(':name no longer takes the bus.', ['name' => $student->full_name]));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.transport.riders');
    }
}
