<?php

require_once __DIR__.'/../Pickup/helpers.php';

use App\Actions\Transport\RunTrip;
use App\Actions\Transport\SaveTransport;
use App\Actions\Transport\SetRider;
use App\Actions\Transport\TransportReports;
use App\Enums\RoleKey;
use App\Enums\TripStatus;
use App\Livewire\Transport\Reports;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 16 (transport) step 5: reports.
*/

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    setUpPickupSchool(); // Wednesday 28 Oct 2026, 09:00
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $save = app(SaveTransport::class);
    $bus = $save->bus($this->admin, ['name' => 'Bus 1', 'registration' => 'GR 2471-21', 'seats' => '4']);
    $this->route = $save->route($this->admin, ['name' => 'Adenta', 'bus_id' => (string) $bus->id, 'stops' => [
        ['name' => 'Adenta Barrier', 'morning_at' => '06:30', 'afternoon_at' => '15:50'], ['name' => 'Ritz Junction', 'morning_at' => '06:45', 'afternoon_at' => '15:35'],
    ]]);
    $this->spintex = $save->route($this->admin, ['name' => 'Spintex', 'bus_id' => (string) $bus->id, 'stops' => [['name' => 'Coca-Cola']]]);

    $kg = Stream::create(['school_class_id' => SchoolClass::create(['level' => 'kg', 'name' => 'KG 2', 'sequence' => 0])->id, 'name' => 'A']);
    $this->kofi = chatChild('Kofi', $kg);
    $this->ama = chatChild('Ama', chatStream('Primary 4'));
    $this->mother = chatParent($this->kofi);
    foreach ([[$this->ama, 1], [$this->kofi, 0]] as [$child, $stop]) {
        app(SetRider::class)->handle($this->admin, $child, ['bus_route_id' => $this->route->id, 'route_stop_id' => $this->route->stops[$stop]->id, 'trips' => 'both']);
    }

    // Two afternoons: Kofi handed to his mother, then brought back to school.
    $run = app(RunTrip::class);
    foreach (['2026-10-27' => true, '2026-10-28' => false] as $day => $met) {
        $this->travelTo("{$day} 15:10");
        $trip = $run->start($this->admin, $this->route, 'afternoon');
        $run->mark($this->admin, $trip, $this->ama, TripStatus::OnBoard);
        $run->mark($this->admin, $trip, $this->kofi, TripStatus::OnBoard);
        $this->travelTo("{$day} 15:50");
        $run->mark($this->admin, $trip, $this->ama, TripStatus::DroppedOff);
        $met ? $run->mark($this->admin, $trip, $this->kofi, TripStatus::DroppedOff, ['kind' => 'guardian', 'id' => $this->mother->id, 'face_checked' => true])
            : $run->mark($this->admin, $trip, $this->kofi, TripStatus::BackToSchool, ['note' => 'Nobody approved at the stop']);
        $run->finish($this->admin, $trip);
    }
    $this->reports = app(TransportReports::class);
});

it('lists riders by route and stop with who must be met and the main contact, and seats by route', function () {
    $sections = $this->reports->riders()->sections();

    expect(array_column($sections, 'title'))->toBe(['Adenta', 'Spintex', 'Seats by route'])
        ->and(array_column($sections[0]['rows'], 3))->toBe(['Kofi Owusu', 'Ama Owusu']) // Adenta Barrier first
        ->and($sections[0]['rows'][0][7])->toBe('Yes')
        ->and($sections[0]['rows'][0][8])->toBe('Akosua Owusu, +233244000111')
        ->and($sections[2]['totals'])->toBe(['Total', '', '', 2, 2])
        ->and(array_column($this->reports->riders($this->spintex->id)->sections(), 'title'))->toBe(['Spintex']);
});

it('registers every trip in the period with its counts', function () {
    $section = $this->reports->trips('2026-10-01', '2026-10-31')->sections()[0];

    expect($section['rows'])->toHaveCount(2)
        ->and($section['rows'][0])->toBe(['Tue 27 Oct 2026', 'Afternoon', 'Adenta', '15:10', '15:50', 2, 0, 0, 2])
        ->and($section['rows'][1][5])->toBe(1)->and($section['rows'][1][7])->toBe(1)
        ->and($section['totals'])->toBe(['Total', '2 trips', '', '', '', 3, 0, 1, 4])
        ->and($this->reports->trips('2026-10-28', '2026-10-28', $this->spintex->id)->sections()[0]['rows'])->toBe([])
        ->and(fn () => $this->reports->trips('2026-10-31', '2026-10-01'))->toThrow(ValidationException::class, 'on or before');
});

it('lists hand-overs to approved collectors and pupils brought back to school', function () {
    [$back, $handed] = $this->reports->handovers('2026-10-27', '2026-10-28')->sections();

    expect($back['rows'])->toBe([['Wed 28 Oct 2026', '15:50', 'Kofi Owusu', 'Adenta', 'Adenta Barrier', 'Nobody approved at the stop']])
        ->and($handed['rows'])->toHaveCount(1)
        ->and($handed['rows'][0][5])->toBe('Akosua Owusu');
});

it('shows the reports with figures and downloads them as Excel and PDF, for transport managers only', function () {
    Livewire::actingAs($this->admin)->test(Reports::class)
        ->assertSee('Seats filled')->assertSee('50.0%')->assertSee('Kofi Owusu')
        ->set('report', 'handovers')->set('from', '2026-10-01')->set('to', '2026-10-31')
        ->assertSee('Brought back to school')->assertSee('Nobody approved at the stop')
        ->set('to', '2026-09-01')->assertHasErrors('from');

    $this->actingAs($this->admin);
    $this->get('http://greenhill.localhost/transport/reports/riders/export?format=xlsx')->assertOk()->assertDownload();
    $this->get('http://greenhill.localhost/transport/reports/trips/export?format=pdf&from=2026-10-01&to=2026-10-31')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get('http://greenhill.localhost/transport/reports/nope/export')->assertNotFound();

    $attendant = User::factory()->for($this->school)->create();
    $attendant->assignRole(RoleKey::BusAttendant->value);
    $this->actingAs($attendant)->get('http://greenhill.localhost/transport/reports/riders/export')->assertForbidden();
});
