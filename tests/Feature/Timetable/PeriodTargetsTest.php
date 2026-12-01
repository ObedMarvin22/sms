<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Staff\AssignTeacher;
use App\Actions\Timetable\SaveBellSchedule;
use App\Actions\Timetable\SavePeriodTargets;
use App\Enums\RoleKey;
use App\Livewire\Timetable\PeriodTargets;
use App\Models\PeriodTarget;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 10 (timetable) step 2: how many periods a week each subject gets in a class.
*/

beforeEach(function () {
    $this->school = setUpChatSchool(); // Primary and SHS classes with their subjects
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->p4 = SchoolClass::where('name', 'Primary 4')->sole();
    $this->maths = Subject::where('name', 'Mathematics')->sole();
});

it('fills in the usual numbers once, fitting a primary week', function () {
    $added = app(SavePeriodTargets::class)->fillDefaults($this->admin);

    expect($added)->toBeGreaterThan(20)
        ->and(app(SavePeriodTargets::class)->fillDefaults($this->admin))->toBe(0)
        ->and(PeriodTarget::where(['school_class_id' => $this->p4->id, 'subject_id' => $this->maths->id])->value('periods'))->toBe(6)
        ->and(PeriodTarget::where('school_class_id', $this->p4->id)->sum('periods'))->toEqual(38)
        ->and(PeriodTarget::where('school_class_id', SchoolClass::where('name', 'SHS 1')->sole()->id)
            ->where('subject_id', Subject::where('name', 'Physics')->sole()->id)->value('periods'))->toBe(5);
});

it('saves a class\'s numbers and logs them', function () {
    app(SavePeriodTargets::class)->handle($this->admin, $this->p4, [$this->maths->id => '7']);

    expect(PeriodTarget::where(['school_class_id' => $this->p4->id, 'subject_id' => $this->maths->id])->value('periods'))->toBe(7);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'timetable', 'event' => 'period_targets_saved']);
});

it('refuses a subject the class does not take, and numbers out of range', function (string $value) {
    app(SavePeriodTargets::class)->handle($this->admin, $this->p4, [$this->maths->id => $value]);
})->with(['16', '-1', 'six', '2.5'])->throws(ValidationException::class);

it('refuses a subject not taught in the class', function () {
    app(SavePeriodTargets::class)->handle($this->admin, $this->p4, [Subject::where('name', 'Physics')->sole()->id => '3']);
})->throws(ValidationException::class, 'not taught');

it('is only for staff who manage settings', function () {
    $teacher = User::factory()->for($this->school)->create();
    $teacher->assignRole(RoleKey::ClassTeacher->value);

    app(SavePeriodTargets::class)->handle($teacher, $this->p4, [$this->maths->id => '6']);
})->throws(AuthorizationException::class);

it('sums the week against the school day and flags streams with no teacher', function () {
    app(SaveBellSchedule::class)->setUpDefaults($this->admin);
    app(SavePeriodTargets::class)->fillDefaults($this->admin);
    $stream = $this->p4->streams()->sole();
    app(AssignTeacher::class)->handle($stream, $this->maths, Staff::factory()->for($this->school)->create());

    $summary = SavePeriodTargets::summary($this->p4);
    $maths = collect($summary['rows'])->firstWhere('subject.name', 'Mathematics');
    $english = collect($summary['rows'])->firstWhere('subject.name', 'English Language');

    expect($summary['total'])->toBe(38)->and($summary['capacity'])->toBe(40)->and($summary['electives'])->toBeFalse()
        ->and($maths['missing'])->toBe([])
        ->and($english['missing'])->toBe(['Primary 4A']);
});

it('lets an administrator fill in and change numbers on screen', function () {
    app(SaveBellSchedule::class)->setUpDefaults($this->admin);

    Livewire::actingAs($this->admin)->test(PeriodTargets::class, ['classId' => (string) $this->p4->id])
        ->call('fillDefaults')
        ->assertSet("periods.{$this->maths->id}", '6')
        ->assertSee('38 of the week\'s 40 lessons.')
        ->set("periods.{$this->maths->id}", '9')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('41 periods, but the week has only 40 lessons.')
        ->set("periods.{$this->maths->id}", '20')
        ->call('save')
        ->assertHasErrors("periods.{$this->maths->id}");

    $this->actingAs(User::factory()->for($this->school)->create())->get(route('timetable.targets'))->assertForbidden();
});
