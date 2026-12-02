<?php

namespace App\Actions\Transport;

use App\Actions\Pickup\PickupRules;
use App\Actions\Pickup\ReleaseChild;
use App\Actions\Timetable\TimetableAccess;
use App\Enums\PermissionKey;
use App\Enums\PickupCollector;
use App\Enums\TripStatus;
use App\Models\BusAbsence;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\BusTrip;
use App\Models\BusTripMark;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Notifications\BusUpdate;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Today's bus trips (Sprint 16, step 3). The attendant or driver of a route (or the office)
 * marks each rider on the bus or not here, then dropped off, at school in the morning or at their
 * stop in the afternoon. A pupil who must be met is only dropped off to a named collector from
 * their approved pickup list, checked as at the gate; with nobody there they come back to school.
 * A trip cannot finish with a pupil still on the bus. Every mark is logged.
 */
class RunTrip
{
    public const TRIPS = TransportRules::TRIPS;

    public function __construct(private ReleaseChild $release) {}

    public function start(User $by, BusRoute $route, string $trip): BusTrip
    {
        self::authorize($by, $route);
        if (! in_array($trip, self::TRIPS, true)) {
            throw ValidationException::withMessages(['trip' => 'Choose the morning or afternoon trip.']);
        }
        if (! $route->active) {
            throw ValidationException::withMessages(['trip' => "{$route->name} is not running."]);
        }

        return BusTrip::firstOrCreate(
            ['bus_route_id' => $route->id, 'date' => CarbonImmutable::today()->toDateString(), 'trip' => $trip],
            ['started_at' => now(), 'started_by' => $by->id],
        );
    }

    /**
     * Today's riders on this trip in the order the bus reaches their stops (reversed in the
     * afternoon), with any mark so far.
     *
     * @return Collection<int, array{rider: BusRider, mark: BusTripMark|null, away: BusAbsence|null}>
     */
    public static function sheet(BusTrip $trip): Collection
    {
        $marks = BusTripMark::where('bus_trip_id', $trip->id)->get()->keyBy('student_id');
        $away = ReportBusAbsence::awayOn($trip->date, $trip->trip);
        $riders = BusRider::current()->onTrip($trip->trip)->where('bus_route_id', $trip->bus_route_id)
            ->with(['student', 'stop'])->get()
            ->sortBy(fn (BusRider $r) => sprintf('%05d %s', $trip->trip === 'morning' ? $r->stop->sequence : 10000 - $r->stop->sequence, mb_strtolower($r->student->full_name)));

        return $riders->values()->map(fn (BusRider $r) => ['rider' => $r, 'mark' => $marks->get($r->student_id), 'away' => $away[$r->student_id] ?? null])->toBase();
    }

    /**
     * @param  array{kind?: string|null, id?: int|string|null, code?: string|null, face_checked?: bool, note?: string|null}  $input
     */
    public function mark(User $by, BusTrip $trip, Student $student, TripStatus $status, array $input = []): BusTripMark
    {
        $route = $trip->route;
        self::authorize($by, $route, $trip);
        if (! $trip->date->isToday()) {
            throw ValidationException::withMessages(['trip' => 'Only today\'s trips can be marked.']);
        }
        $rider = BusRider::current()->onTrip($trip->trip)->where(['bus_route_id' => $route->id, 'student_id' => $student->id])->first()
            ?? throw ValidationException::withMessages(['student' => "{$student->full_name} does not ride this trip."]);
        $mark = BusTripMark::where(['bus_trip_id' => $trip->id, 'student_id' => $student->id])->first();
        $was = $mark?->status;

        $collector = [];
        if ($status === TripStatus::DroppedOff || $status === TripStatus::BackToSchool) {
            if ($was !== TripStatus::OnBoard) {
                throw ValidationException::withMessages(['status' => "Mark {$student->first_name} on the bus first."]);
            }
            if ($status === TripStatus::BackToSchool && $trip->trip === 'morning') {
                throw ValidationException::withMessages(['status' => 'In the morning every pupil on the bus arrives at school.']);
            }
            if ($status === TripStatus::DroppedOff && $trip->trip === 'afternoon' && $rider->must_be_met) {
                $kind = PickupCollector::tryFrom((string) ($input['kind'] ?? ''));
                if ($kind === null || ! in_array($kind, [PickupCollector::Guardian, PickupCollector::PickupPerson, PickupCollector::Substitute], true)) {
                    throw ValidationException::withMessages(['kind' => "{$student->first_name} must be met. Choose who is collecting from the approved list, or bring them back to school."]);
                }
                $collector = $this->release->verifyCollector($by, $student, $kind, $input);
            }
        } elseif ($was === TripStatus::DroppedOff || $was === TripStatus::BackToSchool) {
            throw ValidationException::withMessages(['status' => "{$student->first_name} has already left the bus."]);
        }

        $note = trim((string) ($input['note'] ?? ''));

        $saved = DB::transaction(function () use ($by, $trip, $student, $status, $rider, $mark, $collector, $note): BusTripMark {
            $mark ??= new BusTripMark(['bus_trip_id' => $trip->id, 'student_id' => $student->id]);
            $mark->fill([
                'route_stop_id' => $rider->route_stop_id, 'status' => $status, 'must_be_met' => $rider->must_be_met,
                'collector_kind' => $collector['collector_kind'] ?? null, 'guardian_id' => $collector['guardian_id'] ?? null,
                'pickup_person_id' => $collector['pickup_person_id'] ?? null, 'one_time_pickup_id' => $collector['one_time_pickup_id'] ?? null,
                'collector_name' => $collector['collector_name'] ?? null, 'note' => $note === '' ? null : mb_substr($note, 0, 200),
                'marked_at' => now(), 'marked_by' => $by->id,
            ])->save();
            if ($trip->finished_at !== null && $status === TripStatus::OnBoard) {
                $trip->update(['finished_at' => null, 'finished_by' => null]); // a correction reopens it
            }

            return $mark;
        });
        if ($was !== $status) {
            self::tell($saved);
        }

        return $saved;
    }

    /**
     * Ends the trip. In the morning everyone on the bus is marked at school; in the afternoon
     * nobody may still be on the bus. Riders never marked are left unmarked (shown as such).
     */
    public function finish(User $by, BusTrip $trip): BusTrip
    {
        self::authorize($by, $trip->route, $trip);
        $onBoard = BusTripMark::with('student')->where(['bus_trip_id' => $trip->id, 'status' => TripStatus::OnBoard->value])->get();
        if ($trip->trip === 'afternoon' && $onBoard->isNotEmpty()) {
            throw ValidationException::withMessages(['finish' => 'Still on the bus: '.$onBoard->map(fn ($m) => $m->student->full_name)->join(', ', ' and ').'. Drop them off or bring them back to school.']);
        }

        DB::transaction(function () use ($by, $trip, $onBoard): void {
            foreach ($onBoard as $mark) {
                $mark->update(['status' => TripStatus::DroppedOff, 'marked_at' => now(), 'marked_by' => $by->id]);
            }
            $trip->update(['finished_at' => now(), 'finished_by' => $by->id]);
        });
        foreach ($onBoard as $mark) {
            self::tell($mark);
        }

        return $trip;
    }

    /**
     * Parents hear when their child gets on or off the bus, or is brought back to school
     * (Obed's choice E); "not here" is not sent (the parent usually knows why).
     */
    private static function tell(BusTripMark $mark): void
    {
        if ($mark->status === TripStatus::NotHere) {
            return;
        }
        $mark->loadMissing(['student', 'stop', 'trip']);
        foreach (Guardian::whereIn('id', PickupRules::guardiansOf([$mark->student_id]))->get() as $guardian) {
            $guardian->notify(new BusUpdate($mark));
        }
    }

    /**
     * The office (transport.manage) may mark any route; an attendant or driver only their own.
     */
    public static function canRun(User $user, BusRoute $route): bool
    {
        if ($user->can(PermissionKey::TransportManage->value)) {
            return true;
        }
        $staff = TimetableAccess::staffFor($user);

        return $user->can(PermissionKey::TransportBoard->value) && $staff !== null
            && in_array($staff->id, [$route->driver_staff_id, $route->attendant_staff_id], true);
    }

    /**
     * The running routes this user may mark, by name.
     *
     * @return Collection<int, BusRoute>
     */
    public static function routesFor(User $user): Collection
    {
        return BusRoute::with('bus')->where('active', true)->orderBy('name')->get()
            ->filter(fn (BusRoute $r) => self::canRun($user, $r))->values()->toBase();
    }

    public static function authorize(User $user, BusRoute $route, ?BusTrip $trip = null): void
    {
        if (! self::canRun($user, $route)) {
            throw new AuthorizationException('Only this route\'s attendant or driver, or the office, can mark this trip.');
        }
        if ($trip !== null && $trip->bus_route_id !== $route->id) {
            throw new AuthorizationException('That trip is on another route.');
        }
    }
}
