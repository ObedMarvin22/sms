<?php

use App\Actions\Transport\RunTrip;
use App\Actions\Transport\TransportRules;
use App\Enums\RoleKey;
use App\Enums\TripStatus;
use App\Models\BusAbsence;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\BusTrip;
use App\Models\BusTripMark;
use App\Models\Guardian;
use App\Models\School;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoTransportSeeder;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 16: each demo school has three bus routes with riders and two school weeks of trips,
| a bus attendant login, and the demo parent's children on the bus, once.
*/

it('gives both demo schools bus routes, riders and two weeks of trips, once', function () {
    Storage::fake('local');
    $this->travelTo('2026-12-02 09:00:00'); // a Wednesday
    $this->seed(DatabaseSeeder::class); // skips the slow seeders under tests
    $this->seed(DemoTransportSeeder::class);
    $this->seed(DemoTransportSeeder::class);

    foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->get() as $school) {
        app(CurrentSchool::class)->runFor($school, function () use ($school) {
            $routes = BusRoute::with('bus')->get();
            $attendant = User::where('email', "bus@{$school->subdomain}.test")->sole();

            expect($routes)->toHaveCount(3)
                ->and(BusRider::current()->count())->toBeGreaterThanOrEqual(3) // about 60 with the full 600 pupils
                ->and($routes->every(fn (BusRoute $r) => TransportRules::routeRiders($r) <= $r->bus->seats))->toBeTrue()
                ->and(BusTrip::count())->toBe(60) // ten days, three routes, two trips
                ->and(BusTrip::whereDate('date', today())->exists())->toBeFalse()
                ->and(BusTripMark::where('status', TripStatus::BackToSchool->value)->count())->toBe(1)
                ->and(BusTripMark::where(['must_be_met' => true, 'status' => TripStatus::DroppedOff->value])->whereHas('trip', fn ($q) => $q->where('trip', 'afternoon'))
                    ->whereNull('collector_name')->exists())->toBeFalse()
                ->and(BusAbsence::count())->toBe(1)
                ->and($attendant->hasRole(RoleKey::BusAttendant->value))->toBeTrue()
                ->and(RunTrip::routesFor($attendant)->pluck('name')->all())->toBe(['Adenta – East Legon']);
        });
    }

    app(CurrentSchool::class)->runFor(School::where('subdomain', 'greenhill')->sole(), function () {
        $parent = Guardian::whereNotNull('user_id')->get()->sortByDesc(fn ($g) => $g->links()->count())->first();
        $riding = BusRider::current()->whereIn('student_id', $parent->links()->pluck('student_id'))->get();

        expect($riding)->not->toBeEmpty()
            ->and($riding->where('must_be_met', true))->toHaveCount(1);
    });
});
