<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Transport\SaveTransport;
use App\Enums\PermissionKey;
use App\Enums\RoleKey;
use App\Livewire\Transport\Routes;
use App\Models\Bus;
use App\Models\BusRoute;
use App\Models\FeeItem;
use App\Models\RouteStop;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Sprint 16 (transport) step 1: routes, stops and buses.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value); // transport.manage
    $this->driver = chatTeacher('Kwesi Mensah', classOf: chatStream('Primary 4'));
    $this->attendant = chatTeacher('Akua Boateng', classOf: chatStream('Primary 6'));
    $this->fee = FeeItem::create(['name' => 'Transport: Adenta route', 'category' => 'transport', 'is_optional' => true, 'is_active' => true]);
    $this->save = app(SaveTransport::class);
});

function saveBus(array $data = []): Bus
{
    return test()->save->bus(test()->admin, ['name' => 'Bus 1', 'registration' => 'gr 2471-21', 'seats' => '30', ...$data]);
}

function saveRoute(array $data = [], ?BusRoute $route = null): BusRoute
{
    return test()->save->route(test()->admin, [
        'name' => 'Adenta – East Legon', 'bus_id' => '', 'driver_staff_id' => (string) test()->driver->id,
        'attendant_staff_id' => (string) test()->attendant->id, 'fee_item_id' => (string) test()->fee->id,
        'stops' => [
            ['name' => 'Adenta Barrier', 'morning_at' => '06:30', 'afternoon_at' => '15:50'],
            ['name' => 'Ritz Junction', 'morning_at' => '06:45', 'afternoon_at' => '15:35'],
            ['name' => '', 'morning_at' => '', 'afternoon_at' => ''],
        ], ...$data,
    ], $route);
}

it('adds a bus, and refuses a bad number plate, a second bus with it, and no seats', function () {
    expect(saveBus()->registration)->toBe('GR 2471-21')
        ->and(fn () => saveBus(['registration' => 'not a plate']))->toThrow(ValidationException::class, 'number plate')
        ->and(fn () => saveBus(['name' => 'Bus 2']))->toThrow(ValidationException::class, 'already a bus')
        ->and(fn () => saveBus(['registration' => 'AS 100-22', 'seats' => '0']))->toThrow(ValidationException::class, 'seats');
});

it('saves a route with its stops in order, and keeps stops when edited', function () {
    $route = saveRoute(['bus_id' => (string) saveBus()->id]);

    expect($route->stops->pluck('name')->all())->toBe(['Adenta Barrier', 'Ritz Junction'])
        ->and($route->stops->first()->morning_at)->toBe('06:30:00')
        ->and(Activity::where(['log_name' => 'transport', 'subject_type' => BusRoute::class])->count())->toBe(1)
        ->and(Activity::where(['log_name' => 'transport', 'subject_type' => RouteStop::class])->count())->toBe(2);

    $stops = $route->stops;
    saveRoute(['stops' => [
        ['id' => $stops[1]->id, 'name' => 'Ritz Junction', 'morning_at' => '06:40', 'afternoon_at' => '15:35'],
        ['id' => $stops[0]->id, 'name' => 'Adenta Barrier', 'morning_at' => '06:50', 'afternoon_at' => '15:50'],
        ['name' => 'Legon gate', 'morning_at' => '07:05', 'afternoon_at' => '15:20'],
    ]], $route);

    expect($route->fresh()->stops->pluck('name')->all())->toBe(['Ritz Junction', 'Adenta Barrier', 'Legon gate'])
        ->and($route->fresh()->stops[1]->id)->toBe($stops[0]->id); // the same stop, moved
});

it('refuses a route without stops, bad times, a fee item that is not optional transport, and a fee used twice', function () {
    $tuition = FeeItem::create(['name' => 'Tuition', 'category' => 'tuition', 'is_optional' => false, 'is_active' => true]);
    saveRoute();

    expect(fn () => saveRoute(['name' => 'Spintex', 'fee_item_id' => '', 'stops' => []]))->toThrow(ValidationException::class, 'stops')
        ->and(fn () => saveRoute(['name' => 'Spintex', 'fee_item_id' => '', 'stops' => [['name' => 'Coca-Cola', 'morning_at' => '6.30']]]))->toThrow(ValidationException::class, 'times like 06:45')
        ->and(fn () => saveRoute(['name' => 'Spintex', 'fee_item_id' => (string) $tuition->id]))->toThrow(ValidationException::class, 'optional Transport fee')
        ->and(fn () => saveRoute(['name' => 'Spintex']))->toThrow(ValidationException::class, 'already charges that fee')
        ->and(fn () => saveRoute())->toThrow(ValidationException::class, 'already a route with that name');
});

it('is for staff who manage transport', function () {
    expect(fn () => test()->save->route(userOf($this->driver), ['name' => 'X']))->toThrow(AuthorizationException::class);

    $this->actingAs(userOf($this->driver))->get('http://greenhill.localhost/transport/routes')->assertForbidden();
    $this->actingAs($this->admin)->get('http://greenhill.localhost/transport/routes')->assertOk();
});

it('gives every school a Bus attendant role that can mark pupils on and off', function () {
    $role = Role::findByName(RoleKey::BusAttendant->value);

    expect($role->hasPermissionTo(PermissionKey::TransportBoard->value))->toBeTrue()
        ->and($role->hasPermissionTo(PermissionKey::TransportManage->value))->toBeFalse();
});

it('shows routes with their stops and adds a route on screen', function () {
    saveBus();

    Livewire::actingAs($this->admin)->test(Routes::class)
        ->assertSee('No routes yet')->assertSee('GR 2471-21')
        ->call('startRoute')->set('route.name', 'Spintex – Tema')
        ->set('route.stops.0.name', 'Coca-Cola roundabout')->set('route.stops.0.morning_at', '06:20')
        ->call('saveRoute')->assertHasNoErrors()
        ->assertSee('Spintex – Tema')->assertSee('Coca-Cola roundabout')->assertSee('06:20');
});
