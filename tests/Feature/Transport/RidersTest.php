<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Students\WithdrawStudent;
use App\Actions\Transport\SaveTransport;
use App\Actions\Transport\SetRider;
use App\Actions\Transport\TransportRules;
use App\Enums\RoleKey;
use App\Enums\StudentStatus;
use App\Livewire\Transport\Riders;
use App\Models\BusRider;
use App\Models\BusRoute;
use App\Models\FeeItem;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\StudentFeeOption;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 16 (transport) step 2: riders.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->fee = FeeItem::create(['name' => 'Transport: Adenta', 'category' => 'transport', 'is_optional' => true, 'is_active' => true]);
    $save = app(SaveTransport::class);
    $this->bus = $save->bus($this->admin, ['name' => 'Bus 1', 'registration' => 'GR 2471-21', 'seats' => '2']);
    $this->route = $save->route($this->admin, ['name' => 'Adenta', 'bus_id' => (string) $this->bus->id, 'fee_item_id' => (string) $this->fee->id, 'stops' => [
        ['name' => 'Adenta Barrier', 'morning_at' => '06:30', 'afternoon_at' => '15:50'], ['name' => 'Ritz Junction', 'morning_at' => '06:45', 'afternoon_at' => '15:35'],
    ]]);
    $this->other = $save->route($this->admin, ['name' => 'Spintex', 'bus_id' => (string) $this->bus->id, 'stops' => [['name' => 'Coca-Cola', 'morning_at' => '06:20']]]);
    $this->p4 = chatStream('Primary 4');
    $this->set = app(SetRider::class);
});

function ride(object $student, array $data = [], ?BusRoute $route = null): BusRider
{
    $route ??= test()->route;

    return test()->set->handle(test()->admin, $student, ['bus_route_id' => $route->id, 'route_stop_id' => $route->stops->first()->id, 'trips' => 'both', ...$data]);
}

it('puts a pupil on a route at a stop and ticks the route fee; taking them off unticks it', function () {
    $ama = chatChild('Ama', $this->p4);
    $rider = ride($ama);

    expect($rider->must_be_met)->toBeFalse()
        ->and(StudentFeeOption::where(['student_id' => $ama->id, 'fee_item_id' => $this->fee->id])->exists())->toBeTrue()
        ->and(Activity::where(['log_name' => 'transport', 'subject_type' => BusRider::class])->count())->toBe(1);

    $this->set->remove($this->admin, $ama);

    expect(BusRider::current()->count())->toBe(0)
        ->and(StudentFeeOption::where('student_id', $ama->id)->exists())->toBeFalse();
});

it('never puts more riders on a trip than the bus has seats', function () {
    ride(chatChild('Ama', $this->p4));
    ride(chatChild('Kofi', $this->p4), ['trips' => 'morning']);

    expect(fn () => ride(chatChild('Esi', $this->p4)))->toThrow(ValidationException::class, 'full on the morning trip')
        ->and(fn () => ride(chatChild('Yaw', $this->p4), ['trips' => 'morning']))->toThrow(ValidationException::class, 'full on the morning trip');

    // The afternoon has one seat left.
    ride($yaa = chatChild('Yaa', $this->p4), ['trips' => 'afternoon']);
    expect(fn () => ride(chatChild('Kwame', $this->p4), ['trips' => 'afternoon']))->toThrow(ValidationException::class, 'full on the afternoon trip')
        ->and(TransportRules::routeRiders($this->route))->toBe(2);

    // The same bus does a second round, so another route has its own seats.
    expect(ride(chatChild('Kojo', $this->p4), [], $this->other)->exists)->toBeTrue()
        ->and(fn () => app(SaveTransport::class)->bus($this->admin, ['name' => 'Bus 1', 'registration' => 'GR 2471-21', 'seats' => '1'], $this->bus))
        ->toThrow(ValidationException::class, '2 pupils ride one trip');
});

it('moves a pupil between stops and routes, keeping the history and the right fee', function () {
    $ama = chatChild('Ama', $this->p4);
    $this->travelTo('2026-10-01 09:00');
    ride($ama);
    $this->travelTo('2026-10-28 09:00');

    $moved = ride($ama, ['route_stop_id' => $this->route->stops[1]->id]);
    expect(BusRider::where('student_id', $ama->id)->count())->toBe(2)
        ->and(BusRider::current()->where('student_id', $ama->id)->sole()->id)->toBe($moved->id)
        ->and(StudentFeeOption::where('student_id', $ama->id)->count())->toBe(1);

    ride($ama, [], $this->other);
    expect(StudentFeeOption::where('student_id', $ama->id)->exists())->toBeFalse() // Spintex has no fee
        ->and(BusRider::where('student_id', $ama->id)->count())->toBe(2) // the change made today replaced today's row
        ->and(BusRider::current()->where('student_id', $ama->id)->sole()->bus_route_id)->toBe($this->other->id);
});

it('marks Creche to KG pupils as must be met by default', function () {
    $kg = Stream::create(['school_class_id' => SchoolClass::create(['level' => 'kg', 'name' => 'KG 2', 'sequence' => 0])->id, 'name' => 'A']);
    $kofi = chatChild('Kofi', $kg);

    expect(ride($kofi)->must_be_met)->toBeTrue()
        ->and(ride(chatChild('Ama', $this->p4), ['must_be_met' => true])->must_be_met)->toBeTrue();
});

it('refuses a stop on another route, a pupil who has left, and staff who do not manage transport', function () {
    $ama = chatChild('Ama', $this->p4);
    expect(fn () => ride($ama, ['route_stop_id' => $this->other->stops->first()->id]))->toThrow(ValidationException::class, 'stop on this route')
        ->and(fn () => ride($ama, ['trips' => 'evening']))->toThrow(ValidationException::class, 'trips');

    $teacher = chatTeacher('Kwesi Mensah', classOf: $this->p4);
    expect(fn () => $this->set->handle(userOf($teacher), $ama, []))->toThrow(AuthorizationException::class);

    ride($ama);
    app(WithdrawStudent::class)->handle($ama, StudentStatus::Withdrawn, '2026-10-30');
    expect(BusRider::current()->count())->toBe(0)
        ->and(fn () => ride($ama->fresh()))->toThrow(ValidationException::class, 'not at the school');
});

it('lists riders by stop, finds a pupil, and puts a pupil on the bus on screen', function () {
    ride(chatChild('Kofi', $this->p4), ['route_stop_id' => $this->route->stops[1]->id]);
    $ama = chatChild('Ama', $this->p4);

    Livewire::actingAs($this->admin)->test(Riders::class)
        ->assertSeeInOrder(['Ritz Junction', 'Kofi Owusu'])->assertSee('1')
        ->call('startRider')->set('pupilSearch', 'Ama')->assertSee('Ama Owusu')
        ->call('choosePupil', $ama->id)
        ->set('form.route_stop_id', (string) $this->route->stops[0]->id)
        ->call('saveRider')->assertHasNoErrors()
        ->assertSeeInOrder(['Adenta Barrier', 'Ama Owusu', 'Ritz Junction', 'Kofi Owusu'])
        ->set('search', 'Kofi')->assertDontSee('Ama Owusu');

    $this->actingAs(userOf(chatTeacher('Akua Boateng')))->get('http://greenhill.localhost/transport/riders')->assertForbidden();
});
