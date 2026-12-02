<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Calendar\SaveCalendarEvent;
use App\Actions\Hr\LeaveBalances;
use App\Actions\Hr\LeaveDays;
use App\Actions\Hr\SaveLeaveType;
use App\Enums\RoleKey;
use App\Livewire\Hr\LeaveTypes;
use App\Livewire\Staff\File;
use App\Models\AcademicYear;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 14 (HR) step 3: leave types and balances. Now is Wednesday 28 Oct 2026; the leave year
| is the academic year 2026/2027.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->hr = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->hr->assignRole(RoleKey::Administrator->value);
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrsAsante->forceFill(['gender' => 'female'])->save();
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: chatStream('Primary 4'), subjects: ['Mathematics']);
    $this->mrAddo->forceFill(['gender' => 'male'])->save();
    $this->year = AcademicYear::current()->sole();
    app(SaveLeaveType::class)->setUpDefaults($this->hr);
    $this->annual = LeaveType::where('name', 'Annual leave')->sole();
});

function leaveTaken($staff, LeaveType $type, int $days, string $status = 'approved'): LeaveRequest
{
    $r = LeaveRequest::create(['staff_id' => $staff->id, 'leave_type_id' => $type->id, 'academic_year_id' => test()->year->id,
        'starts_on' => '2026-11-02', 'ends_on' => '2026-11-06', 'days' => $days]);
    $r->forceFill(['status' => $status])->save();

    return $r;
}

describe('counting days', function () {
    it('counts working days, skipping weekends, public holidays and closures', function () {
        app(SaveCalendarEvent::class)->handle($this->hr, ['title' => 'Staff retreat', 'kind' => 'closure', 'starts_on' => '2026-11-04']);
        app(SaveCalendarEvent::class)->handle($this->hr, ['title' => 'A holiday', 'kind' => 'holiday', 'starts_on' => '2026-11-06']);

        // Mon 2 Nov – Tue 10 Nov: 7 weekdays, less the closure and the holiday.
        expect(LeaveDays::count($this->annual, CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-10')))->toBe(5)
            ->and(LeaveDays::workingDays(CarbonImmutable::parse('2026-11-06'), CarbonImmutable::parse('2026-11-09')))->toBe(['2026-11-09']);
    });

    it('counts every day for calendar-day leave', function () {
        $maternity = LeaveType::where('name', 'Maternity leave')->sole();

        expect(LeaveDays::count($maternity, CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2027-01-24')))->toBe(84);
    });
});

describe('leave types', function () {
    it('starts from the usual Labour Act types, once', function () {
        expect(LeaveType::orderBy('sequence')->pluck('days_per_year', 'name')->all())->toBe([
            'Annual leave' => 15, 'Sick leave' => null, 'Maternity leave' => 84, 'Paternity leave' => 5, 'Compassionate leave' => 3, 'Study leave' => null,
        ])->and(app(SaveLeaveType::class)->setUpDefaults($this->hr))->toBe(0);
    });

    it('changes a type, and refuses a clash, no-limit carry-over and staff who do not manage HR', function () {
        app(SaveLeaveType::class)->handle($this->hr, ['name' => 'Annual leave', 'days_per_year' => '20', 'counts' => 'working', 'carry_over_max' => '5'], $this->annual);

        expect($this->annual->fresh()->days_per_year)->toBe(20)
            ->and(fn () => app(SaveLeaveType::class)->handle($this->hr, ['name' => 'Sick leave']))->toThrow(ValidationException::class, 'already leave with that name')
            ->and(fn () => app(SaveLeaveType::class)->handle($this->hr, ['name' => 'Sabbatical', 'days_per_year' => '', 'carry_over_max' => '3']))->toThrow(ValidationException::class, 'only for leave with a number of days')
            ->and(fn () => app(SaveLeaveType::class)->handle(userOf($this->mrAddo), ['name' => 'Sabbatical']))->toThrow(AuthorizationException::class);
    });

    it('offers the usual types on an empty page, and lists them after', function () {
        LeaveType::query()->delete();

        Livewire::actingAs($this->hr)->test(LeaveTypes::class)
            ->assertSee('No leave types yet')->call('setUpDefaults')
            ->assertSee('Annual leave')->assertSee('Maternity leave')->assertSee('Calendar days');
    });
});

describe('balances', function () {
    it('gives each person their types, less what is taken and waiting', function () {
        leaveTaken($this->mrsAsante, $this->annual, 4);
        leaveTaken($this->mrsAsante, $this->annual, 2, 'pending');
        leaveTaken($this->mrsAsante, $this->annual, 3, 'declined');

        $rows = collect(app(LeaveBalances::class)->for($this->mrsAsante, $this->year))->keyBy(fn ($r) => $r['type']->name);

        expect($rows->keys()->all())->toBe(['Annual leave', 'Sick leave', 'Maternity leave', 'Compassionate leave', 'Study leave']) // no paternity for her
            ->and($rows['Annual leave'])->toMatchArray(['days' => 15, 'taken' => 4, 'pending' => 2, 'left' => 9])
            ->and($rows['Sick leave']['left'])->toBeNull()
            ->and(collect(app(LeaveBalances::class)->for($this->mrAddo, $this->year))->map(fn ($r) => $r['type']->name))->toContain('Paternity leave')->not->toContain('Maternity leave');
    });

    it('sets a person\'s own days and days carried over, never below what they used', function () {
        app(SaveLeaveType::class)->handle($this->hr, ['name' => 'Annual leave', 'days_per_year' => '15', 'carry_over_max' => '5'], $this->annual);
        leaveTaken($this->mrsAsante, $this->annual, 8);
        app(LeaveBalances::class)->set($this->hr, $this->mrsAsante, $this->annual->fresh(), $this->year, 10, 3);

        $row = collect(app(LeaveBalances::class)->for($this->mrsAsante, $this->year))->first(fn ($r) => $r['type']->id === $this->annual->id);
        expect($row)->toMatchArray(['days' => 10, 'carried' => 3, 'left' => 5, 'own' => true])
            ->and(fn () => app(LeaveBalances::class)->set($this->hr, $this->mrsAsante, $this->annual->fresh(), $this->year, 5, 0))->toThrow(ValidationException::class, 'already taken or asked for 8 days')
            ->and(fn () => app(LeaveBalances::class)->set($this->hr, $this->mrsAsante, $this->annual->fresh(), $this->year, 15, 6))->toThrow(ValidationException::class, 'Up to 5 days');
    });

    it('shows balances on the staff file, adjustable by HR staff', function () {
        leaveTaken($this->mrsAsante, $this->annual, 4);

        Livewire::actingAs($this->hr)->test(File::class, ['staff' => $this->mrsAsante->id])
            ->assertSee('Leave this year')->assertSee('of 15 days left')->assertSee('4 taken')
            ->call('startLeave', $this->annual->id)->set('leaveDays', '12')->call('saveLeave')->assertHasNoErrors()
            ->assertSee('of 12 days left');
    });
});
