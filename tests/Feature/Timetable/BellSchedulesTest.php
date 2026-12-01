<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Timetable\SaveBellSchedule;
use App\Actions\Timetable\TimetableRules;
use App\Enums\PeriodKind;
use App\Enums\RoleKey;
use App\Livewire\Timetable\BellSchedules;
use App\Models\BellPeriod;
use App\Models\BellSchedule;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Timetable\DefaultBellSchedules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 10 (timetable) step 1: bell schedules, the school day each class follows.
*/

beforeEach(function () {
    $this->school = setUpChatSchool(); // Primary and SHS classes
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
});

function day(array $rows, string $name = 'Short day', ?BellSchedule $schedule = null): BellSchedule
{
    return app(SaveBellSchedule::class)->handle(test()->admin, ['name' => $name, 'periods' => $rows], $schedule);
}

function row(string $label, string $from, string $to, string $kind = 'lesson', ?int $id = null): array
{
    return ['id' => $id, 'kind' => $kind, 'label' => $label, 'starts_at' => $from, 'ends_at' => $to];
}

it('sets up the usual two school days, each class on the one for its level, once', function () {
    expect(app(SaveBellSchedule::class)->setUpDefaults($this->admin))->toBe(2)
        ->and(app(SaveBellSchedule::class)->setUpDefaults($this->admin))->toBe(0);

    $primary = BellSchedule::where('name', DefaultBellSchedules::PRIMARY)->sole();
    $secondary = BellSchedule::where('name', DefaultBellSchedules::SECONDARY)->sole();
    expect($primary->is_default)->toBeTrue()->and($secondary->is_default)->toBeFalse()
        ->and($primary->periods->where('kind', PeriodKind::Lesson))->toHaveCount(8)
        ->and($secondary->periods->where('kind', PeriodKind::Lesson))->toHaveCount(9)
        ->and($primary->periods->first()->times())->toBe('08:00–08:15')
        ->and(TimetableRules::scheduleFor(SchoolClass::where('name', 'Primary 3')->sole())->is($primary))->toBeTrue()
        ->and(TimetableRules::scheduleFor(SchoolClass::where('name', 'SHS 2')->sole())->is($secondary))->toBeTrue();
});

it('makes the first schedule the default, and a class with none follows the default', function () {
    $short = day([row('Period 1', '08:00', '08:40')]);
    $class = SchoolClass::where('name', 'Primary 1')->sole();

    expect($short->is_default)->toBeTrue()
        ->and(TimetableRules::scheduleFor($class)->is($short))->toBeTrue();
});

it('keeps each row\'s id when edited, removes rows left out, and logs it', function () {
    $schedule = day([row('Period 1', '08:00', '08:40'), row('Break', '08:40', '09:00', 'break'), row('Period 2', '09:00', '09:40')]);
    [$p1, , $p2] = $schedule->periods->all();

    day([row('Period 1', '08:00', '08:45', id: $p1->id), row('Period 2', '08:45', '09:30', id: $p2->id), row('Period 3', '09:30', '10:15')], schedule: $schedule);

    $periods = $schedule->fresh()->periods;
    expect($periods->pluck('label')->all())->toBe(['Period 1', 'Period 2', 'Period 3'])
        ->and($periods[0]->id)->toBe($p1->id)->and($periods[1]->id)->toBe($p2->id)
        ->and($periods[1]->sequence)->toBe(2)
        ->and(BellPeriod::count())->toBe(3)
        ->and(Activity::where('event', 'periods_saved')->count())->toBe(2);
});

it('refuses a day that does not add up', function (array $data, string $field) {
    day([row('Period 1', '08:00', '08:40')], 'Taken');

    try {
        app(SaveBellSchedule::class)->handle($this->admin, $data);
        $this->fail('Expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);
    }
})->with([
    'no name' => [['name' => '', 'periods' => [row('Period 1', '08:00', '08:40')]], 'name'],
    'name taken' => [['name' => 'Taken', 'periods' => [row('Period 1', '08:00', '08:40')]], 'name'],
    'no rows' => [['name' => 'Day', 'periods' => []], 'periods'],
    'no lesson' => [['name' => 'Day', 'periods' => [row('Break', '08:00', '08:30', 'break')]], 'periods'],
    'bad time' => [['name' => 'Day', 'periods' => [row('Period 1', '8am', '08:40')]], 'periods.0.starts_at'],
    'ends first' => [['name' => 'Day', 'periods' => [row('Period 1', '08:40', '08:00')]], 'periods.0.ends_at'],
    'overlap' => [['name' => 'Day', 'periods' => [row('Period 1', '08:00', '08:40'), row('Period 2', '08:30', '09:10')]], 'periods.1.starts_at'],
    'bad kind' => [['name' => 'Day', 'periods' => [row('Period 1', '08:00', '08:40', 'nap')]], 'periods.0.kind'],
    'too many' => [['name' => 'Day', 'periods' => array_map(fn ($i) => row("P{$i}", sprintf('%02d:00', $i), sprintf('%02d:30', $i)), range(1, 17))], 'periods'],
]);

it('switches the default, refuses to remove it, and moves a removed schedule\'s classes to the default', function () {
    app(SaveBellSchedule::class)->setUpDefaults($this->admin);
    $primary = BellSchedule::where('name', DefaultBellSchedules::PRIMARY)->sole();
    $secondary = BellSchedule::where('name', DefaultBellSchedules::SECONDARY)->sole();

    expect(fn () => app(SaveBellSchedule::class)->delete($this->admin, $primary))->toThrow(ValidationException::class, 'default');

    app(SaveBellSchedule::class)->makeDefault($this->admin, $secondary);
    expect($primary->fresh()->is_default)->toBeFalse()->and($secondary->fresh()->is_default)->toBeTrue();

    app(SaveBellSchedule::class)->delete($this->admin, $primary->fresh());
    expect(SchoolClass::where('name', 'Primary 1')->sole()->bell_schedule_id)->toBeNull()
        ->and(TimetableRules::scheduleFor(SchoolClass::where('name', 'Primary 1')->sole())->is($secondary))->toBeTrue();
});

it('is only for staff who manage settings', function () {
    $teacher = User::factory()->for($this->school)->create();
    $teacher->assignRole(RoleKey::ClassTeacher->value);

    app(SaveBellSchedule::class)->handle($teacher, ['name' => 'Day', 'periods' => [row('Period 1', '08:00', '08:40')]]);
})->throws(AuthorizationException::class);

it('lets an administrator set up, edit and assign school days on screen', function () {
    $screen = Livewire::actingAs($this->admin)->test(BellSchedules::class)
        ->assertSee('No school day set up yet')
        ->call('setUpDefaults')
        ->assertSee(DefaultBellSchedules::SECONDARY)
        ->assertSee('8 lessons a day');

    $secondary = BellSchedule::where('name', DefaultBellSchedules::SECONDARY)->sole();
    $screen->call('startEdit', $secondary->id)
        ->call('addRow')
        ->assertSet('periods.12.starts_at', '14:55')->assertSet('periods.12.ends_at', '15:35')->assertSet('periods.12.label', 'Period 10')
        ->call('save')->assertHasNoErrors();
    expect($secondary->fresh()->periods)->toHaveCount(13);

    $p1 = SchoolClass::where('name', 'Primary 1')->sole();
    $screen->call('assign', $p1->id, (string) $secondary->id);
    expect($p1->fresh()->bell_schedule_id)->toBe($secondary->id);

    $this->actingAs(User::factory()->for($this->school)->create())->get(route('timetable.bell-schedules'))->assertForbidden();
});
