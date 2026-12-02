<?php

namespace App\Actions\Transport;

use App\Actions\Fees\SetFeeOption;
use App\Enums\PermissionKey;
use App\Enums\RiderTrips;
use App\Enums\StudentStatus;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\RouteStop;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts a pupil on a bus route at a stop, or takes them off (Sprint 16, step 2). A bus never takes
 * more riders on a trip than its seats. The route's Transport fee item is ticked for the pupil,
 * and unticked when they leave the route (Obed's choice A). A change ends the old row and starts
 * a new one, so the history is kept; every change is logged.
 */
class SetRider
{
    public function __construct(private SetFeeOption $feeOption) {}

    /**
     * @param  array{bus_route_id?: int|string|null, route_stop_id?: int|string|null, trips?: string|null, must_be_met?: bool|null}  $data
     */
    public function handle(User $by, Student $student, array $data): BusRider
    {
        self::authorize($by);
        if ($student->status !== StudentStatus::Active) {
            throw ValidationException::withMessages(['student' => "{$student->full_name} is not at the school now."]);
        }
        $route = BusRoute::with('bus')->find((int) ($data['bus_route_id'] ?? 0));
        if ($route === null || ! $route->active) {
            throw ValidationException::withMessages(['bus_route_id' => 'Choose a route that is running.']);
        }
        $stop = RouteStop::where('bus_route_id', $route->id)->find((int) ($data['route_stop_id'] ?? 0));
        if ($stop === null) {
            throw ValidationException::withMessages(['route_stop_id' => 'Choose the stop on this route.']);
        }
        $trips = RiderTrips::tryFrom((string) ($data['trips'] ?? ''));
        if ($trips === null) {
            throw ValidationException::withMessages(['trips' => 'Choose which trips they ride.']);
        }
        $mustBeMet = $data['must_be_met'] ?? TransportRules::mustBeMetByDefault($student);

        return DB::transaction(function () use ($by, $student, $route, $stop, $trips, $mustBeMet): BusRider {
            // Lock the route so two people adding pupils at once cannot overfill the bus.
            BusRoute::whereKey($route->id)->lockForUpdate()->first();
            if ($route->bus !== null) {
                foreach (TransportRules::TRIPS as $trip) {
                    if ($trips->rides($trip) && TransportRules::tripRiders($route, $trip, $student->id) + 1 > $route->bus->seats) {
                        throw ValidationException::withMessages(['bus_route_id' => "{$route->bus->name} is full on the {$trip} trip ({$route->bus->seats} seats)."]);
                    }
                }
            }

            $old = BusRider::current()->where('student_id', $student->id)->with('route')->first();
            if ($old !== null && $old->bus_route_id === $route->id && $old->route_stop_id === $stop->id && $old->trips === $trips && $old->must_be_met === $mustBeMet) {
                return $old;
            }
            if ($old !== null) {
                $this->end($old, $old->bus_route_id === $route->id ? null : $student);
            }
            $rider = BusRider::create([
                'student_id' => $student->id, 'bus_route_id' => $route->id, 'route_stop_id' => $stop->id, 'trips' => $trips,
                'must_be_met' => $mustBeMet, 'starts_on' => CarbonImmutable::today(), 'added_by' => $by->id,
            ]);
            if ($route->feeItem !== null) {
                $this->feeOption->handle($student, $route->feeItem, true);
            }

            return $rider;
        });
    }

    /**
     * Takes the pupil off the bus from today, and unticks the route's fee item.
     */
    public function remove(User $by, Student $student): void
    {
        self::authorize($by);
        $rider = BusRider::current()->where('student_id', $student->id)->with('route')->first();
        if ($rider !== null) {
            DB::transaction(fn () => $this->end($rider, $student));
        }
    }

    /**
     * Ends a ride; with a student, also unticks the old route's fee item.
     */
    private function end(BusRider $rider, ?Student $untickFor): void
    {
        $today = CarbonImmutable::today();
        if ($rider->starts_on->gte($today)) {
            $rider->delete(); // started today: nothing to keep (the delete is logged)
        } else {
            $rider->update(['ends_on' => $today->subDay()]);
        }
        if ($untickFor !== null && $rider->route->feeItem !== null) {
            $this->feeOption->handle($untickFor, $rider->route->feeItem, false);
        }
    }

    public static function authorize(User $user): void
    {
        if (! $user->can(PermissionKey::TransportManage->value)) {
            throw new AuthorizationException('Only staff who manage transport can put pupils on a bus.');
        }
    }
}
