<?php

namespace Database\Seeders;

use App\Actions\Fees\CreateFeeItem;
use App\Actions\Transport\SaveTransport;
use App\Actions\Transport\SetRider;
use App\Actions\Transport\TransportRules;
use App\Enums\GuardianAccess;
use App\Enums\PickupCollector;
use App\Enums\Residence;
use App\Enums\RiderTrips;
use App\Enums\RoleKey;
use App\Enums\StudentStatus;
use App\Enums\TripStatus;
use App\Models\BusAbsence;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\BusTrip;
use App\Models\BusTripMark;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\PickupPerson;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * School transport for each demo school (Sprint 16): three buses and routes with their stops,
 * drivers, a bus attendant login (bus@{sub}.test), about 60 day pupils riding (the demo parent's
 * children among them, the Primary 4A child flagged "must be met" so the aunt's hand-over can be
 * tried), and the last two school weeks of trips marked. Today's trips are left for the demo user.
 * A "not taking the bus" day waits for the next school day. The same every run; a school that has
 * routes is left alone.
 */
class DemoTransportSeeder extends Seeder
{
    /** Bus, plate, seats, route, its stops [name, pick-up, drop-off], driver. */
    private const ROUTES = [
        ['Bus 1', 'GR 2471-21', 33, 'Adenta – East Legon', [['Adenta Barrier', '06:20', '15:55'], ['Ritz Junction', '06:32', '15:42'], ['Shiashie', '06:45', '15:30'], ['A&C Mall', '06:55', '15:20']], 'Kwesi Boateng'],
        ['Bus 2', 'GT 881-23', 25, 'Spintex – Community 18', [['Community 18', '06:15', '16:00'], ['Coca-Cola roundabout', '06:30', '15:45'], ['Flower Pot', '06:42', '15:32']], 'Nana Agyeman'],
        ['Bus 3', 'GE 5512-22', 18, 'Madina – Haatso', [['Atomic Junction', '06:25', '15:50'], ['Zongo Junction', '06:40', '15:35'], ['Madina Market', '06:50', '15:25']], 'Kojo Tetteh'],
    ];

    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoTransportSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $admin = User::where('school_id', $school->id)->where('email', "admin@{$school->subdomain}.test")->first();
        if ($admin === null || BusRoute::exists()) {
            return;
        }
        $attendantUser = $this->login($school);
        $attendants = [Staff::where('user_id', $attendantUser->id)->firstOrFail(), $this->staff('Efua', 'Sarpong', 'Bus attendant'), $this->staff('Akosua', 'Frimpong', 'Bus attendant')];

        $save = app(SaveTransport::class);
        $routes = [];
        foreach (self::ROUTES as $i => [$busName, $plate, $seats, $routeName, $stops, $driverName]) {
            $bus = $save->bus($admin, ['name' => $busName, 'registration' => $plate, 'seats' => (string) $seats]);
            [$first, $last] = explode(' ', $driverName, 2);
            $fee = app(CreateFeeItem::class)->handle(['name' => "Bus: {$routeName}", 'category' => 'transport', 'is_optional' => true]);
            $routes[] = $save->route($admin, [
                'name' => $routeName, 'bus_id' => (string) $bus->id, 'fee_item_id' => (string) $fee->id,
                'driver_staff_id' => (string) $this->staff($first, $last, 'Driver')->id, 'attendant_staff_id' => (string) $attendants[$i]->id,
                'stops' => array_map(fn (array $s) => ['name' => $s[0], 'morning_at' => $s[1], 'afternoon_at' => $s[2]], $stops),
            ]);
        }

        $count = $this->riders($admin, $routes);
        $this->history($routes);
        $this->awayDay();

        $this->command?->info("{$school->name}: ".count($routes)." bus routes, {$count} riders, two weeks of trips (bus@{$school->subdomain}.test runs Adenta – East Legon).");
    }

    private function login(School $school): User
    {
        $email = "bus@{$school->subdomain}.test";
        $user = User::where('school_id', $school->id)->where('email', $email)->first()
            ?? new User(['name' => 'Yaw Boakye', 'email' => $email, 'password' => DemoSchoolsSeeder::PASSWORD]);
        $user->school_id = $school->id;
        $user->email_verified_at ??= now();
        $user->save();
        if (! $user->hasRole(RoleKey::BusAttendant->value)) {
            $user->assignRole(RoleKey::BusAttendant->value);
        }
        if (! Staff::where('user_id', $user->id)->exists()) {
            $this->staff('Yaw', 'Boakye', 'Bus attendant', $email)->forceFill(['user_id' => $user->id])->save();
        }

        return $user;
    }

    private function staff(string $first, string $last, string $job, ?string $email = null): Staff
    {
        $staff = Staff::create(['first_name' => $first, 'last_name' => $last, 'email' => $email, 'job_title' => $job, 'employed_on' => '2025-01-06']);
        $staff->forceFill(['department' => 'Transport', 'gender' => in_array($first, ['Efua', 'Akosua'], true) ? 'female' : 'male'])->save();

        return $staff;
    }

    /**
     * About one day pupil in nine, by admission number, shared across the routes; the demo
     * parent's children ride Adenta – East Legon from Ritz Junction.
     *
     * @param  list<BusRoute>  $routes
     */
    private function riders(User $admin, array $routes): int
    {
        $set = app(SetRider::class);
        $family = $this->demoFamily();
        $flagged = $this->pickupChild();
        foreach ($family as $student) {
            $set->handle($admin, $student, ['bus_route_id' => $routes[0]->id, 'route_stop_id' => $routes[0]->stops[1]->id, 'trips' => RiderTrips::Both->value,
                'must_be_met' => $student->id === $flagged ? true : null]);
        }

        $pupils = Student::where('status', StudentStatus::Active->value)->where('residence', Residence::Day->value)
            ->whereNotIn('id', array_map(fn (Student $s) => $s->id, $family))->orderBy('admission_number')->get();
        $n = 0;
        foreach ($pupils as $i => $student) {
            if ($i % 9 !== 2) {
                continue;
            }
            $route = $routes[$n % count($routes)];
            $n++;
            $seats = (int) $route->bus?->seats;
            if (TransportRules::routeRiders($route) >= $seats - 3) {
                continue; // leave a few seats free on each bus
            }
            $trips = match ($n % 11) {
                4 => RiderTrips::Morning, 7 => RiderTrips::Afternoon, default => RiderTrips::Both
            };
            $set->handle($admin, $student, ['bus_route_id' => $route->id, 'route_stop_id' => $route->stops[$n % $route->stops->count()]->id, 'trips' => $trips->value]);
        }

        return BusRider::current()->count();
    }

    /**
     * The last ten school days, both trips, marked as the attendant would have: a few pupils not
     * there, everyone who must be met handed to a guardian, and one pupil brought back to school.
     *
     * @param  list<BusRoute>  $routes
     */
    private function history(array $routes): void
    {
        $days = [];
        for ($d = CarbonImmutable::today()->subDay(); count($days) < 10; $d = $d->subDay()) {
            if (! $d->isWeekend()) {
                $days[] = $d;
            }
        }
        $collectors = GuardianStudent::with('guardian')->where('can_pick_up', true)->where('access_level', '!=', GuardianAccess::None->value)
            ->whereHas('guardian')->orderByDesc('is_primary')->orderBy('id')->get()->unique('student_id')->keyBy('student_id');
        // One pupil (who must be met, if any) nobody met, on one afternoon: brought back to school.
        $back = BusRider::current()->onTrip('afternoon')->orderByDesc('must_be_met')->orderBy('id')->first();
        $backOn = $days[3]->toDateString();

        foreach (array_reverse($days) as $day) {
            foreach ($routes as $route) {
                $route->loadMissing('stops');
                foreach (TransportRules::TRIPS as $trip) {
                    $riders = BusRider::current()->onTrip($trip)->where('bus_route_id', $route->id)->get();
                    $times = $route->stops->pluck($trip === 'morning' ? 'morning_at' : 'afternoon_at', 'id');
                    $first = $trip === 'morning' ? $times->min() : '15:05:00';
                    $last = $trip === 'morning' ? '07:20:00' : $times->max();
                    $row = BusTrip::create([
                        'bus_route_id' => $route->id, 'date' => $day->toDateString(), 'trip' => $trip,
                        'started_at' => $day->setTimeFromTimeString((string) $first)->subMinutes(10), 'finished_at' => $day->setTimeFromTimeString((string) $last)->addMinutes(5),
                    ]);
                    foreach ($riders as $rider) {
                        $hash = crc32("{$day->toDateString()}-{$trip}-{$rider->student_id}");
                        $at = $day->setTimeFromTimeString((string) $times[$rider->route_stop_id]);
                        $mark = ['bus_trip_id' => $row->id, 'student_id' => $rider->student_id, 'route_stop_id' => $rider->route_stop_id, 'must_be_met' => $rider->must_be_met];
                        if ($trip === 'afternoon' && $rider->student_id === $back?->student_id && $day->toDateString() === $backOn) {
                            BusTripMark::create([...$mark, 'status' => TripStatus::BackToSchool, 'marked_at' => $at, 'note' => 'Nobody approved at the stop']);

                            continue;
                        }
                        if ($hash % 17 === 0) {
                            BusTripMark::create([...$mark, 'status' => TripStatus::NotHere, 'marked_at' => $at]);

                            continue;
                        }
                        if ($trip === 'morning') {
                            BusTripMark::create([...$mark, 'status' => TripStatus::DroppedOff, 'marked_at' => $day->setTimeFromTimeString('07:15')]);

                            continue;
                        }
                        $contact = $collectors->get($rider->student_id);
                        if ($rider->must_be_met && $contact === null) {
                            BusTripMark::create([...$mark, 'status' => TripStatus::NotHere, 'marked_at' => $at, 'note' => 'Stayed at school for collection']);

                            continue;
                        }
                        BusTripMark::create([...$mark, 'status' => TripStatus::DroppedOff, 'marked_at' => $at, ...($rider->must_be_met ? [
                            'collector_kind' => PickupCollector::Guardian, 'guardian_id' => $contact->guardian_id, 'collector_name' => $contact->guardian->name,
                        ] : [])]);
                    }
                }
            }
        }
    }

    /**
     * One rider will not take the bus home on the next school day.
     */
    private function awayDay(): void
    {
        $day = CarbonImmutable::today()->addDay();
        while ($day->isWeekend()) {
            $day = $day->addDay();
        }
        $rider = BusRider::current()->whereNotIn('student_id', array_map(fn (Student $s) => $s->id, $this->demoFamily()))->orderByDesc('id')->first();
        $guardian = $rider === null ? null : Guardian::whereIn('id', GuardianStudent::where('student_id', $rider->student_id)->select('guardian_id'))->orderBy('id')->first();
        if ($rider !== null) {
            BusAbsence::create(['student_id' => $rider->student_id, 'date' => $day->toDateString(), 'trips' => RiderTrips::Afternoon, 'note' => 'Going to her grandmother after school', 'guardian_id' => $guardian?->id]);
        }
    }

    /**
     * The demo parent's day children (greenhill), or none elsewhere.
     *
     * @return list<Student>
     */
    private function demoFamily(): array
    {
        $guardian = Guardian::whereNotNull('user_id')->whereHas('links.student.currentEnrolment', fn ($q) => $q->whereIn('stream_id', $this->p4aStreams()))
            ->withCount('links')->orderByDesc('links_count')->orderBy('id')->first();
        if ($guardian === null) {
            return [];
        }

        return array_values(Student::whereIn('id', $guardian->links()->select('student_id'))->where('status', StudentStatus::Active->value)
            ->where('residence', Residence::Day->value)->orderBy('first_name')->get()->all());
    }

    /**
     * The demo parent's Primary 4A child, who has the aunt (a pickup person) to collect them.
     */
    private function pickupChild(): ?int
    {
        $person = PickupPerson::with('links')->where('name', 'Abena Mensah')->first();

        return $person?->links->pluck('student_id')->first(fn (int $id) => Enrolment::current()->where('student_id', $id)->whereIn('stream_id', $this->p4aStreams())->exists());
    }

    /**
     * @return list<int>
     */
    private function p4aStreams(): array
    {
        $stream = SchoolClass::where('name', 'Primary 4')->first()?->streams()->orderBy('name')->first();

        return $stream === null ? [] : [$stream->id];
    }
}
