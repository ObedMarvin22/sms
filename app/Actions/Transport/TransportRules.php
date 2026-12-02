<?php

namespace App\Actions\Transport;

use App\Enums\SchoolLevel;
use App\Models\Bus;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\RouteStop;
use App\Models\Student;
use Carbon\CarbonInterface;

/**
 * How many pupils ride, and who must be met (Sprint 16). A bus may serve more than one route
 * (a first and a second round), so its seats are checked against each route's fuller trip,
 * not the routes added together.
 */
final class TransportRules
{
    public const TRIPS = ['morning', 'afternoon'];

    /** Classes whose pupils are only handed to an approved pickup person (Obed's choice D). */
    public const MET_LEVELS = [SchoolLevel::Creche, SchoolLevel::Nursery, SchoolLevel::Kg];

    /**
     * The fullest trip of any route this bus serves.
     */
    public static function busRiders(?Bus $bus): int
    {
        if ($bus === null) {
            return 0;
        }

        return (int) BusRoute::where('bus_id', $bus->id)->get()->map(fn (BusRoute $r) => self::routeRiders($r))->max();
    }

    /**
     * The fuller of the route's two trips.
     */
    public static function routeRiders(BusRoute $route): int
    {
        return max(array_map(fn (string $t) => self::tripRiders($route, $t), self::TRIPS));
    }

    public static function tripRiders(BusRoute $route, string $trip, ?int $exceptStudentId = null): int
    {
        return BusRider::current()->where('bus_route_id', $route->id)->onTrip($trip)
            ->when($exceptStudentId !== null, fn ($q) => $q->where('student_id', '!=', $exceptStudentId))->count();
    }

    public static function stopRiders(RouteStop $stop): int
    {
        return BusRider::current()->where('route_stop_id', $stop->id)->count();
    }

    /**
     * The default for a new rider: Creche, Nursery and KG pupils must be met.
     */
    public static function mustBeMetByDefault(Student $student): bool
    {
        $level = $student->currentEnrolment?->stream?->schoolClass?->level;

        return $level !== null && in_array($level, self::MET_LEVELS, true);
    }

    /**
     * A pupil who leaves the school stops riding (each row ended, so it is logged).
     */
    public static function endRides(Student $student, CarbonInterface $on): void
    {
        foreach (BusRider::current()->where('student_id', $student->id)->get() as $rider) {
            $rider->update(['ends_on' => $rider->starts_on->max($on)]);
        }
    }
}
