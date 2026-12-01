<?php

require_once __DIR__.'/../Attendance/helpers.php';
require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Attendance\AttendanceRules;
use App\Actions\Attendance\ReportAbsence;
use App\Actions\Calendar\SaveCalendarEvent;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\CalendarEventKind;
use App\Enums\RoleKey;
use App\Livewire\Calendar\Index;
use App\Models\AcademicYear;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Support\Calendar\GhanaPublicHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Parent app 2, step 2: the school calendar. Holidays and closures mean no register and no
| absence report; parents see the dates and can add them to their phone's calendar.
*/

beforeEach(function () {
    $this->school = setUpChatSchool(); // Wednesday 28 Oct 2026, 09:00; first term 8 Sep to 18 Dec
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->p2 = chatStream('Primary 2');
    $this->kofi = chatChild('Kofi', $this->p2);
});

function addDate(array $data = []): CalendarEvent
{
    return app(SaveCalendarEvent::class)->handle(test()->admin, ['title' => 'Sports day', 'kind' => 'event', 'starts_on' => '2026-11-06', ...$data]);
}

describe('Ghana public holidays', function () {
    it('works out the 2026 and 2027 dates, Easter and Farmers\' Day included', function () {
        $dates = fn (int $year) => collect(GhanaPublicHolidays::for($year))->mapWithKeys(fn ($h) => [$h['title'] => $h['date']->toDateString()]);

        expect($dates(2026)->all())->toMatchArray([
            'Good Friday' => '2026-04-03', 'Easter Monday' => '2026-04-06', 'Republic Day' => '2026-07-01',
            "Founder's Day" => '2026-09-21', "Farmers' Day" => '2026-12-04', 'Boxing Day' => '2026-12-26',
        ])
            ->and($dates(2026))->toHaveCount(11)->not->toHaveKey('Founders\' Day (4 August)')
            ->and($dates(2027)['Good Friday'])->toBe('2027-03-26')
            ->and($dates(2027)["Farmers' Day"])->toBe('2027-12-03');
    });

    it('adds the holidays inside the academic year once', function () {
        $year = AcademicYear::current()->sole();

        $added = app(SaveCalendarEvent::class)->addPublicHolidays($this->admin, $year);
        $again = app(SaveCalendarEvent::class)->addPublicHolidays($this->admin, $year);

        $first = CalendarEvent::orderBy('starts_on')->first();
        $last = CalendarEvent::orderByDesc('starts_on')->first();
        expect($added)->toBeGreaterThan(8)->and($again)->toBe(0)
            ->and($first->starts_on->gte($year->starts_on))->toBeTrue()
            ->and($last->ends_on->lte($year->ends_on))->toBeTrue()
            ->and(CalendarEvent::where('kind', '!=', CalendarEventKind::Holiday->value)->count())->toBe(0);
    });
});

describe('saving dates', function () {
    it('adds, changes and removes a date, all logged', function () {
        $event = addDate(['starts_at' => '09:30', 'note' => 'Children wear house colours']);
        expect($event->starts_at)->toBe('09:30:00')->and($event->when())->toBe('Fri 6 Nov, 09:30');

        app(SaveCalendarEvent::class)->handle($this->admin, ['title' => 'Mid-term break', 'kind' => 'closure', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-04'], $event);
        expect($event->fresh()->when())->toBe('Mon 2 Nov to Wed 4 Nov');

        app(SaveCalendarEvent::class)->delete($this->admin, $event);
        expect(CalendarEvent::count())->toBe(0)
            ->and(Activity::where('log_name', 'calendar')->pluck('event')->all())->toBe(['created', 'updated', 'deleted']);
    });

    it('refuses bad input', function (array $data, string $field) {
        expect(fn () => addDate($data))->toThrow(ValidationException::class);
        try {
            addDate($data);
        } catch (ValidationException $e) {
            expect($e->errors())->toHaveKey($field);
        }
    })->with([
        'no name' => [['title' => ''], 'title'],
        'kind' => [['kind' => 'party'], 'kind'],
        'no date' => [['starts_on' => ''], 'starts_on'],
        'ends first' => [['ends_on' => '2026-11-01'], 'ends_on'],
        'too long' => [['kind' => 'closure', 'ends_on' => '2026-12-31'], 'ends_on'],
        'bad time' => [['starts_at' => '25:00'], 'starts_at'],
        'time on a holiday' => [['kind' => 'holiday', 'starts_at' => '09:00'], 'starts_at'],
    ]);

    it('is only for staff who manage settings', function () {
        app(SaveCalendarEvent::class)->handle(classTeacherOf($this->p2), ['title' => 'Sports day', 'kind' => 'event', 'starts_on' => '2026-11-06']);
    })->throws(AuthorizationException::class);
});

describe('days with no school', function () {
    it('takes no register on a holiday or closure, but does on an event day', function () {
        $teacher = classTeacherOf($this->p2);
        addDate(['title' => "Founder's Day", 'kind' => 'holiday', 'starts_on' => '2026-09-21']);
        addDate(['title' => 'Mid-term break', 'kind' => 'closure', 'starts_on' => '2026-10-19', 'ends_on' => '2026-10-21']);
        addDate(['title' => 'Speech day', 'starts_on' => '2026-10-28']);

        expect(fn () => register($teacher, $this->p2, date: '2026-09-21'))->toThrow(ValidationException::class, "no school on Mon 21 Sep: Founder's Day")
            ->and(fn () => register($teacher, $this->p2, date: '2026-10-20'))->toThrow(ValidationException::class, 'Mid-term break')
            ->and(register($teacher, $this->p2)->exists)->toBeTrue() // today, Speech day
            ->and(AttendanceRules::isSchoolDay(CarbonImmutable::parse('2026-10-20')))->toBeFalse()
            ->and(AttendanceRules::isSchoolDay(CarbonImmutable::parse('2026-10-28')))->toBeTrue();
    });

    it('refuses an absence report that covers only days with no school', function () {
        addDate(['title' => "Farmers' Day", 'kind' => 'holiday', 'starts_on' => '2026-12-04']);
        $this->travelTo('2026-11-25 08:00:00');
        $mother = chatParent($this->kofi);
        $report = fn (string $from, string $to) => app(ReportAbsence::class)->handle($mother, ['student_id' => $this->kofi->id, 'starts_on' => $from, 'ends_on' => $to, 'reason' => 'family']);

        expect(fn () => $report('2026-12-04', '2026-12-06'))->toThrow(ValidationException::class, 'no school')
            ->and($report('2026-12-04', '2026-12-07')->ends_on->toDateString())->toBe('2026-12-07');
    });
});

it('lets an administrator manage the calendar on screen', function () {
    Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSee('First term')
        ->call('addPublicHolidays')
        ->assertSee("Founder's Day")
        ->call('startCreate')
        ->set('form.title', 'PTA meeting')->set('form.kind', 'event')->set('form.starts_on', '2026-11-14')->set('form.starts_at', '15:00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('PTA meeting')
        ->set('form.title', '')->call('save')->assertHasErrors('title');

    $this->actingAs(classTeacherOf($this->p2))->get(route('calendar.index'))->assertForbidden();
});

describe('the parent app', function () {
    beforeEach(function () {
        $mother = chatParent($this->kofi);
        $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($mother->user_id), 'test'));
        addDate(['title' => "Founder's Day", 'kind' => 'holiday', 'starts_on' => '2026-09-21']);
        $this->pta = addDate(['title' => 'PTA meeting; all welcome', 'starts_on' => '2026-11-14', 'starts_at' => '15:00']);
    });

    it('lists the year\'s terms and dates', function () {
        $this->getJson('http://greenhill.localhost/api/v1/calendar')->assertOk()
            ->assertJsonCount(3, 'terms')->assertJsonPath('terms.0.current', true)
            ->assertJsonPath('data.0.title', "Founder's Day")->assertJsonPath('data.0.closed', true)->assertJsonPath('data.0.past', true)
            ->assertJsonPath('data.1.when', 'Sat 14 Nov, 15:00')->assertJsonPath('data.1.closed', false);
    });

    it('downloads the year, or one date, as an .ics file', function () {
        $year = $this->get('http://greenhill.localhost/api/v1/calendar.ics')->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();

        expect($year)->toStartWith("BEGIN:VCALENDAR\r\n")->toEndWith("END:VCALENDAR\r\n")
            ->toContain("SUMMARY:First term begins\r\n")
            ->toContain("DTSTART;VALUE=DATE:20260921\r\nDTEND;VALUE=DATE:20260922\r\n") // all day: ends the next day
            ->toContain('SUMMARY:PTA meeting\; all welcome');

        $one = $this->get("http://greenhill.localhost/api/v1/calendar/{$this->pta->id}.ics")->assertOk()->getContent();
        expect($one)->toContain("DTSTART:20261114T150000Z\r\nDTEND:20261114T170000Z\r\n")
            ->and(substr_count($one, 'BEGIN:VEVENT'))->toBe(1);
    });
});
