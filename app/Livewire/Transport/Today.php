<?php

namespace App\Livewire\Transport;

use App\Actions\Transport\TransportRules;
use App\Enums\PermissionKey;
use App\Enums\TripStatus;
use App\Models\BusRoute;
use App\Models\BusTrip;
use App\Models\BusTripMark;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * @phpstan-type TripCell array{trip: BusTrip|null, riders: int, counts: array{on: int, dropped: int, not_here: int, returned: int, unmarked: int}}
 *
 * Transport today (Sprint 16, step 3): every running route's morning and afternoon trip, how
 * many pupils are on the bus, dropped off or not here, and pupils brought back to school, who
 * now wait at the gate. Refreshes every 15 seconds.
 */
#[Title('Transport today')]
class Today extends Component
{
    public function mount(): void
    {
        abort_unless($this->user()->can(PermissionKey::TransportManage->value), 403);
    }

    /**
     * @return Collection<int, array{route: BusRoute, trips: array{morning: TripCell, afternoon: TripCell}}>
     */
    public function board(): Collection
    {
        $trips = BusTrip::whereDate('date', today())->get()->groupBy('bus_route_id');
        $marks = BusTripMark::whereIn('bus_trip_id', $trips->flatten()->pluck('id'))->get()->groupBy('bus_trip_id');

        return BusRoute::with('bus')->where('active', true)->orderBy('name')->get()->map(function (BusRoute $route) use ($trips, $marks) {
            $cell = function (string $t) use ($route, $trips, $marks): array {
                $trip = $trips->get($route->id)?->firstWhere('trip', $t);
                $counts = $trip === null ? collect() : ($marks->get($trip->id) ?? collect())->countBy(fn (BusTripMark $m) => $m->status->value);
                $riders = TransportRules::tripRiders($route, $t);

                return ['trip' => $trip, 'riders' => $riders, 'counts' => [
                    'on' => (int) $counts->get('on', 0), 'dropped' => (int) $counts->get('dropped', 0), 'not_here' => (int) $counts->get('not_here', 0),
                    'returned' => (int) $counts->get('returned', 0), 'unmarked' => max(0, $riders - (int) $counts->sum()),
                ]];
            };

            return ['route' => $route, 'trips' => ['morning' => $cell('morning'), 'afternoon' => $cell('afternoon')]];
        })->toBase();
    }

    /**
     * Pupils brought back to school today: they wait to be collected at the gate.
     *
     * @return Collection<int, BusTripMark>
     */
    public function backAtSchool(): Collection
    {
        return BusTripMark::with(['student', 'stop', 'trip.route'])->where('status', TripStatus::BackToSchool->value)
            ->whereHas('trip', fn ($q) => $q->whereDate('date', today()))->orderBy('marked_at')->get()->toBase();
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.transport.today');
    }
}
