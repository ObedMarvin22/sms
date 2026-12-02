<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Hr\LeaveBalances;
use App\Actions\Hr\RequestLeave;
use App\Actions\Hr\SaveLeaveType;
use App\Enums\LeaveStatus;
use App\Enums\RoleKey;
use App\Livewire\Hr\Leave;
use App\Livewire\Hr\MyLeave;
use App\Models\AcademicYear;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\LeaveDecided;
use App\Notifications\LeaveRequested;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 14 (HR) step 4: asking for and deciding leave. Now is Wednesday 28 Oct 2026. Annual leave
| is 15 working days.
*/

beforeEach(function () {
    Notification::fake();
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->hr = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->hr->assignRole(RoleKey::Administrator->value); // hr.manage
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value); // leave.approve
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrsAsante->forceFill(['gender' => 'female'])->save();
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: chatStream('Primary 4'), subjects: ['Mathematics']);
    app(SaveLeaveType::class)->setUpDefaults($this->hr);
    $this->annual = LeaveType::where('name', 'Annual leave')->sole();
    $this->sick = LeaveType::where('name', 'Sick leave')->sole();
});

function askLeave(string $from, string $to, ?LeaveType $type = null, ?Staff $staff = null, ?User $by = null): LeaveRequest
{
    $staff ??= test()->mrsAsante;

    return app(RequestLeave::class)->ask($by ?? userOf($staff), $staff, ($type ?? test()->annual)->id, $from, $to, 'Family visit');
}

describe('asking', function () {
    it('works out the working days, logs it, and emails those who approve', function () {
        $r = askLeave('2026-11-02', '2026-11-10'); // Mon to the next Tue: 7 working days

        expect($r->days)->toBe(7)->and($r->status)->toBe(LeaveStatus::Pending)
            ->and(Activity::where(['log_name' => 'leave', 'event' => 'requested'])->sole()->properties['days'])->toBe(7);
        Notification::assertSentTo($this->head, LeaveRequested::class);
        Notification::assertNotSentTo([$this->hr, userOf($this->mrsAsante)], LeaveRequested::class);
    });

    it('never lets a balance go below zero', function () {
        askLeave('2026-11-02', '2026-11-13'); // 10 days, waiting

        expect(fn () => askLeave('2026-11-16', '2026-11-23'))->toThrow(ValidationException::class, 'That is 6 days of Annual leave, and 5 days are left this year')
            ->and(askLeave('2026-11-16', '2026-11-20')->days)->toBe(5)
            ->and(collect(app(LeaveBalances::class)->for($this->mrsAsante, AcademicYear::current()->sole()))->first(fn ($b) => $b['type']->id === $this->annual->id)['left'])->toBe(0);
    });

    it('refuses overlapping leave, weekends only, someone else\'s leave, old dates and leave not for them', function () {
        askLeave('2026-11-02', '2026-11-06');
        $paternity = LeaveType::where('name', 'Paternity leave')->sole();

        expect(fn () => askLeave('2026-11-05', '2026-11-09'))->toThrow(ValidationException::class, 'already has Annual leave')
            ->and(fn () => askLeave('2026-11-07', '2026-11-08'))->toThrow(ValidationException::class, 'all weekends or school holidays')
            ->and(fn () => askLeave('2026-11-16', '2026-11-16', staff: $this->mrAddo, by: userOf($this->mrsAsante)))->toThrow(AuthorizationException::class)
            ->and(fn () => askLeave('2026-10-05', '2026-10-06', $this->sick))->toThrow(ValidationException::class, 'recorded by the school office')
            ->and(fn () => askLeave('2026-11-16', '2026-11-16', $paternity))->toThrow(ValidationException::class, 'Choose a kind of leave');
    });

    it('lets HR staff record leave for someone, also older sick leave', function () {
        $r = askLeave('2026-10-05', '2026-10-07', $this->sick, $this->mrAddo, $this->hr);

        expect($r->days)->toBe(3)->and($r->requested_by)->toBe($this->hr->id);
    });
});

describe('deciding', function () {
    it('approves, logs it and emails the person', function () {
        $r = askLeave('2026-11-02', '2026-11-04');
        app(RequestLeave::class)->decide($this->head, $r, true);

        expect($r->fresh()->status)->toBe(LeaveStatus::Approved)->and($r->fresh()->decided_by)->toBe($this->head->id)
            ->and(Activity::where('event', 'approved')->count())->toBe(1);
        Notification::assertSentTo(userOf($this->mrsAsante), LeaveDecided::class);
    });

    it('needs a reason to decline, someone else to decide your own, and only once', function () {
        $r = askLeave('2026-11-02', '2026-11-04');
        $headStaff = Staff::factory()->for($this->school)->create(['user_id' => $this->head->id, 'first_name' => 'Ama', 'last_name' => 'Head']);
        $own = askLeave('2026-11-02', '2026-11-03', staff: $headStaff, by: $this->head);

        expect(fn () => app(RequestLeave::class)->decide($this->head, $r, false))->toThrow(ValidationException::class, 'Say why')
            ->and(fn () => app(RequestLeave::class)->decide($this->head, $own, true))->toThrow(AuthorizationException::class, 'Someone else')
            ->and(fn () => app(RequestLeave::class)->decide($this->hr, $r, true))->toThrow(AuthorizationException::class);

        app(RequestLeave::class)->decide($this->head, $r, false, 'Exams that week');
        expect(fn () => app(RequestLeave::class)->decide($this->head, $r->fresh(), true))->toThrow(ValidationException::class, 'already been declined');
    });

    it('lets the person cancel waiting leave, and approved leave until it starts', function () {
        $r = askLeave('2026-11-02', '2026-11-04');
        app(RequestLeave::class)->decide($this->head, $r, true);
        app(RequestLeave::class)->cancel(userOf($this->mrsAsante), $r->fresh());
        expect($r->fresh()->status)->toBe(LeaveStatus::Cancelled);

        $later = askLeave('2026-11-02', '2026-11-04');
        app(RequestLeave::class)->decide($this->head, $later, true);
        $this->travelTo('2026-11-03 09:00:00');
        expect(fn () => app(RequestLeave::class)->cancel(userOf($this->mrsAsante), $later->fresh()))->toThrow(ValidationException::class, 'has started');
    });
});

describe('the screens', function () {
    it('lets a member of staff see the days and ask from My leave', function () {
        Livewire::actingAs(userOf($this->mrsAsante))->test(MyLeave::class)
            ->assertSee('15')->assertSee('days left')
            ->set('typeId', (string) $this->annual->id)->set('from', '2026-11-02')->set('to', '2026-11-06')->assertSee('5 days of leave')
            ->call('ask')->assertHasNoErrors()->assertSee('Waiting for approval')->assertSee('10');
    });

    it('lets the head approve from Leave, and shows who is away', function () {
        $r = askLeave('2026-11-02', '2026-11-04');

        Livewire::actingAs($this->head)->test(Leave::class)
            ->assertSee('Abena Asante · Annual leave')
            ->call('startDecision', $r->id, true)->call('decide')->assertHasNoErrors()
            ->assertSee('No leave waiting for a decision')
            ->set('tab', 'away')->assertSee('Mon 2 Nov')->assertSee('Abena Asante')
            ->set('tab', 'all')->assertSee('Approved');
    });

    it('keeps teachers out of Leave', function () {
        $this->actingAs(userOf($this->mrAddo))->get('http://greenhill.localhost/hr/leave')->assertForbidden();
        $this->actingAs(userOf($this->mrAddo))->get('http://greenhill.localhost/my-leave')->assertOk();
    });
});
