<?php

require_once __DIR__.'/../Pickup/helpers.php';

use App\Actions\Pickup\SetPickupRestriction;
use App\Actions\Transport\RunTrip;
use App\Actions\Transport\SaveTransport;
use App\Actions\Transport\SetRider;
use App\Enums\RoleKey;
use App\Enums\TripStatus;
use App\Livewire\Transport\Bus;
use App\Livewire\Transport\Today;
use App\Models\BusTrip;
use App\Models\BusTripMark;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 16 (transport) step 3: trips. A pupil who must be met is never dropped off without a
| named collector from their approved pickup list.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpPickupSchool(); // Wednesday 28 Oct 2026, 09:00
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->attendant = chatTeacher('Kwame Asare', role: RoleKey::BusAttendant);
    $save = app(SaveTransport::class);
    $bus = $save->bus($this->admin, ['name' => 'Bus 1', 'registration' => 'GR 2471-21', 'seats' => '30']);
    $this->route = $save->route($this->admin, ['name' => 'Adenta', 'bus_id' => (string) $bus->id, 'attendant_staff_id' => (string) $this->attendant->id, 'stops' => [
        ['name' => 'Adenta Barrier', 'morning_at' => '06:30', 'afternoon_at' => '15:50'], ['name' => 'Ritz Junction', 'morning_at' => '06:45', 'afternoon_at' => '15:35'],
    ]]);
    $this->other = $save->route($this->admin, ['name' => 'Spintex', 'stops' => [['name' => 'Coca-Cola']]]);

    $kg = Stream::create(['school_class_id' => SchoolClass::create(['level' => 'kg', 'name' => 'KG 2', 'sequence' => 0])->id, 'name' => 'A']);
    $this->kofi = chatChild('Kofi', $kg); // must be met
    $this->ama = chatChild('Ama', chatStream('Primary 4'));
    $this->mother = chatParent($this->kofi);
    $this->aunt = activePickupPerson($this->mother, [$this->kofi]);
    $this->pin = (string) $this->sms->lastCodeTo('+233244555666');
    foreach ([[$this->kofi, 0], [$this->ama, 1]] as [$child, $stop]) {
        app(SetRider::class)->handle($this->admin, $child, ['bus_route_id' => $this->route->id, 'route_stop_id' => $this->route->stops[$stop]->id, 'trips' => 'both']);
    }
    $this->run = app(RunTrip::class);
    $this->by = userOf($this->attendant);
});

function afternoonWithBothOn(): BusTrip
{
    test()->travelTo('2026-10-28 15:00');
    $trip = test()->run->start(test()->by, test()->route, 'afternoon');
    test()->run->mark(test()->by, $trip, test()->kofi, TripStatus::OnBoard);
    test()->run->mark(test()->by, $trip, test()->ama, TripStatus::OnBoard);

    return $trip;
}

describe('must be met', function () {
    it('never drops off a pupil who must be met without a named, approved, checked collector', function () {
        $trip = afternoonWithBothOn();
        $drop = fn (array $input) => $this->run->mark($this->by, $trip, $this->kofi, TripStatus::DroppedOff, $input);

        expect(fn () => $drop([]))->toThrow(ValidationException::class, 'must be met')
            ->and(fn () => $drop(['kind' => 'head_decision', 'name' => 'Uncle']))->toThrow(ValidationException::class, 'must be met')
            ->and(fn () => $drop(['kind' => 'guardian', 'id' => 999_999, 'face_checked' => true]))->toThrow(ValidationException::class, 'may not collect')
            ->and(fn () => $drop(['kind' => 'guardian', 'id' => $this->mother->id]))->toThrow(ValidationException::class, 'Confirm you know')
            ->and(fn () => $drop(['kind' => 'pickup_person', 'id' => $this->aunt->id, 'code' => '0000', 'face_checked' => true]))->toThrow(ValidationException::class, 'PIN is not right')
            ->and(BusTripMark::where('student_id', $this->kofi->id)->sole()->status)->toBe(TripStatus::OnBoard);

        $mark = $drop(['kind' => 'pickup_person', 'id' => $this->aunt->id, 'code' => $this->pin, 'face_checked' => true]);
        expect($mark->status)->toBe(TripStatus::DroppedOff)
            ->and($mark->collector_name)->toBe('Abena Mensah')
            ->and($mark->pickup_person_id)->toBe($this->aunt->id)
            ->and($this->aunt->fresh()->verified_at)->not->toBeNull();
    });

    it('never hands a pupil to someone restricted for them', function () {
        app(SetPickupRestriction::class)->handle($this->admin, $this->kofi,
            ['name' => 'Akosua Owusu', 'phone' => $this->mother->phone, 'reason' => 'Court order in place for this parent']);
        $trip = afternoonWithBothOn();

        expect(fn () => $this->run->mark($this->by, $trip, $this->kofi, TripStatus::DroppedOff, ['kind' => 'guardian', 'id' => $this->mother->id, 'face_checked' => true]))
            ->toThrow(ValidationException::class, 'may not collect');
    });

    it('brings a pupil nobody met back to school, shows the office, and will not finish with anyone on the bus', function () {
        $trip = afternoonWithBothOn();
        $this->run->mark($this->by, $trip, $this->ama, TripStatus::DroppedOff); // not must-be-met: no collector needed

        expect(fn () => $this->run->finish($this->by, $trip))->toThrow(ValidationException::class, 'Still on the bus: Kofi Owusu');

        $this->run->mark($this->by, $trip, $this->kofi, TripStatus::BackToSchool, ['note' => 'Nobody at the stop']);
        expect($this->run->finish($this->by, $trip)->finished_at)->not->toBeNull()
            ->and(Activity::where(['log_name' => 'transport', 'subject_type' => BusTripMark::class])->count())->toBe(4); // two on, one dropped, one back

        Livewire::actingAs($this->admin)->test(Today::class)
            ->assertSee('1 pupil brought back to school')->assertSee('Kofi Owusu')->assertSee('Adenta Barrier')->assertSee('1 dropped off');
    });
});

it('marks the morning trip and puts everyone on the bus at school when it arrives', function () {
    $trip = $this->run->start($this->by, $this->route, 'morning');
    $this->run->mark($this->by, $trip, $this->kofi, TripStatus::OnBoard);
    $this->run->mark($this->by, $trip, $this->ama, TripStatus::NotHere);

    expect(fn () => $this->run->mark($this->by, $trip, $this->kofi, TripStatus::BackToSchool))->toThrow(ValidationException::class, 'arrives at school')
        ->and(fn () => $this->run->mark($this->by, $trip, $this->ama, TripStatus::DroppedOff))->toThrow(ValidationException::class, 'on the bus first')
        ->and($this->run->start($this->by, $this->route, 'morning')->id)->toBe($trip->id); // one trip a morning

    $this->run->finish($this->by, $trip);
    expect(BusTripMark::where('student_id', $this->kofi->id)->sole()->status)->toBe(TripStatus::DroppedOff)
        ->and(BusTripMark::where('student_id', $this->ama->id)->sole()->status)->toBe(TripStatus::NotHere)
        ->and(fn () => $this->run->mark($this->by, $trip, $this->kofi, TripStatus::NotHere))->toThrow(ValidationException::class, 'already left the bus');
});

it('lets an attendant mark only their own route; the office marks any', function () {
    $other = User::factory()->for($this->school)->create();
    $other->assignRole(RoleKey::BusAttendant->value);

    expect(fn () => $this->run->start($this->by, $this->other, 'morning'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->run->start($other, $this->route, 'morning'))->toThrow(AuthorizationException::class)
        ->and($this->run->start($this->admin, $this->other, 'morning')->exists)->toBeTrue()
        ->and(RunTrip::routesFor($this->by)->pluck('name')->all())->toBe(['Adenta']);

    $this->actingAs(userOf(chatTeacher('Yaw Mensah')))->get('http://greenhill.localhost/transport/bus')->assertForbidden();
    $this->actingAs($this->by)->get('http://greenhill.localhost/transport/today')->assertForbidden();
});

it('shows the attendant the photo of a collector for a pupil on their bus only', function () {
    $esi = chatChild('Esi', chatStream('Primary 5'));
    $stranger = activePickupPerson(chatParent($esi, '+233244000222'), [$esi], ['phone' => '0244777888']);

    $this->actingAs($this->by)->get("http://greenhill.localhost/transport/photos/person/{$this->aunt->id}")->assertOk();
    $this->actingAs($this->by)->get("http://greenhill.localhost/transport/photos/person/{$stranger->id}")->assertForbidden();
});

it('runs the afternoon trip on the phone screen, handing over a pupil who must be met', function () {
    $this->travelTo('2026-10-28 15:00');

    Livewire::actingAs($this->by)->test(Bus::class)
        ->assertSet('trip', 'afternoon')->assertSee('Start the afternoon trip')
        ->call('start')->assertSeeInOrder(['Ritz Junction', 'Ama Owusu', 'Adenta Barrier', 'Kofi Owusu']) // drop-off order
        ->call('mark', $this->kofi->id, 'on')->call('mark', $this->ama->id, 'on')
        ->call('startHandover', $this->kofi->id)->assertSee('Abena Mensah')->assertSee('Akosua Owusu')
        ->call('pickCollector', 'guardian', $this->mother->id)->call('handOver')->assertHasErrors('face_checked')
        ->set('collector.face_checked', true)->call('handOver')->assertHasNoErrors()
        ->assertSee('Handed to Akosua Owusu');

    expect(BusTripMark::where('student_id', $this->kofi->id)->sole()->guardian_id)->toBe($this->mother->id);
});
