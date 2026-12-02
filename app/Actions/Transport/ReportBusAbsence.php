<?php

namespace App\Actions\Transport;

use App\Actions\Pickup\PickupRules;
use App\Enums\RiderTrips;
use App\Models\BusAbsence;
use App\Models\BusRider;
use App\Models\BusTrip;
use App\Models\Guardian;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * "Not taking the bus" (Sprint 16, step 4): a guardian with full access tells the bus that a child
 * will not ride one or both trips, today or on a day in the next four weeks, and can take it back.
 * A trip that has already left cannot be changed. Logged.
 */
class ReportBusAbsence
{
    public const DAYS_AHEAD = 28;

    public function handle(Guardian $guardian, Student $student, string $date, string $trips, ?string $note = null): BusAbsence
    {
        $this->authorize($guardian, $student);
        $rider = BusRider::current()->where('student_id', $student->id)->first()
            ?? throw ValidationException::withMessages(['student_id' => "{$student->first_name} does not take the school bus."]);
        $day = $this->day($date);
        $chosen = RiderTrips::tryFrom($trips) ?? throw ValidationException::withMessages(['trips' => 'Choose the morning, the afternoon or both.']);
        $both = $rider->trips === RiderTrips::Both;
        if (! $both && $chosen !== $rider->trips && $chosen !== RiderTrips::Both) {
            throw ValidationException::withMessages(['trips' => "{$student->first_name} rides only in the ".($rider->trips === RiderTrips::Morning ? 'morning' : 'afternoon').'.']);
        }
        $chosen = $both ? $chosen : $rider->trips;
        foreach (TransportRules::TRIPS as $trip) {
            if ($chosen->rides($trip) && $this->left($rider, $day, $trip)) {
                throw ValidationException::withMessages(['trips' => "The {$trip} bus has already left today."]);
            }
        }
        $note = trim((string) $note);

        return BusAbsence::updateOrCreate(
            ['student_id' => $student->id, 'date' => $day->toDateString()],
            ['trips' => $chosen, 'note' => $note === '' ? null : mb_substr($note, 0, 200), 'guardian_id' => $guardian->id],
        );
    }

    public function cancel(Guardian $guardian, BusAbsence $absence): void
    {
        $this->authorize($guardian, $absence->student);
        if ($absence->date->lt(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['absence' => 'That day has passed.']);
        }
        $absence->delete();
    }

    /**
     * Whether the child is away from the bus on this trip today (for the attendant's sheet).
     *
     * @return array<int, BusAbsence> keyed by student id
     */
    public static function awayOn(CarbonImmutable $day, string $trip): array
    {
        return BusAbsence::whereDate('date', $day)->get()
            ->filter(fn (BusAbsence $a) => $a->trips->rides($trip))->keyBy('student_id')->all();
    }

    private function day(string $date): CarbonImmutable
    {
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        } catch (\Throwable) {
            $day = false;
        }
        $today = CarbonImmutable::today();
        if (! $day instanceof CarbonImmutable || $day->lt($today) || $day->gt($today->addDays(self::DAYS_AHEAD))) {
            throw ValidationException::withMessages(['date' => 'Choose today or a day in the next four weeks.']);
        }

        return $day;
    }

    private function left(BusRider $rider, CarbonImmutable $day, string $trip): bool
    {
        return $day->isToday() && BusTrip::where(['bus_route_id' => $rider->bus_route_id, 'trip' => $trip])->whereDate('date', $day)->exists();
    }

    private function authorize(Guardian $guardian, Student $student): void
    {
        if (! in_array($student->id, PickupRules::managedChildIds($guardian), true)) {
            throw new AuthorizationException('Only a parent with full access can change this child\'s bus.');
        }
    }
}
