<?php

require_once __DIR__.'/../Reports/helpers.php';
require_once __DIR__.'/../Attendance/helpers.php';

use App\Actions\Analytics\AttendanceFigures;
use App\Actions\Analytics\SetAbsenceThreshold;
use App\Actions\Calendar\SaveCalendarEvent;
use App\Enums\RoleKey;
use App\Livewire\Analytics\Attendance;
use App\Models\AttendanceRecord;
use App\Models\SchoolClass;
use App\Models\Term;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 13 (analytics) step 3: attendance in detail. Now is Wednesday 28 Oct 2026; the first
| term began Tuesday 8 Sep.
*/

beforeEach(function () {
    setUpFeeSchool();
    $this->onSchool($this->school);
    $this->head = staffWith(RoleKey::Headteacher);
    $this->stream = SchoolClass::where('name', 'Primary 1')->sole()->streams()->sole();
    $this->teacher = classTeacherOf($this->stream);
    $this->ama = feeStudent('Ama');
    $this->kofi = feeStudent('Kofi');
    $this->esi = feeStudent('Esi');
    $this->term = Term::current()->sole();
});

function analyticsPastRegister(array $statuses, string $date): void
{
    register(test()->head, test()->stream, $statuses, $date, 'Entered from the paper register');
}

it('agrees with the registers, mark for mark', function () {
    analyticsPastRegister([$this->kofi->id => 'absent'], '2026-10-26');
    analyticsPastRegister([$this->kofi->id => 'absent', $this->esi->id => 'late'], '2026-10-27');

    $totals = app(AttendanceFigures::class)->totals($this->term->starts_on, CarbonImmutable::today());
    $inRegisters = AttendanceRecord::whereIn('status', ['present', 'late'])->count();

    expect($totals['present'])->toBe($inRegisters)->toBe(4)
        ->and($totals['total'])->toBe(AttendanceRecord::count())->toBe(6);
});

it('counts school days without a register, skipping weekends and closures, up to yesterday', function () {
    app(SaveCalendarEvent::class)->handle($this->head, ['title' => 'Staff training', 'kind' => 'closure', 'starts_on' => '2026-10-23']);
    analyticsPastRegister([], '2026-10-26');

    $f = app(AttendanceFigures::class);
    $days = $f->schoolDays(CarbonImmutable::parse('2026-10-19'), CarbonImmutable::parse('2026-10-27'));

    expect($days)->toBe(['2026-10-19', '2026-10-20', '2026-10-21', '2026-10-22', '2026-10-26', '2026-10-27']);

    $row = $f->byStream($this->term)[0];
    $schoolDaysToYesterday = count($f->schoolDays($this->term->starts_on, CarbonImmutable::parse('2026-10-27')));
    expect($row['missing'])->toBe($schoolDaysToYesterday - 1);
});

it('gives each class its week by week rate, blank where no register', function () {
    analyticsPastRegister([$this->kofi->id => 'absent'], '2026-10-26');
    analyticsPastRegister([], '2026-10-14');

    $row = app(AttendanceFigures::class)->byStream($this->term)[0];

    expect($row['stream'])->toBe($this->stream->full_name)
        ->and($row['weeks']['2026-10-12'])->toBe(100.0)
        ->and($row['weeks']['2026-10-19'])->toBeNull()
        ->and($row['weeks']['2026-10-26'])->toBe(66.7)
        ->and($row['rate'])->toBe(83.3);
});

it('lists pupils by their attendance, with absences, lates and excused days', function () {
    analyticsPastRegister([$this->kofi->id => 'absent'], '2026-10-26');
    analyticsPastRegister([$this->kofi->id => 'excused', $this->esi->id => 'late'], '2026-10-27');

    $kofi = collect(app(AttendanceFigures::class)->byPupil($this->term))->firstWhere('student_id', $this->kofi->id);

    expect($kofi)->toMatchArray(['marked' => 2, 'present' => 0, 'absent' => 1, 'excused' => 1, 'late' => 0, 'rate' => 0.0]);
});

describe('the page', function () {
    beforeEach(function () {
        analyticsPastRegister([$this->kofi->id => 'absent'], '2026-10-26');
        analyticsPastRegister([$this->kofi->id => 'absent', $this->esi->id => 'absent'], '2026-10-27');
    });

    it('flags pupils below the line, and can show everyone, search and sort', function () {
        Livewire::actingAs($this->head)->test(Attendance::class)
            ->assertSee('Pupils below 90%')->assertSee('Kofi Mensah')->assertSee('Esi Mensah')->assertDontSee('Ama Mensah')
            ->set('everyone', true)->assertSee('Ama Mensah')
            ->set('search', 'kofi')->assertSee('Kofi Mensah')->assertDontSee('Esi Mensah')
            ->set('search', '')->assertSeeInOrder(['Kofi Mensah', 'Esi Mensah', 'Ama Mensah']) // lowest first
            ->call('sortBy', 'rate')->assertSeeInOrder(['Ama Mensah', 'Esi Mensah', 'Kofi Mensah']);
    });

    it('pages a long list', function () {
        foreach (range(1, 16) as $i) {
            feeStudent("Pupil{$i}");
        }
        analyticsPastRegister([], '2026-10-23');

        Livewire::actingAs($this->head)->test(Attendance::class)->set('everyone', true)
            ->assertSee('1–15 of 19')->call('goTo', 2)->assertSee('16–19 of 19');
    });

    it('lets staff who manage settings move the line, logged', function () {
        Livewire::actingAs($this->head)->test(Attendance::class)
            ->set('threshold', '50')->call('saveThreshold')->assertHasNoErrors()
            ->assertSee('Pupils below 50%')->assertSee('Kofi Mensah')->assertDontSee('Esi Mensah');

        expect(Activity::where('event', 'absence_threshold_set')->sole()->properties->all())->toEqual(['old' => 90, 'new' => 50])
            ->and(fn () => app(SetAbsenceThreshold::class)->handle($this->head, $this->school, '40'))->toThrow(ValidationException::class)
            ->and(fn () => app(SetAbsenceThreshold::class)->handle(staffWith(RoleKey::Bursar), $this->school, '80'))->toThrow(AuthorizationException::class);
    });

    it('is for staff with whole-school analytics only', function () {
        $this->actingAs($this->head)->get('http://greenhill.localhost/analytics/attendance')->assertOk()->assertSee('Every class by week');
        $this->actingAs($this->teacher)->get('http://greenhill.localhost/analytics/attendance')->assertForbidden();
        $this->actingAs(staffWith(RoleKey::Bursar))->get('http://greenhill.localhost/analytics/attendance')->assertForbidden();
    });
});
