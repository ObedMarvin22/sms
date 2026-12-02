<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Hr\RequestLeave;
use App\Actions\Hr\SaveLeaveType;
use App\Actions\Hr\StaffSignIn;
use App\Enums\RoleKey;
use App\Livewire\Hr\SignIn;
use App\Livewire\Hr\StaffToday;
use App\Models\LeaveType;
use App\Models\StaffAttendance;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 14 (HR) step 5: staff sign in themselves; late after 07:30 by default. Now is Wednesday
| 28 Oct 2026.
*/

beforeEach(function () {
    Notification::fake();
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->hr = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->hr->assignRole(RoleKey::Administrator->value);
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value);
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: chatStream('Primary 4'), subjects: ['Mathematics']);
    $this->mrOwusu = chatTeacher('Kofi Owusu', classOf: chatStream('Primary 6'));
});

it('signs in once a day, late after the school\'s time, and out again', function () {
    $this->travelTo('2026-10-28 07:12:00');
    $row = app(StaffSignIn::class)->signIn(userOf($this->mrsAsante));
    expect($row->late)->toBeFalse()->and(fn () => app(StaffSignIn::class)->signIn(userOf($this->mrsAsante)))->toThrow(ValidationException::class, 'already signed in');

    $this->travelTo('2026-10-28 07:41:00');
    expect(app(StaffSignIn::class)->signIn(userOf($this->mrAddo))->late)->toBeTrue();

    $this->travelTo('2026-10-28 15:30:00');
    expect(app(StaffSignIn::class)->signOut(userOf($this->mrsAsante))->signed_out_at->format('H:i'))->toBe('15:30')
        ->and(fn () => app(StaffSignIn::class)->signIn($this->head))->toThrow(AuthorizationException::class); // no staff record
});

it('shows everyone on the board: in, late, on leave or not in', function () {
    $this->travelTo('2026-10-28 07:10:00');
    app(StaffSignIn::class)->signIn(userOf($this->mrsAsante));
    $this->travelTo('2026-10-28 08:05:00');
    app(StaffSignIn::class)->signIn(userOf($this->mrAddo));
    app(SaveLeaveType::class)->setUpDefaults($this->hr);
    $leave = app(RequestLeave::class)->ask($this->hr, $this->mrOwusu, LeaveType::where('name', 'Sick leave')->sole()->id, '2026-10-28', '2026-10-28', 'Malaria');
    app(RequestLeave::class)->decide($this->head, $leave, true);

    $board = collect(app(StaffSignIn::class)->board(today()->toImmutable()))->mapWithKeys(fn ($b) => [$b['staff']->full_name => $b['state']]);

    expect($board->all())->toBe(['Abena Asante' => 'in', 'Kofi Owusu' => 'leave', 'Kojo Addo' => 'late']);
});

it('lets HR staff record a sign-in with a reason, logged, and set the late time', function () {
    app(StaffSignIn::class)->record($this->hr, $this->mrOwusu, '2026-10-27', '07:20', 'Signed the book at the gate');

    expect(StaffAttendance::sole())->toMatchArray(['late' => false, 'recorded_by' => $this->hr->id])
        ->and(Activity::where('event', 'sign_in_recorded')->sole()->properties['to'])->toBe('07:20')
        ->and(fn () => app(StaffSignIn::class)->record($this->hr, $this->mrOwusu, '2026-10-27', '07:20', ''))->toThrow(ValidationException::class, 'Say why')
        ->and(fn () => app(StaffSignIn::class)->record($this->head, $this->mrOwusu, '2026-10-27', '07:20', 'x'))->toThrow(AuthorizationException::class);

    app(StaffSignIn::class)->setLateAfter($this->hr, '07:15');
    app(StaffSignIn::class)->record($this->hr, $this->mrOwusu, '2026-10-27', '07:20', 'Corrected time');
    expect(StaffAttendance::sole()->late)->toBeTrue();
});

describe('the screens', function () {
    it('signs in from the dashboard card', function () {
        $this->travelTo('2026-10-28 07:05:00');

        Livewire::actingAs(userOf($this->mrsAsante))->test(SignIn::class)
            ->assertSee('Sign in when you arrive')->call('signIn')->assertSee('Signed in at 07:05')->assertSee('Sign out');
        $this->actingAs(userOf($this->mrsAsante))->get('http://greenhill.localhost/dashboard')->assertSee('hr.sign-in');
    });

    it('shows the head today\'s board, filterable, and keeps teachers out', function () {
        $this->travelTo('2026-10-28 08:00:00');
        app(StaffSignIn::class)->signIn(userOf($this->mrsAsante));

        Livewire::actingAs($this->head)->test(StaffToday::class)
            ->assertSee('Staff today')->assertSee('Abena Asante')->assertSee('Not in yet')
            ->set('show', 'late')->assertSee('Abena Asante')->assertDontSee('Kojo Addo')
            ->assertDontSee('Record a sign-in'); // only HR staff record

        $this->actingAs(userOf($this->mrAddo))->get('http://greenhill.localhost/hr/staff-today')->assertForbidden();
    });
});
