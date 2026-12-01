<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Admissions\SaveIntake;
use App\Enums\PermissionKey;
use App\Enums\RoleKey;
use App\Livewire\Admissions\Intakes;
use App\Models\AdmissionIntake;
use App\Models\SchoolClass;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Sprint 11 (online admissions) step 1: classes open for applications.
*/

beforeEach(function () {
    $this->school = setUpChatSchool(); // Wednesday 28 Oct 2026
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->p1 = SchoolClass::where('name', 'Primary 1')->sole();
});

function openClass(array $data = [], ?AdmissionIntake $intake = null): AdmissionIntake
{
    return app(SaveIntake::class)->handle(test()->admin, [
        'school_class_id' => test()->p1->id, 'entry_year' => '2027/2028', 'opens_on' => '2026-10-01', 'closes_on' => '2027-03-31',
        'places' => '40', 'fee' => '150', 'documents' => "Birth certificate\nPassport photo\nbirth certificate", 'note' => 'Entrance test on Saturdays.', ...$data,
    ], $intake);
}

it('opens a class with its dates, places, fee and documents, logged', function () {
    $intake = openClass();

    expect($intake->fee->pesewas)->toBe(15000)
        ->and($intake->places)->toBe(40)
        ->and($intake->documents)->toBe(['Birth certificate', 'Passport photo']) // the repeat is dropped
        ->and($intake->isOpen())->toBeTrue()
        ->and($intake->state())->toBe('Open until 31 Mar 2027')
        ->and(Activity::where('log_name', 'admissions')->count())->toBe(1);
});

it('takes no fee and no place limit when left empty', function () {
    $intake = openClass(['fee' => '', 'places' => '']);

    expect($intake->fee->isZero())->toBeTrue()->and($intake->places)->toBeNull();
});

it('refuses what does not add up', function (array $data, string $field) {
    try {
        openClass($data);
        $this->fail('Expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);
    }
})->with([
    'no class' => [['school_class_id' => 0], 'school_class_id'],
    'year format' => [['entry_year' => '2027'], 'entry_year'],
    'year gap' => [['entry_year' => '2027/2029'], 'entry_year'],
    'closes first' => [['closes_on' => '2026-09-01'], 'closes_on'],
    'over a year' => [['closes_on' => '2028-01-01'], 'closes_on'],
    'places' => [['places' => '0'], 'places'],
    'fee' => [['fee' => 'free'], 'fee'],
    'too many documents' => [['documents' => "a\nb\nc\nd\ne\nf\ng"], 'documents'],
]);

it('allows one intake per class and entry year', function () {
    $intake = openClass();
    openClass(['entry_year' => '2028/2029']);

    expect(fn () => openClass())->toThrow(ValidationException::class, 'already takes applications for 2027/2028');
    openClass(['places' => '45'], $intake); // editing itself is fine
    expect($intake->fresh()->places)->toBe(45);
});

it('closes early, opens again, and knows when it is open', function () {
    $intake = openClass(['opens_on' => '2026-11-01']);
    expect($intake->state())->toBe('Opens 1 Nov 2026')->and(AdmissionIntake::openOn(CarbonImmutable::today())->count())->toBe(0);

    $this->travelTo('2026-11-05');
    expect(AdmissionIntake::openOn(CarbonImmutable::today())->count())->toBe(1);

    app(SaveIntake::class)->close($this->admin, $intake);
    expect($intake->fresh()->state())->toBe('Closed')->and(AdmissionIntake::openOn(CarbonImmutable::today())->count())->toBe(0);

    app(SaveIntake::class)->close($this->admin, $intake->fresh(), false);
    expect($intake->fresh()->isOpen())->toBeTrue();
});

it('is for staff who manage admissions: proprietor, head and administrator by default', function () {
    expect(RoleKey::Headteacher->defaultPermissions())->toContain(PermissionKey::AdmissionsManage)
        ->and(RoleKey::Bursar->defaultPermissions())->not->toContain(PermissionKey::AdmissionsManage);

    $bursar = User::factory()->for($this->school)->withTwoFactor()->create();
    $bursar->assignRole(RoleKey::Bursar->value);
    expect(fn () => app(SaveIntake::class)->handle($bursar, []))->toThrow(AuthorizationException::class);
    $this->actingAs($bursar)->get(route('admissions.intakes'))->assertForbidden();
});

it('grants the permission to existing schools\' roles once', function () {
    $role = Role::where('name', RoleKey::Administrator->value)->sole();
    $role->revokePermissionTo(PermissionKey::AdmissionsManage->value); // as a school set up before Sprint 11
    expect($role->fresh()->hasPermissionTo(PermissionKey::AdmissionsManage->value))->toBeFalse();

    $migration = require database_path('migrations/2026_12_04_100000_grant_admissions_permission.php');
    $migration->up();
    $migration->up(); // twice is harmless

    expect($role->fresh()->hasPermissionTo(PermissionKey::AdmissionsManage->value))->toBeTrue()
        ->and(DB::table('role_has_permissions')->where('role_id', $role->id)->where('permission_id', DB::table('permissions')->where('name', 'admissions.manage')->value('id'))->count())->toBe(1);
});

it('lets an administrator open and close a class on screen', function () {
    Livewire::actingAs($this->admin)->test(Intakes::class)
        ->assertSee('No class is taking applications yet')
        ->call('startCreate')
        ->assertSet('form.entry_year', '2027/2028')
        ->set('form.school_class_id', (string) $this->p1->id)->set('form.fee', '100')
        ->call('save')->assertHasNoErrors()
        ->assertSee('Primary 1')->assertSee('GH₵100.00')->assertSee('Open until');

    $intake = AdmissionIntake::sole();
    Livewire::actingAs($this->admin)->test(Intakes::class)->call('toggle', $intake->id)->assertSee('Closed');
});
