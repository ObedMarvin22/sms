<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ParentApp\FindParentChild;
use App\Actions\Pickup\PickupRules;
use App\Actions\Transport\ReportBusAbsence;
use App\Actions\Transport\TransportRules;
use App\Enums\RiderTrips;
use App\Models\BusAbsence;
use App\Models\BusRider;
use App\Models\BusTripMark;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Bus section of the parent app (Sprint 16, step 4): each of the family's children who
 * rides, their route, stop and times, today's trips so far, and the days they will not take the
 * bus. A parent sees only their own children's bus; one with full access can say "not today".
 */
class BusController extends ParentController
{
    public function index(Request $request): JsonResponse
    {
        $guardian = $this->guardian($request);
        $childIds = FindParentChild::visibleLinks($guardian)->pluck('student_id')->map(intval(...))->all();
        $managed = PickupRules::managedChildIds($guardian);
        $today = CarbonImmutable::today();

        $riders = BusRider::current()->with(['student', 'stop', 'route.bus', 'route.driver', 'route.attendant'])->whereIn('student_id', $childIds)->get()
            ->sortBy(fn (BusRider $r) => $r->student->first_name)->values();
        $marks = BusTripMark::with(['trip', 'stop'])->whereIn('student_id', $riders->pluck('student_id'))
            ->whereHas('trip', fn ($q) => $q->whereDate('date', $today))->get()->groupBy('student_id');
        $away = BusAbsence::whereIn('student_id', $riders->pluck('student_id'))->whereDate('date', '>=', $today)->orderBy('date')->get()->groupBy('student_id');
        $time = fn (?string $t) => $t === null ? null : substr($t, 0, 5);

        return response()->json([
            'data' => $riders->map(fn (BusRider $r) => [
                'child' => ['id' => $r->student_id, 'name' => $r->student->first_name],
                'route' => $r->route->name,
                'bus' => $r->route->bus === null ? null : ['name' => $r->route->bus->name, 'registration' => $r->route->bus->registration],
                'driver' => $r->route->driver?->full_name,
                'attendant' => $r->route->attendant?->full_name,
                'stop' => ['name' => $r->stop->name, 'morning_at' => $time($r->stop->morning_at), 'afternoon_at' => $time($r->stop->afternoon_at)],
                'trips' => $r->trips->value,
                'trips_label' => $r->trips->label(),
                'must_be_met' => $r->must_be_met,
                'can_change' => in_array($r->student_id, $managed, true),
                'today' => collect(TransportRules::TRIPS)->mapWithKeys(function (string $trip) use ($r, $marks) {
                    $mark = ($marks->get($r->student_id) ?? collect())->first(fn (BusTripMark $m) => $m->trip->trip === $trip);

                    return [$trip => $mark === null ? null : [
                        'status' => $mark->status->value, 'label' => $mark->status->label($trip),
                        'at' => $mark->marked_at->format('H:i'), 'collector' => $mark->collector_name,
                    ]];
                }),
                'away' => ($away->get($r->student_id) ?? collect())->map(fn (BusAbsence $a) => [
                    'id' => $a->id, 'date' => $a->date->toDateString(), 'trips' => $a->trips->value, 'trips_label' => $a->trips->label(), 'note' => $a->note,
                ])->values(),
            ])->values(),
            'trips' => array_map(fn (RiderTrips $t) => ['value' => $t->value, 'label' => $t->label()], RiderTrips::cases()),
            'last_day' => $today->addDays(ReportBusAbsence::DAYS_AHEAD)->toDateString(),
        ]);
    }

    public function store(Request $request, ReportBusAbsence $report): JsonResponse
    {
        $guardian = $this->guardian($request);
        $student = Student::whereIn('id', FindParentChild::visibleLinks($guardian)->pluck('student_id'))->findOrFail($request->integer('student_id'));
        $absence = $report->handle($guardian, $student, (string) $request->input('date', ''), (string) $request->input('trips', ''), $request->input('note'));

        return response()->json(['data' => ['id' => $absence->id, 'date' => $absence->date->toDateString(), 'trips' => $absence->trips->value]], 201);
    }

    public function destroy(Request $request, int $absence, ReportBusAbsence $report): JsonResponse
    {
        $guardian = $this->guardian($request);
        $found = BusAbsence::with('student')->whereIn('student_id', FindParentChild::visibleLinks($guardian)->pluck('student_id'))->findOrFail($absence);
        $report->cancel($guardian, $found);

        return response()->json(['data' => ['cancelled' => true]]);
    }
}
