<?php

namespace App\Actions\Transport;

use App\Enums\TripStatus;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\BusTrip;
use App\Models\BusTripMark;
use App\Models\GuardianStudent;
use App\Support\Reports\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Transport reports (Sprint 16, step 5), each a ReportTable shown on screen and downloaded as
 * Excel or PDF: the riders by route and stop, the trip register for a period, and hand-overs
 * and returns to school (pupils who must be met, and pupils nobody met).
 */
class TransportReports
{
    public const MAX_DAYS = 366;

    /**
     * Who rides each route, by stop in morning order, with the main contact's phone.
     */
    public function riders(?int $routeId = null): ReportTable
    {
        $routes = BusRoute::with(['bus', 'stops'])->where('active', true)->when($routeId !== null, fn ($q) => $q->whereKey($routeId))->orderBy('name')->get();
        $riders = BusRider::current()->with(['student.currentEnrolment.stream.schoolClass'])->whereIn('bus_route_id', $routes->modelKeys())->get();
        $contacts = GuardianStudent::with('guardian')->whereIn('student_id', $riders->pluck('student_id'))->whereHas('guardian')
            ->orderByDesc('is_primary')->orderBy('id')->get()->unique('student_id')->keyBy('student_id');

        $table = new ReportTable('Bus riders', [$routeId === null ? 'All running routes' : (string) $routes->first()?->name, 'As at '.CarbonImmutable::today()->format('j M Y')]);
        $summary = [];
        foreach ($routes as $route) {
            $order = $route->stops->pluck('sequence', 'id');
            $mine = $riders->where('bus_route_id', $route->id)
                ->sortBy(fn (BusRider $r) => sprintf('%05d %s', $order[$r->route_stop_id] ?? 0, mb_strtolower($r->student->full_name)));
            $stops = $route->stops->keyBy('id');
            $rows = $mine->map(function (BusRider $r) use ($stops, $contacts) {
                $contact = $contacts->get($r->student_id);
                $stop = $stops->get($r->route_stop_id);

                return [
                    (string) $stop?->name, $stop?->morning_at === null ? '' : substr($stop->morning_at, 0, 5), $stop?->afternoon_at === null ? '' : substr($stop->afternoon_at, 0, 5),
                    $r->student->full_name, $r->student->admission_number, (string) $r->student->currentEnrolment?->stream?->full_name,
                    $r->trips->label(), $r->must_be_met ? 'Yes' : '', $contact === null ? '' : "{$contact->guardian->name}, {$contact->guardian->phone}",
                ];
            })->values()->all();
            $rows = array_values($rows);
            $morning = TransportRules::tripRiders($route, 'morning');
            $afternoon = TransportRules::tripRiders($route, 'afternoon');
            $summary[] = [$route->name, $route->bus === null ? 'No bus' : "{$route->bus->name} ({$route->bus->registration})", $route->bus->seats ?? '', $morning, $afternoon];
            $table->section($route->name, ['Stop', 'Pick-up', 'Drop-off', 'Pupil', 'Admission no.', 'Class', 'Trips', 'Must be met', 'Main contact'], $rows);
        }
        if (count($routes) > 1) {
            $table->section('Seats by route', ['Route', 'Bus', 'Seats', 'Morning riders', 'Afternoon riders'], $summary,
                ['Total', '', '', array_sum(array_column($summary, 3)), array_sum(array_column($summary, 4))], [2, 3, 4]);
        }

        return $table;
    }

    /**
     * Every trip in the period, with how each rider was marked.
     */
    public function trips(string $from, string $to, ?int $routeId = null): ReportTable
    {
        [$start, $end] = self::period($from, $to);
        $trips = BusTrip::with('route')->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->when($routeId !== null, fn ($q) => $q->where('bus_route_id', $routeId))->get()
            ->sortBy(fn (BusTrip $t) => $t->date->format('Y-m-d').($t->trip === 'morning' ? '0' : '1').mb_strtolower($t->route->name))->values();
        $counts = BusTripMark::whereIn('bus_trip_id', $trips->modelKeys())->get()->groupBy('bus_trip_id')
            ->map(fn ($marks) => $marks->countBy(fn (BusTripMark $m) => $m->status->value));

        $rows = [];
        $totals = [0, 0, 0, 0];
        foreach ($trips as $trip) {
            $c = $counts->get($trip->id) ?? collect();
            $n = [(int) $c->get(TripStatus::DroppedOff->value, 0) + (int) $c->get(TripStatus::OnBoard->value, 0), (int) $c->get(TripStatus::NotHere->value, 0), (int) $c->get(TripStatus::BackToSchool->value, 0)];
            $marked = (int) $c->sum();
            $rows[] = [$trip->date->format('D j M Y'), ucfirst($trip->trip), $trip->route->name, $trip->started_at->format('H:i'), $trip->finished_at?->format('H:i') ?? 'Not finished', $n[0], $n[1], $n[2], $marked];
            $totals = [$totals[0] + $n[0], $totals[1] + $n[1], $totals[2] + $n[2], $totals[3] + $marked];
        }

        return (new ReportTable('Bus trip register', [self::label($start, $end), $routeId === null ? 'All routes' : (string) BusRoute::whereKey($routeId)->value('name')]))
            ->section('Trips', ['Date', 'Trip', 'Route', 'Started', 'Finished', 'Rode', 'Not here', 'Back to school', 'Marked'], $rows,
                $rows === [] ? null : ['Total', count($rows).' trips', '', '', '', ...$totals], [5, 6, 7, 8]);
    }

    /**
     * Pupils who must be met (and who they were handed to), and pupils brought back to school.
     */
    public function handovers(string $from, string $to): ReportTable
    {
        [$start, $end] = self::period($from, $to);
        $marks = BusTripMark::with(['student', 'stop', 'trip.route'])
            ->whereHas('trip', fn ($q) => $q->whereBetween('date', [$start->toDateString(), $end->toDateString()])->where('trip', 'afternoon'))
            ->where(fn ($q) => $q->where('status', TripStatus::BackToSchool->value)->orWhere(fn ($m) => $m->where('must_be_met', true)->where('status', TripStatus::DroppedOff->value)))
            ->get()->sortBy(fn (BusTripMark $m) => $m->marked_at->format('Y-m-d H:i:s'))->values();

        $row = fn (BusTripMark $m) => [$m->trip->date->format('D j M Y'), $m->marked_at->format('H:i'), $m->student->full_name, $m->trip->route->name, (string) $m->stop?->name];
        $back = array_values($marks->where('status', TripStatus::BackToSchool)->map(fn (BusTripMark $m) => [...$row($m), (string) $m->note])->all());
        $handed = $marks->where('status', TripStatus::DroppedOff)
            ->map(fn (BusTripMark $m) => [...$row($m), (string) $m->collector_name, (string) $m->collector_kind?->label()])->all();
        $handed = array_values($handed);

        return (new ReportTable('Bus hand-overs and returns', [self::label($start, $end)]))
            ->section('Brought back to school', ['Date', 'Time', 'Pupil', 'Route', 'Stop', 'Note'], $back)
            ->section('Handed over at the stop (must be met)', ['Date', 'Time', 'Pupil', 'Route', 'Stop', 'Handed to', 'Who they are'], $handed);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function period(string $from, string $to): array
    {
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $to);
        } catch (\Throwable) {
            $start = $end = false;
        }
        if (! $start instanceof CarbonImmutable || ! $end instanceof CarbonImmutable || $end->lt($start)) {
            throw ValidationException::withMessages(['from' => 'Choose a start date on or before the end date.']);
        }
        if ($start->diffInDays($end) > self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'Choose a period of a year or less.']);
        }

        return [$start, $end];
    }

    private static function label(CarbonImmutable $start, CarbonImmutable $end): string
    {
        return $start->equalTo($end) ? $start->format('j M Y') : $start->format('j M Y').' to '.$end->format('j M Y');
    }
}
